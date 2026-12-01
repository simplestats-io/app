<?php

namespace App\Imports\Fathom;

use App\Helpers\DeviceNameHelper;
use App\Services\LocationService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Turns a Fathom Analytics pageview export into the row formats of the raw visitor and
 * page view imports. Fathom only exports aggregates (date x dimensions x page with
 * pageviews / visits / uniques), so the visitors are synthesized:
 *
 * - every "visit" becomes one visitor that entered on the row's page, carrying the row's
 *   referrer/UTMs/device/location
 * - "uniques" above the visits are other visitors of the same bucket that also opened
 *   the page (same source preferred)
 * - the remaining pageviews are repeat views of the row's viewers
 *
 * Fathom labels "visits" as Entries, but grouped by page it holds the page's visitors, the
 * same number as "uniques" (issue #414). A visitor of several pages therefore becomes one
 * visitor per page: page views and viewers per page match Fathom, visitors and entry pages
 * are too high. With a Fathom API key the import passes the real entries per row instead
 * (FathomEntries), and visitors and entry pages match Fathom as well. Visitor times are
 * spread evenly over the bucket (day or hour), so hour of day and bounce rate are
 * approximations.
 */
class FathomExportMapper
{
    public const array DIMENSION_COLUMNS = [
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content',
        'referrer_hostname', 'referrer_pathname', 'hostname', 'ai_source',
        'browser', 'country', 'country_code', 'region', 'city', 'device_type', 'operating_system',
    ];

    public const array METRIC_COLUMNS = ['pageviews', 'visits', 'uniques', 'bounce_rate', 'avg_time_on_page'];

    public int $skippedViews = 0;

    public function __construct(private readonly LocationService $locationService) {}

    /**
     * Maps the rows of one bucket (a day, or an hour with hourly grouping). The rows are keyed
     * by their row number in the file, which keeps the visitor hashes unique when the rows of
     * a bucket arrive in several parts (file not sorted by date).
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, int>|null  $entries  the entries per row as the Fathom API reports them, instead of the "visits" of the export
     * @return array{visitors: list<array<string, string|null>>, views: list<array{visitor_hash: string, page: string, views: int}>}
     */
    public function mapBucket(string $bucket, array $rows, string $seed, ?array $entries = null): array
    {
        $visitors = [];
        $rowVisitors = [];
        $views = [];

        foreach ($rows as $rowIndex => $row) {
            $attributes = $this->visitorAttributes($row);
            $sourceKey = $this->sourceKey($row);
            $visits = $entries === null ? $this->visits($row) : $entries[$rowIndex] ?? 0;

            for ($i = 0; $i < $visits; $i++) {
                $hash = hash('xxh128', "{$seed}|{$bucket}|{$rowIndex}|{$i}");
                $visitors[$hash] = ['source' => $sourceKey, 'attributes' => $attributes];
                $rowVisitors[$rowIndex][] = $hash;

                // every visitor has opened the entry page before any row borrows a viewer,
                // otherwise a row could borrow a visitor who entered on that same page
                $views[$hash][(string) $row['pathname']] = 1;
            }
        }

        foreach ($rows as $rowIndex => $row) {
            $page = (string) $row['pathname'];
            $viewers = $rowVisitors[$rowIndex] ?? [];
            $uniques = max($this->int($row, 'uniques', count($viewers)), count($viewers));
            $pageviews = max($this->int($row, 'pageviews'), $uniques);

            foreach ($this->borrowViewers($visitors, $views, $page, $this->sourceKey($row), $uniques - count($viewers)) as $hash) {
                $views[$hash][$page] = 1;
                $viewers[] = $hash;
            }

            if ($viewers === []) {
                $this->skippedViews += $pageviews;

                continue;
            }

            for ($extra = 0; $extra < $pageviews - count($viewers); $extra++) {
                $views[$viewers[$extra % count($viewers)]][$page]++;
            }
        }

        return [
            'visitors' => $this->visitorRows($bucket, $visitors),
            'views' => $this->viewItems($views),
        ];
    }

    /**
     * Picks visitors of the bucket that have not opened the page yet, same source first.
     *
     * @param  array<string, array{source: string, attributes: array<string, string|null>}>  $visitors
     * @param  array<string, array<string, int>>  $views
     * @return list<string>
     */
    private function borrowViewers(array $visitors, array $views, string $page, string $sourceKey, int $needed): array
    {
        if ($needed <= 0) {
            return [];
        }

        $sameSource = [];
        $otherSource = [];

        foreach ($visitors as $hash => $visitor) {
            if (isset($views[$hash][$page])) {
                continue;
            }

            if ($visitor['source'] === $sourceKey) {
                $sameSource[] = $hash;
            } else {
                $otherSource[] = $hash;
            }
        }

        return array_slice([...$sameSource, ...$otherSource], 0, $needed);
    }

    /**
     * @param  array<string, array{source: string, attributes: array<string, string|null>}>  $visitors
     * @return list<array<string, string|null>>
     */
    private function visitorRows(string $bucket, array $visitors): array
    {
        $start = CarbonImmutable::parse($bucket);
        // a day is 23 or 25 hours long when daylight saving time starts or ends
        $length = Str::contains($bucket, ':') ? 3600 : (int) $start->diffInSeconds($start->addDay());
        $count = count($visitors);
        $rows = [];
        $position = 0;

        foreach ($visitors as $hash => $visitor) {
            $offset = intdiv((2 * $position + 1) * $length, 2 * $count);

            $rows[] = [
                'visitor_hash' => $hash,
                'time' => $start->addSeconds($offset)->format('Y-m-d H:i:s'),
                ...$visitor['attributes'],
            ];

            $position++;
        }

        return $rows;
    }

    /**
     * @param  array<string, array<string, int>>  $views
     * @return list<array{visitor_hash: string, page: string, views: int}>
     */
    private function viewItems(array $views): array
    {
        $items = [];

        foreach ($views as $hash => $pages) {
            foreach ($pages as $page => $count) {
                $items[] = ['visitor_hash' => $hash, 'page' => (string) $page, 'views' => $count];
            }
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, string|null>
     */
    private function visitorAttributes(array $row): array
    {
        // the Country dimension exports the name as "country" and the ISO code as "country_code"
        $country = $this->value($row, 'country');
        $countryCode = $this->value($row, 'country_code') ?? $country;
        $countrySuffix = $countryCode && strlen($countryCode) === 2 ? ' ('.Str::upper($countryCode).')' : '';

        return [
            'page_entry' => (string) $row['pathname'],
            'track_referer' => $this->value($row, 'referrer_hostname'),
            'track_source' => $this->value($row, 'utm_source') ?? $this->value($row, 'ai_source'),
            'track_medium' => $this->value($row, 'utm_medium'),
            'track_campaign' => $this->value($row, 'utm_campaign'),
            'track_term' => $this->value($row, 'utm_term'),
            'track_content' => $this->value($row, 'utm_content'),
            'location_country' => $countrySuffix ? $this->locationService->countryName((string) $countryCode).$countrySuffix : $country,
            'location_region' => ($region = $this->value($row, 'region')) ? $region.$countrySuffix : null,
            'location_city' => ($city = $this->value($row, 'city')) ? $city.$countrySuffix : null,
            'device_type' => $this->deviceType($this->value($row, 'device_type')),
            'device_platform' => DeviceNameHelper::fathomPlatform($this->value($row, 'operating_system')),
            'device_browser' => DeviceNameHelper::browser($this->value($row, 'browser')),
        ];
    }

    private function deviceType(?string $type): ?string
    {
        return match (Str::lower((string) $type)) {
            'desktop', 'laptop' => 'Desktop',
            'phone', 'mobile' => 'Mobile',
            'tablet' => 'Tablet',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function sourceKey(array $row): string
    {
        return implode('|', array_map(fn (string $column): string => (string) $this->value($row, $column), [
            'referrer_hostname', 'utm_source', 'utm_medium', 'utm_campaign', 'ai_source',
        ]));
    }

    /**
     * Exports without the "visits" column fall back to uniques.
     *
     * @param  array<string, mixed>  $row
     */
    public function visits(array $row): int
    {
        return $this->int($row, 'visits', $this->int($row, 'uniques'));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function int(array $row, string $column, int $default = 0): int
    {
        $value = $row[$column] ?? null;

        return is_numeric($value) ? max(0, (int) $value) : $default;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function value(array $row, string $column): ?string
    {
        $value = trim((string) ($row[$column] ?? ''));

        return $value === '' ? null : $value;
    }
}
