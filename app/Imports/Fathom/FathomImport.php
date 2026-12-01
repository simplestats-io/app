<?php

namespace App\Imports\Fathom;

use App\Contracts\StatsImporter;
use App\Contracts\StreamsImportFile;
use App\Exceptions\ImportCanceledException;
use App\Imports\StatsPageViewImport;
use App\Imports\StatsVisitorImport;
use App\Models\DataImport;
use App\Models\StatsVisitor;
use Carbon\CarbonInterface;
use Generator;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;

/**
 * Preset on top of the raw imports: the export is mapped into raw visitor rows and raw
 * page view rows, which then run through StatsVisitorImport and StatsPageViewImport.
 *
 * The CSV is streamed instead of read through Laravel Excel: an export of several years
 * has hundreds of thousands of rows, which a spreadsheet reader either holds in memory as
 * a whole or scans again from the top for every chunk. A visitor's views can span several
 * rows of the same bucket, so the rows are mapped bucket by bucket.
 */
class FathomImport implements StatsImporter, StreamsImportFile
{
    private const int VALIDATION_CHUNK_SIZE = 1000;

    private ?StatsVisitorImport $visitorImport = null;

    private ?FathomApi $api = null;

    public int $skippedViews = 0;

    public int $unplacedEntries = 0;

    public function __construct(protected DataImport $dataImport) {}

    /**
     * With access to the Fathom API the entries of the export are replaced by the real
     * entries, so that a visitor of several pages is imported once (issue #414).
     */
    public function useApi(FathomApi $api): void
    {
        $this->api = $api;
    }

    public function getModelClass(): string
    {
        return StatsVisitor::class;
    }

    public function getLowestImportedDate(): CarbonInterface
    {
        return $this->visitorImport?->getLowestImportedDate() ?? now()->toImmutable();
    }

    public function updateProgress(): void
    {
        $this->visitorImport?->updateProgress();
    }

    public function rules(): array
    {
        $optional = array_fill_keys([
            ...FathomExportMapper::DIMENSION_COLUMNS,
            ...FathomExportMapper::METRIC_COLUMNS,
        ], ['nullable']);

        return array_merge($optional, [
            'date' => ['required', 'date'],
            'pathname' => ['required', 'string'],
            'pageviews' => ['required', 'integer', 'min:0'],
            'visits' => ['nullable', 'integer', 'min:0'],
            'uniques' => ['nullable', 'integer', 'min:0'],
        ]);
    }

    public function import(string $filepath): void
    {
        $mapper = resolve(FathomExportMapper::class);

        // the days of the export are in the team's timezone, which the import job has set
        $entries = $this->api instanceof FathomApi ? new FathomEntries($this->api, config('app.timezone')) : null;
        $visitors = $this->validate($filepath, $mapper, $entries);

        // progress counts the synthesized visitors, not the (aggregated) file rows
        $this->dataImport->update([
            'rows_max' => max(1, $entries?->fetch($this->throwIfCanceled(...)) ?? $visitors),
        ]);

        $this->visitorImport = new StatsVisitorImport($this->dataImport);
        $pageViewImport = new StatsPageViewImport($this->dataImport);

        $cacheLookups = StatsVisitor::$cacheTrackingLookups;
        StatsVisitor::$cacheTrackingLookups = true;

        try {
            foreach ($this->buckets($filepath) as $bucket => $rows) {
                $mapped = $mapper->mapBucket($bucket, $rows, (string) $this->dataImport->id, $entries?->ofBucket($bucket, $rows));

                foreach (array_chunk($mapped['visitors'], StatsVisitorImport::BATCH_CHUNK_SIZE) as $visitorRows) {
                    StatsVisitor::query()->insertOrIgnore($this->sameColumns(array_map(
                        fn (array $row): array => $this->visitorImport->model($row)->getAttributes(),
                        $visitorRows,
                    )));
                }

                foreach (array_chunk($mapped['views'], StatsPageViewImport::CHUNK_SIZE) as $viewItems) {
                    $pageViewImport->importItems($viewItems);
                }
            }
        } finally {
            StatsVisitor::$cacheTrackingLookups = $cacheLookups;
            StatsVisitor::flushTrackingLookupCache();
        }

        $this->skippedViews = $mapper->skippedViews;

        if ($entries instanceof FathomEntries) {
            // entries the export has no row for are not imported
            $this->unplacedEntries = $entries->unplaced();
            $this->dataImport->update(['rows_max' => max(1, $this->visitorImport->counter)]);
        }

        $this->visitorImport->updateProgress();
    }

