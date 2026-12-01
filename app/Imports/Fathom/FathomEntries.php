<?php

namespace App\Imports\Fathom;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The visitors who entered the site per day, page and source, read from the Fathom API, and
 * their distribution over the rows of the export (issue #414).
 *
 * The export holds one row per day, page, source and further dimension (country, browser,
 * ...). The API reports the entries of a day, page and source. The rows that differ only in
 * the further dimensions share these entries in proportion to their visitors.
 */
class FathomEntries
{
    private const array SOURCE_COLUMNS = ['referrer_hostname', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'ai_source'];

    // the planned date ranges stay this far below the row limit of the API
    private const int ROW_MARGIN = 100;

    private const string SEPARATOR = "\x1F";

    /** @var list<string>|null the source columns the export has */
    private ?array $sourceColumns = null;

    /** @var array<string, int> day => pages and sources of the day, the most rows the API returns for it */
    private array $groupsPerDay = [];

    private ?string $plannedDay = null;

    /** @var array<string, true> */
    private array $plannedGroups = [];

    /** @var array<string, array<string, array<string, int>>> day => page => source => entries that no row has received yet */
    private array $entries = [];

    public const string NOT_DAILY = 'With a Fathom API key the export has to be grouped by day (Date Grouping: Daily).';

    public function __construct(private readonly FathomApi $api, private readonly string $timezone) {}

    /**
     * The API is asked for days, an export grouped by hour has a time in its dates.
     */
    public static function isDay(?string $date): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date) === 1;
    }

    /**
     * The first pass over the export counts what the API is going to be asked for.
     *
     * @param  array<string, string|null>  $row
     *
     * @throws ValidationException
     */
    public function plan(array $row): void
    {
        $day = (string) $row['date'];

        if (! self::isDay($day)) {
            throw ValidationException::withMessages(['file' => self::NOT_DAILY]);
        }

        $this->sourceColumns ??= array_values(array_intersect(self::SOURCE_COLUMNS, array_keys($row)));

        if ($day !== $this->plannedDay) {
            $this->plannedDay = $day;
            $this->plannedGroups = [];
        }

        $group = $this->page($row['pathname']).self::SEPARATOR.$this->source($row);

        if (! isset($this->plannedGroups[$group])) {
            $this->plannedGroups[$group] = true;
            $this->groupsPerDay[$day] = ($this->groupsPerDay[$day] ?? 0) + 1;
        }
    }

    /**
     * Reads all entries before anything is imported, so that a failing call leaves nothing behind.
     *
     * @param  (Closure(): void)|null  $beforeEachRange  where the import looks whether it was canceled
     * @return int the number of entries, which is the number of visitors of the import
     *
     * @throws ValidationException
     */
    public function fetch(?Closure $beforeEachRange = null): int
    {
        $ranges = $this->ranges();

        // every date range is at least one call, and no answer is kept for a second attempt:
        // an import that cannot finish within the hourly limit would use it up for nothing
        if (count($ranges) > FathomApi::CALLS_PER_IMPORT) {
            throw ValidationException::withMessages([
                'file' => 'The export needs at least '.number_format(count($ranges)).' calls to the Fathom API, more than one import can make before the hourly limit of Fathom is reached. Nothing was imported. Please import a shorter date range.',
            ]);
        }

        $total = 0;

        foreach ($ranges as [$from, $to]) {
            if ($beforeEachRange instanceof Closure) {
                $beforeEachRange();
            }

            foreach ($this->api->entries($from, $to, (array) $this->sourceColumns, $this->timezone) as $row) {
                $day = substr((string) $row['date'], 0, 10);

                // a range can span days the export has no rows for
                if (! isset($this->groupsPerDay[$day])) {
                    continue;
                }

                $page = $this->page($row['entry_page'] ?? null);
                $source = $this->source($row);

                $this->entries[$day][$page][$source] = ($this->entries[$day][$page][$source] ?? 0) + (int) $row['uniques'];
                $total += (int) $row['uniques'];
            }
        }

        return $total;
    }

    /**
     * The entries of the rows of one day. Entries the export has no row of the same source
     * for, or more entries than those rows have visitors, go to the other rows of the page.
     *
     * @param  array<int, array<string, string|null>>  $rows  keyed by their row number in the file
     * @return array<int, int> row number => entries
     */
    public function ofBucket(string $day, array $rows): array
    {
        $entries = array_fill_keys(array_keys($rows), 0);
        $visitors = [];
        $pages = [];

        foreach ($rows as $number => $row) {
            $visitors[$number] = $this->visitors($row);
            $pages[$this->page($row['pathname'])][$this->source($row)][] = $number;
        }

        foreach ($this->entries[$day] ?? [] as $page => $sources) {
            if (! isset($pages[$page])) {
                continue;
            }

            foreach ($sources as $source => $count) {
                $shares = $this->share($count, array_intersect_key($visitors, array_flip($pages[$page][$source] ?? [])));

                foreach ($shares as $number => $share) {
                    $entries[$number] += $share;
                }

                $sources[$source] -= array_sum($shares);
            }

            $free = [];

            foreach (array_merge(...array_values($pages[$page])) as $number) {
                $free[$number] = $visitors[$number] - $entries[$number];
            }

            $shares = $this->share(array_sum($sources), $free);

            foreach ($shares as $number => $share) {
                $entries[$number] += $share;
            }

            // what no row of this part of the day could take stays, a file that is not sorted
            // by date yields a day in several parts
            $placed = array_sum($shares);

            foreach ($sources as $source => $count) {
                $sources[$source] -= $taken = min($count, $placed);
                $placed -= $taken;
            }

            $this->entries[$day][$page] = array_filter($sources);
        }

        return $entries;
    }

    /**
     * The entries the export has no row for: the page is missing on that day, or its rows
     * have fewer visitors than Fathom reports entries.
     */
    public function unplaced(): int
    {
        $unplaced = 0;

        foreach ($this->entries as $pages) {
            foreach ($pages as $sources) {
                $unplaced += array_sum($sources);
            }
        }

        return $unplaced;
    }

    /**
     * Packs consecutive days into date ranges whose answer stays below the row limit of the
     * API. A range that turns out too large is split by the API class.
     *
     * @return list<array{string, string}>
     */
    private function ranges(): array
    {
        ksort($this->groupsPerDay);

        $ranges = [];
        $from = $to = null;
        $rows = 0;

        foreach ($this->groupsPerDay as $day => $groups) {
            // an answer also holds the day after the range
            $after = $this->groupsPerDay[CarbonImmutable::parse($day)->addDay()->format('Y-m-d')] ?? 0;

            if ($from !== null && $rows + $groups + $after > FathomApi::ROW_LIMIT - self::ROW_MARGIN) {
                $ranges[] = [$from, $to];
                $from = null;
            }

            if ($from === null) {
                $from = $day;
                $rows = 0;
            }

            $to = $day;
            $rows += $groups;
        }

        if ($from !== null) {
            $ranges[] = [$from, $to];
        }

        return $ranges;
    }

    /**
     * Shares entries between rows in proportion to their visitors, never more than a row has.
     *
     * @param  array<int, int>  $capacity  row number => visitors the row can still take
     * @return array<int, int> row number => entries
     */
    private function share(int $entries, array $capacity): array
    {
        $total = array_sum($capacity);
        $placed = min($entries, $total);

        if ($placed <= 0) {
            return [];
        }

        $shares = [];
        $remainders = [];

        foreach ($capacity as $number => $visitors) {
            $shares[$number] = intdiv($placed * $visitors, $total);
            $remainders[$number] = ($placed * $visitors) % $total;
        }

        // the rows with the largest remainder get what the rounding left over
        $left = $placed - array_sum($shares);
        arsort($remainders);

        foreach (array_keys($remainders) as $number) {
            if ($left === 0) {
                break;
            }

            if ($shares[$number] < $capacity[$number]) {
                $shares[$number]++;
                $left--;
            }
        }

        return $shares;
    }

    /**
     * @param  array<string, string|null>  $row
     */
    private function visitors(array $row): int
    {
        $visitors = $row['uniques'] ?? $row['visits'] ?? null;

        return is_numeric($visitors) ? max(0, (int) $visitors) : 0;
    }

    /**
     * The export and the API spell a page differently (query string, trailing slash).
     */
    private function page(?string $path): string
    {
        $path = Str::before(Str::before((string) $path, '#'), '?');

        return $path !== '/' && Str::endsWith($path, '/') ? Str::beforeLast($path, '/') : $path;
    }

    /**
     * @param  array<string, string|null>  $row
     */
    private function source(array $row): string
    {
        return implode(self::SEPARATOR, array_map(
            fn (string $column): string => trim((string) ($row[$column] ?? '')),
            (array) $this->sourceColumns,
        ));
    }
}
