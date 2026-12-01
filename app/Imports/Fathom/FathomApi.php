<?php

namespace App\Imports\Fathom;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Reads from the Fathom Analytics API what a Fathom export does not hold: the visitors per
 * entry page (issue #414). The key is only held in memory, for the one import it was given for.
 */
class FathomApi
{
    // an answer holds at most this many rows, and the endpoint has no pagination
    public const int ROW_LIMIT = 1000;

    // Fathom accepts 600 calls per hour. One import stays below that: the form has used a
    // call to check the key, and every answer that is cut off needs one call more.
    public const int CALLS_PER_IMPORT = 550;

    private const string URL = 'https://api.usefathom.com/v1/aggregations';

    private const int TRIES = 3;

    // the import job has a timeout, so it only waits for a rate limit that ends soon
    private const int LONGEST_WAIT = 60;

    public function __construct(#[SensitiveParameter] private readonly string $apiKey, private readonly string $siteId) {}

    /**
     * One call to the endpoint the import reads from: 200 when the key may read the site,
     * 401 for a key Fathom does not know, 404 for a site the key cannot see, 0 when Fathom
     * cannot be reached.
     */
    public function status(): int
    {
        try {
            return $this->get(['date_from' => now()->format('Y-m-d').' 00:00:00'], 10)->status();
        } catch (ConnectionException) {
            return 0;
        }
    }

    /**
     * The visitors who entered the site, per day, entry page and source.
     *
     * Fathom reports a day differently when it is the first or the last day of a requested
     * range: the first day can be too high (a visit that began the day before is counted
     * again), the last day too low. The request therefore starts one day early and ends one
     * day late, and both days are dropped. The newest days come first, so an answer that is
     * cut off at the row limit loses the day before the range first.
     *
     * A cut off answer is complete for every day after its oldest one. Those days are kept,
     * and the rest of the range is asked for again. A day can therefore only be read when it
     * fits into one answer together with the day after it.
     *
     * @param  list<string>  $sourceColumns
     * @return list<array<string, string|null>>
     *
     * @throws ValidationException
     */
    public function entries(string $from, string $to, array $sourceColumns, string $timezone): array
    {
        $rows = $this->rows([
            'date_grouping' => 'day',
            'field_grouping' => implode(',', ['entry_page', ...$sourceColumns]),
            'sort_by' => 'timestamp:desc',
            'timezone' => $timezone,
            'date_from' => CarbonImmutable::parse($from)->subDay()->format('Y-m-d').' 00:00:00',
            'date_to' => CarbonImmutable::parse($to)->addDay()->format('Y-m-d').' 23:59:59',
            'limit' => self::ROW_LIMIT,
        ]);

        $day = fn (array $row): string => substr((string) $row['date'], 0, 10);

        // a full answer is cut off within its oldest day, unless that is the day before the range
        $cutOff = count($rows) >= self::ROW_LIMIT && $day(end($rows)) >= $from ? $day(end($rows)) : null;

        $entries = array_values(array_filter($rows, fn (array $row): bool => $day($row) >= $from && $day($row) <= $to && $day($row) !== $cutOff));

        if ($cutOff === null) {
            return $entries;
        }

        // the day after the range and the last day of the range do not fit into one answer
        if ($cutOff >= $to) {
            throw ValidationException::withMessages([
                'file' => "On {$to} and the day after it, the site has more entry pages and sources than the Fathom API returns in one answer (".number_format(self::ROW_LIMIT).'). Nothing was imported.',
            ]);
        }

        return [...$entries, ...$this->entries($from, $cutOff, $sourceColumns, $timezone)];
    }

    /**
     * @param  array<string, int|string>  $query
     * @return list<array<string, string|null>>
     *
     * @throws ValidationException
     */
    private function rows(array $query): array
    {
        for ($try = 1; ; $try++) {
            try {
                $response = $this->get($query);
            } catch (ConnectionException) {
                $response = null;
            }

            $rows = $response?->successful() ? $response->json() : null;

            // an answer holds a list of rows, a JSON object is an error message at best
            if (is_array($rows) && array_is_list($rows)) {
                return $rows;
            }

            $wait = $response?->status() === 429 ? $this->retryAfter($response) : 5 * $try;

            // a wrong key or site is not retried, and neither is a rate limit that ends too late
            if ($try === self::TRIES || $wait > self::LONGEST_WAIT || ($response?->clientError() && $response->status() !== 429)) {
                throw ValidationException::withMessages(['fathom_api_key' => $this->failure($response, $wait)]);
            }

            Sleep::for($wait)->seconds();
        }
    }

    /**
     * Fathom names the seconds to wait. HTTP also allows a date in this header.
     */
    private function retryAfter(Response $response): int
    {
        $header = $response->header('Retry-After');

        return max(1, is_numeric($header) ? (int) $header : (int) strtotime($header) - now()->getTimestamp());
    }

    private function failure(?Response $response, int $wait): string
    {
        return match ($response?->status()) {
            429 => 'The API limit of your Fathom account is reached, Fathom accepts the next call in '.CarbonInterval::seconds($wait)->cascade()->forHumans().'. Nothing was imported. Start the import again then, or import a shorter date range.',
            401, 404 => 'Fathom no longer accepts the API key for this site. Nothing was imported.',
            default => 'The Fathom API did not answer'.($response instanceof Response ? " (status {$response->status()})" : '').'. Nothing was imported, please start the import again.',
        };
    }

    /**
     * @param  array<string, int|string>  $query
     *
     * @throws ConnectionException
     */
    private function get(array $query, int $timeout = 60): Response
    {
        return Http::withToken($this->apiKey)
            ->acceptJson()
            ->timeout($timeout)
            ->get(self::URL, [
                'entity' => 'pageview',
                'entity_id' => $this->siteId,
                'aggregates' => 'uniques',
                ...$query,
            ]);
    }
}