    /**
     * A first pass over the whole file, so that an invalid row is reported before anything
     * is imported.
     *
     * @return int the number of visitors the export is mapped to
     *
     * @throws ValidationException
     */
    private function validate(string $filepath, FathomExportMapper $mapper, ?FathomEntries $entries): int
    {
        $rules = collect($this->rules())
            ->reject(fn (array $rules): bool => $rules === ['nullable'])
            ->mapWithKeys(fn (array $rules, string $column): array => ['*.'.$column => $rules])
            ->all();

        $validate = function (array $rows) use ($rules, $entries): void {
            Validator::make($rows, $rules)->validate();

            foreach ($entries instanceof FathomEntries ? $rows : [] as $row) {
                $entries->plan($row);
            }
        };

        $visitors = 0;
        $rows = [];

        foreach ($this->rows($filepath) as $number => $row) {
            $rows[$number] = $row;
            $visitors += $mapper->visits($row);

            if (count($rows) === self::VALIDATION_CHUNK_SIZE) {
                $validate($rows);
                $rows = [];
            }
        }

        $validate($rows);

        return $visitors;
    }

    /**
     * Reading the entries can take minutes, and a canceled import should stop calling Fathom.
     * After that the visitor and page view imports look for the cancel themselves.
     *
     * @throws ImportCanceledException
     */
    private function throwIfCanceled(): void
    {
        if (Cache::pull('cancel_data_import_'.$this->dataImport->id)) {
            throw new ImportCanceledException;
        }
    }

    /**
     * The rows of one bucket (a day, or an hour with hourly grouping) at a time. A file that
     * is not sorted by date yields a bucket in several parts.
     *
     * @return Generator<string, array<int, array<string, string|null>>>
     */
    private function buckets(string $filepath): Generator
    {
        $bucket = null;
        $rows = [];

        foreach ($this->rows($filepath) as $number => $row) {
            if ($rows !== [] && $row['date'] !== $bucket) {
                yield (string) $bucket => $rows;

                $rows = [];
            }

            $bucket = $row['date'];
            $rows[$number] = $row;
        }

        if ($rows !== []) {
            yield (string) $bucket => $rows;
        }
    }

    /**
     * The rows keyed by their row number in the file, the heading row being row 1.
     *
     * @return Generator<int, array<string, string|null>>
     */
    private function rows(string $filepath): Generator
    {
        yield from self::read(Storage::readStream($filepath) ?? throw new FileNotFoundException("File [{$filepath}] does not exist."));
    }

    /**
     * The first row of an upload, for what the form checks before the import is queued.
     *
     * @return array<string, string|null>|null
     */
    public static function firstRow(UploadedFile $file): ?array
    {
        foreach (self::read(fopen($file->getRealPath(), 'rb')) as $row) {
            return $row;
        }

        return null;
    }

    /**
     * @param  resource  $stream
     * @return Generator<int, array<string, string|null>>
     */
    private static function read($stream): Generator
    {
        try {
            $heading = Str::chopStart(rtrim((string) fgets($stream), "\r\n"), "\xEF\xBB\xBF");
            $delimiter = substr_count($heading, ';') > substr_count($heading, ',') ? ';' : ',';
            $columns = HeadingRowFormatter::format(str_getcsv($heading, $delimiter, '"', '\\'));
            $number = 1;

            while (($values = fgetcsv($stream, null, $delimiter, '"', '\\')) !== false) {
                $number++;

                // an empty line
                if ($values === [null]) {
                    continue;
                }

                yield $number => array_combine($columns, array_pad(array_slice($values, 0, count($columns)), count($columns), null));
            }
        } finally {
            fclose($stream);
        }
    }

    /**
     * The model mutators can drop or move columns per row (a dotted utm_source becomes a
     * referer), while a batch insert needs the same columns on every row.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function sameColumns(array $rows): array
    {
        $columns = array_fill_keys(array_keys(array_merge(...$rows)), null);

        return array_map(fn (array $row): array => array_merge($columns, $row), $rows);
    }
}
