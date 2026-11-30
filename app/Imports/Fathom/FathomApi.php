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
        $entries = array_values(array_filter($rows, fn (array $row): bool => $day($row) >= $from && $day($row) <= $to));

        // a full answer is complete only when its oldest row is of the day before the range
        if (count($rows) < self::ROW_LIMIT || $day(end($rows)) < $from) {
            return $entries;
        }

        if ($from === $to) {
            throw ValidationException::withMessages([
                'file' => "On {$from} the site has more entry pages and sources than the Fathom API returns in one answer. Nothing was imported.",
            ]);
        }

        $middle = CarbonImmutable::parse($from)->addDays(intdiv((int) CarbonImmutable::parse($from)->diffInDays($to), 2));

        return [
            ...$this->entries($from, $middle->format('Y-m-d'), $sourceColumns, $timezone),
            ...$this->entries($middle->addDay()->format('Y-m-d'), $to, $sourceColumns, $timezone),
        ];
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

            if (is_array($rows)) {
                return $rows;
            }

            $wait = $response?->status() === 429 ? max(1, (int) $response->header('Retry-After')) : 5 * $try;

            // a wrong key or site is not retried, and neither is a rate limit that ends too late
            if ($try === self::TRIES || $wait > self::LONGEST_WAIT || ($response?->clientError() && $response->status() !== 429)) {
                throw ValidationException::withMessages(['fathom_api_key' => $this->failure($response, $wait)]);
            }

            Sleep::for($wait)->seconds();
        }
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
