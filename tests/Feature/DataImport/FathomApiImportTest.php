<?php

use App\Enums\DataImportType;
use App\Exceptions\ImportCanceledException;
use App\Imports\Fathom\FathomApi;
use App\Imports\Fathom\FathomEntries;
use App\Jobs\ProcessDataImportJob;
use App\Mail\DataImportCanceled;
use App\Mail\DataImportFailed;
use App\Models\DataImport;
use App\Models\Project;
use App\Models\StatsVisitor;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalTeam()->create();
    $this->team = $this->user->currentTeam;
    $this->team->update(['timezone' => 'UTC']);
    $this->project = Project::factory()->create(['team_id' => $this->team->id, 'domain' => 'example.com']);
    $this->actingAs($this->user);

    Mail::fake();
    Sleep::fake();
});

function importWithFathomKey(string $csv, object $test): DataImport
{
    $dataImport = DataImport::forceCreate([
        'type' => DataImportType::FATHOM,
        'team_id' => $test->team->id,
        'project_id' => $test->project->id,
        'created_by' => $test->user->id,
        'rows_max' => max(1, substr_count(trim($csv), "\n")),
    ]);

    $path = 'imports/fathom-api-'.$dataImport->id.'.csv';
    Storage::put($path, $csv);

    dispatch_sync(new ProcessDataImportJob($dataImport, $path, 'secret-fathom-key', 'ABCDEFGH'));

    return $dataImport->refresh();
}

function postFathomImport(object $test, array $data = []): TestResponse
{
    return $test->post(route('data-import.store'), [
        'project_id' => $test->project->uuid,
        'type' => DataImportType::FATHOM->value,
        'file' => UploadedFile::fake()->createWithContent('export.csv', "date,pathname,pageviews,visits,uniques\n2026-10-15,/,1,1,1\n"),
        ...$data,
    ]);
}

/**
 * @return Collection<int, Request>
 */
function fathomCalls(): Collection
{
    return Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'api.usefathom.com'))
        ->map(fn (array $pair): Request => $pair[0])->values();
}

/**
 * Answers like the Fathom API: the entries of the requested days, the newest day first, cut
 * off at the row limit.
 *
 * @param  array<string, int>  $entryPagesPerDay  day => entry pages with one visitor each
 */
function fakeFathomEntries(array $entryPagesPerDay): void
{
    krsort($entryPagesPerDay);

    Http::fake(['api.usefathom.com/*' => function (Request $request) use ($entryPagesPerDay) {
        $rows = [];

        foreach ($entryPagesPerDay as $day => $pages) {
            if ($day < substr($request['date_from'], 0, 10) || $day > substr($request['date_to'], 0, 10)) {
                continue;
            }

            for ($number = 1; $number <= $pages; $number++) {
                $rows[] = ['date' => $day, 'entry_page' => "/{$number}", 'uniques' => '1'];
            }
        }

        return Http::response(array_slice($rows, 0, FathomApi::ROW_LIMIT));
    }]);
}

/**
 * @param  array<string, int>  $pagesPerDay  day => pages with one visitor each
 */
function fathomExport(array $pagesPerDay): string
{
    $lines = ['date,pathname,pageviews,visits,uniques'];

    foreach ($pagesPerDay as $day => $pages) {
        for ($number = 1; $number <= $pages; $number++) {
            $lines[] = "{$day},/{$number},1,1,1";
        }
    }

    return implode("\n", $lines)."\n";
}

/**
 * @return array<string, int> entry page => visitors
 */
function visitorsPerEntryPage(): array
{
    return DB::table('stats_visitors')
        ->join('stats_page_entries', 'stats_page_entries.id', '=', 'stats_visitors.stats_page_entry_id')
        ->groupBy('stats_page_entries.name')->orderBy('stats_page_entries.name')
        ->selectRaw('stats_page_entries.name, count(*) AS visitors')
        ->pluck('visitors', 'name')->map(fn ($count): int => (int) $count)->all();
}

test('with a fathom api key a visitor of several pages is imported once', function (): void {
    // four visitors: three entered on "/", two of them went on to "/pricing", one entered on "/blog".
    // The export counts every one of them on every page they viewed, which adds up to six.
    $csv = implode("\n", [
        'date,referrer_hostname,pathname,pageviews,visits,uniques',
        '2026-10-15,,/,4,3,3',
        '2026-10-15,,/pricing,2,2,2',
        '2026-10-15,www.google.com,/blog,1,1,1',
    ])."\n";

    Http::fake(['api.usefathom.com/*' => Http::response([
        ['date' => '2026-10-15', 'entry_page' => '/', 'referrer_hostname' => '', 'uniques' => '3'],
        ['date' => '2026-10-15', 'entry_page' => '/blog', 'referrer_hostname' => 'www.google.com', 'uniques' => '1'],
        // Fathom reports the first and the last day of a range differently, so the days around
        // the export are requested as well and dropped
        ['date' => '2026-10-14', 'entry_page' => '/', 'referrer_hostname' => '', 'uniques' => '9'],
        ['date' => '2026-10-16', 'entry_page' => '/', 'referrer_hostname' => '', 'uniques' => '9'],
    ])]);

    $dataImport = importWithFathomKey($csv, $this);

    expect(StatsVisitor::count())->toBe(4)
        ->and(visitorsPerEntryPage())->toBe(['/' => 3, '/blog' => 1])
        ->and((int) DB::table('stats_visitor_views')->sum('views'))->toBe(7)
        ->and(DB::table('stats_visitor_pages')->count())->toBe(6)
        ->and($dataImport->rows_max)->toBe(4)
        ->and($dataImport->rows_imported)->toBe(4)
        ->and(fathomCalls())->toHaveCount(1);

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer secret-fathom-key')
        && $request['entity_id'] === 'ABCDEFGH'
        && $request['field_grouping'] === 'entry_page,referrer_hostname'
        && $request['date_from'] === '2026-10-14 00:00:00'
        && $request['date_to'] === '2026-10-16 23:59:59'
        && $request['timezone'] === 'UTC');
});

test('rows that differ only in a further dimension share the entries in proportion to their visitors', function (): void {
    // nine visitors: six entered on "/", three entered on "/docs" and went on to "/"
    $csv = implode("\n", [
        'date,pathname,country,country_code,pageviews,visits,uniques',
        '2026-10-15,/,United States of America,US,6,6,6',
        '2026-10-15,/,Germany,DE,3,3,3',
        '2026-10-15,/docs,Germany,DE,3,3,3',
    ])."\n";

    Http::fake(['api.usefathom.com/*' => Http::response([
        ['date' => '2026-10-15', 'entry_page' => '/', 'uniques' => '6'],
        ['date' => '2026-10-15', 'entry_page' => '/docs', 'uniques' => '3'],
    ])]);

    importWithFathomKey($csv, $this);

    $entriesOnHomePerCountry = DB::table('stats_visitors')
        ->join('stats_page_entries', 'stats_page_entries.id', '=', 'stats_visitors.stats_page_entry_id')
        ->where('stats_page_entries.name', '/')
        ->groupBy('stats_location_country_id')
        ->selectRaw('count(*) AS visitors')
        ->pluck('visitors')->map(fn ($count): int => (int) $count)->sort()->values()->all();

    expect(StatsVisitor::count())->toBe(9)
        ->and($entriesOnHomePerCountry)->toBe([2, 4])
        ->and(DB::table('stats_visitor_pages')->count())->toBe(12);
});

test('entries the export has no row of the same source for go to the other rows of the page', function (): void {
    $csv = "date,referrer_hostname,pathname,pageviews,visits,uniques\n2026-10-15,www.google.com,/,2,2,2\n";

    Http::fake(['api.usefathom.com/*' => Http::response([
        ['date' => '2026-10-15', 'entry_page' => '/', 'referrer_hostname' => 'www.google.com', 'uniques' => '1'],
        ['date' => '2026-10-15', 'entry_page' => '/', 'referrer_hostname' => 'www.bing.com', 'uniques' => '1'],
        // a page the export has no row for on that day, these entries are not imported
        ['date' => '2026-10-15', 'entry_page' => '/gone', 'referrer_hostname' => '', 'uniques' => '5'],
    ])]);

    $dataImport = importWithFathomKey($csv, $this);

    expect(StatsVisitor::count())->toBe(2)
        ->and(visitorsPerEntryPage())->toBe(['/' => 2])
        ->and($dataImport->rows_max)->toBe(2)
        ->and($dataImport->rows_imported)->toBe(2);
});

test('the entries of a page are found when the export and the api spell it differently', function (): void {
    $csv = "date,pathname,pageviews,visits,uniques\n2026-10-15,/daily/?via=feed,2,2,2\n";

    Http::fake(['api.usefathom.com/*' => Http::response([
        ['date' => '2026-10-15', 'entry_page' => '/daily', 'uniques' => '1'],
    ])]);

    importWithFathomKey($csv, $this);

    expect(StatsVisitor::count())->toBe(1);
});

test('a cut off answer of the api keeps its complete days and the rest of the range is asked for again', function (): void {
    fakeFathomEntries([
        '2026-10-14' => 5,
        '2026-10-15' => 300,
        '2026-10-16' => 600,
        '2026-10-17' => 300,
        '2026-10-18' => 200,
    ]);

    $entries = (new FathomApi('secret-fathom-key', 'ABCDEFGH'))->entries('2026-10-15', '2026-10-17', [], 'UTC');

    // the first answer holds the 18th, the 17th and a part of the 16th: the 17th is kept.
    // The second holds the 17th, the 16th and a part of the 15th: the 16th is kept.
    expect(array_count_values(array_column($entries, 'date')))->toBe(['2026-10-17' => 300, '2026-10-16' => 600, '2026-10-15' => 300])
        ->and(fathomCalls()->map(fn (Request $request): array => [$request['date_from'], $request['date_to']])->all())->toBe([
            ['2026-10-14 00:00:00', '2026-10-18 23:59:59'],
            ['2026-10-14 00:00:00', '2026-10-17 23:59:59'],
            ['2026-10-14 00:00:00', '2026-10-16 23:59:59'],
        ]);
});

test('an answer at the row limit is complete when it reaches the day before the range', function (): void {
    // the newest days come first: the day after the range, the range, the day before it.
    // A cut off answer therefore loses the day before the range first.
    $rows = array_map(
        fn (int $number): array => [
            'date' => match ($number) {
                1 => '2026-10-16',
                FathomApi::ROW_LIMIT => '2026-10-14',
                default => '2026-10-15',
            },
            'entry_page' => "/{$number}",
            'uniques' => '1',
        ],
        range(1, FathomApi::ROW_LIMIT),
    );

    Http::fake(['api.usefathom.com/*' => Http::response($rows)]);

    $entries = (new FathomApi('secret-fathom-key', 'ABCDEFGH'))->entries('2026-10-15', '2026-10-15', [], 'UTC');

    expect($entries)->toHaveCount(FathomApi::ROW_LIMIT - 2)
        ->and(array_unique(array_column($entries, 'date')))->toBe(['2026-10-15'])
        ->and(fathomCalls())->toHaveCount(1);
});

test('a day is read when it fits into one answer of the api together with the day after it', function (): void {
    fakeFathomEntries(['2026-10-15' => 600, '2026-10-16' => 399]);

    $entries = (new FathomApi('secret-fathom-key', 'ABCDEFGH'))->entries('2026-10-15', '2026-10-15', [], 'UTC');

    expect($entries)->toHaveCount(600)
        ->and(fathomCalls())->toHaveCount(1);
});

test('two neighbouring days that do not fit into one answer of the api together fail before anything is imported', function (): void {
    // every answer also holds the day after the range, and that day comes first: the 600 rows
    // of the 16th leave room for 400 of the 600 rows of the 15th
    fakeFathomEntries(['2026-10-15' => 600, '2026-10-16' => 600]);

    expect(fn (): DataImport => importWithFathomKey(fathomExport(['2026-10-15' => 600, '2026-10-16' => 600]), $this))
        ->toThrow(ValidationException::class, 'On 2026-10-15 and the day after it, the site has more entry pages and sources')
        ->and(StatsVisitor::count())->toBe(0)
        ->and(fathomCalls())->toHaveCount(1);
});

test('a day with more entry pages and sources than one answer of the api holds fails before anything is imported', function (): void {
    $rows = array_map(
        fn (int $number): array => ['date' => '2026-10-15', 'entry_page' => "/{$number}", 'uniques' => '1'],
        range(1, FathomApi::ROW_LIMIT),
    );

    Http::fake(['api.usefathom.com/*' => Http::response($rows)]);

    expect(fn (): DataImport => importWithFathomKey("date,pathname,pageviews,visits,uniques\n2026-10-15,/1,1,1,1\n", $this))
        ->toThrow(ValidationException::class, 'more entry pages and sources')
        ->and(StatsVisitor::count())->toBe(0);
});

test('an export that needs more calls than the hourly limit of fathom allows fails before the first call', function (): void {
    Http::fake(['api.usefathom.com/*' => Http::response([])]);

    $entries = new FathomEntries(new FathomApi('secret-fathom-key', 'ABCDEFGH'), 'UTC');
    $day = CarbonImmutable::parse('2025-01-01');

    // 301 pages a day: two days and the day after them do not fit into one answer, so every
    // day is a date range of its own, except for the last two
    for ($days = 0; $days <= FathomApi::CALLS_PER_IMPORT + 1; $days++) {
        $date = $day->addDays($days)->format('Y-m-d');

        for ($page = 1; $page <= 301; $page++) {
            $entries->plan(['date' => $date, 'pathname' => "/{$page}"]);
        }
    }

    expect(fn (): int => $entries->fetch())
        ->toThrow(ValidationException::class, 'The export needs at least 551 calls to the Fathom API')
        ->and(fathomCalls())->toBeEmpty();
});

test('an import that is canceled while the entries are read stops calling fathom', function (): void {
    // the two days are two date ranges, and the import is canceled during the first call
    Http::fake(['api.usefathom.com/*' => function () {
        Cache::put('cancel_data_import_'.DataImport::sole()->id, true);

        return Http::response([]);
    }]);

    expect(fn (): DataImport => importWithFathomKey(fathomExport(['2026-10-15' => 500, '2026-10-16' => 500]), $this))
        ->toThrow(ImportCanceledException::class)
        ->and(fathomCalls())->toHaveCount(1)
        ->and(StatsVisitor::count())->toBe(0);

    Mail::assertQueued(DataImportCanceled::class);
});

test('the import waits for a rate limit of the fathom api that ends soon', function (): void {
    Http::fake(['api.usefathom.com/*' => Http::sequence()
        ->push(['message' => 'Too Many Attempts.'], 429, ['Retry-After' => '2'])
        ->push([['date' => '2026-10-15', 'entry_page' => '/', 'uniques' => '1']])]);

    importWithFathomKey("date,pathname,pageviews,visits,uniques\n2026-10-15,/,1,1,1\n", $this);

    expect(StatsVisitor::count())->toBe(1);

    Sleep::assertSequence([Sleep::for(2)->seconds()]);
});

test('the import also waits for a rate limit that names a date instead of seconds', function (): void {
    $this->travelTo('2026-12-01 12:00:00');

    Http::fake(['api.usefathom.com/*' => Http::sequence()
        ->push(['message' => 'Too Many Attempts.'], 429, ['Retry-After' => 'Tue, 01 Dec 2026 12:00:30 GMT'])
        ->push([['date' => '2026-10-15', 'entry_page' => '/', 'uniques' => '1']])]);

    importWithFathomKey("date,pathname,pageviews,visits,uniques\n2026-10-15,/,1,1,1\n", $this);

    expect(StatsVisitor::count())->toBe(1);

    Sleep::assertSequence([Sleep::for(30)->seconds()]);
});

test('a rate limit of the fathom api that lasts fails the import with a message, before anything is imported', function (): void {
    Http::fake(['api.usefathom.com/*' => Http::response(['message' => 'Too Many Attempts.'], 429, ['Retry-After' => '1800'])]);

    expect(fn (): DataImport => importWithFathomKey("date,pathname,pageviews,visits,uniques\n2026-10-15,/,1,1,1\n", $this))
        ->toThrow(ValidationException::class, 'Fathom accepts the next call in 30 minutes')
        ->and(StatsVisitor::count())->toBe(0)
        ->and(fathomCalls())->toHaveCount(1)
        ->and(DB::table('tracked_jobs')->value('output'))->toContain('API limit')->not->toContain('secret-fathom-key');

    Sleep::assertNeverSlept();
    Mail::assertQueued(DataImportFailed::class);
});

test('a key that fathom no longer accepts fails the import without a second try', function (): void {
    Http::fake(['api.usefathom.com/*' => Http::response(['message' => 'Unauthenticated.'], 401)]);

    expect(fn (): DataImport => importWithFathomKey("date,pathname,pageviews,visits,uniques\n2026-10-15,/,1,1,1\n", $this))
        ->toThrow(ValidationException::class, 'Fathom no longer accepts the API key')
        ->and(StatsVisitor::count())->toBe(0)
        ->and(fathomCalls())->toHaveCount(1);
});

test('an answer the fathom api fails to give is asked for again', function (): void {
    Http::fake(['api.usefathom.com/*' => Http::sequence()
        ->push('', 503)
        ->push([['date' => '2026-10-15', 'entry_page' => '/', 'uniques' => '1']])]);

    importWithFathomKey("date,pathname,pageviews,visits,uniques\n2026-10-15,/,1,1,1\n", $this);

    expect(StatsVisitor::count())->toBe(1)
        ->and(fathomCalls())->toHaveCount(2);
});

test('an answer of the fathom api that is not a list of rows fails the import with a message', function (): void {
    Http::fake(['api.usefathom.com/*' => Http::response(['error' => 'Something went wrong'])]);

    expect(fn (): DataImport => importWithFathomKey("date,pathname,pageviews,visits,uniques\n2026-10-15,/,1,1,1\n", $this))
        ->toThrow(ValidationException::class, 'The Fathom API did not answer (status 200)')
        ->and(StatsVisitor::count())->toBe(0)
        ->and(fathomCalls())->toHaveCount(3);
});

test('with a fathom api key an hourly export is rejected before the api is called', function (): void {
    Http::fake(['api.usefathom.com/*' => Http::response([])]);

    expect(fn (): DataImport => importWithFathomKey("date,pathname,pageviews,visits,uniques\n2026-10-15 13:00:00,/,1,1,1\n", $this))
        ->toThrow(ValidationException::class, 'grouped by day')
        ->and(StatsVisitor::count())->toBe(0)
        ->and(fathomCalls())->toBeEmpty();
});

test('with a fathom api key an hourly export is reported in the form', function (): void {
    Queue::fake();
    Http::fake(['api.usefathom.com/*' => Http::response([['uniques' => '1']])]);

    $hourly = UploadedFile::fake()->createWithContent('export.csv', "date,pathname,pageviews,visits,uniques\n2026-10-15 13:00:00,/,1,1,1\n");

    postFathomImport($this, ['file' => $hourly, 'fathom_api_key' => 'secret-fathom-key', 'fathom_site_id' => 'ABCDEFGH'])
        ->assertSessionHasErrors(['file' => 'With a Fathom API key the export has to be grouped by day (Date Grouping: Daily).']);

    expect(fathomCalls())->toBeEmpty();

    Queue::assertNothingPushed();

    // without a key an hourly export is imported as before
    postFathomImport($this, ['file' => $hourly])->assertSessionHasNoErrors();

    Queue::assertPushed(ProcessDataImportJob::class);
});

test('a fathom api key that fathom does not accept is reported in the form', function (): void {
    Queue::fake();
    Http::fake(['api.usefathom.com/*' => Http::response(['message' => 'Unauthenticated.'], 401)]);

    postFathomImport($this, ['fathom_api_key' => 'secret-fathom-key', 'fathom_site_id' => 'ABCDEFGH'])
        ->assertSessionHasErrors('fathom_api_key');

    // the key is not written to the session with the rest of the form input
    expect(session()->getOldInput('fathom_site_id'))->toBe('ABCDEFGH')
        ->and(session()->getOldInput('fathom_api_key'))->toBeNull()
        ->and(DataImport::count())->toBe(0);

    Queue::assertNothingPushed();
});

test('a fathom api key with a character that a key cannot hold is reported in the form and not sent', function (string $key): void {
    Queue::fake();
    Http::fake(['api.usefathom.com/*' => Http::response([['uniques' => '1']])]);

    // the HTTP client refuses a header with a control character, with a message that holds the key
    postFathomImport($this, ['fathom_api_key' => $key, 'fathom_site_id' => 'ABCDEFGH'])
        ->assertSessionHasErrors(['fathom_api_key' => 'The Fathom API key holds a character that is not part of a key. Please copy it again.']);

    expect(fathomCalls())->toBeEmpty();

    Queue::assertNothingPushed();
})->with([
    'a line break' => ["secret-fathom\nkey"],
    'a NUL byte' => ["secret-fathom\0key"],
    'a space' => ['secret-fathom key'],
]);

test('a fathom site the api key cannot see is reported in the form', function (): void {
    Queue::fake();
    Http::fake(['api.usefathom.com/*' => Http::response(['message' => 'No query results for model [App\\Model\\Site].'], 404)]);

    postFathomImport($this, ['fathom_api_key' => 'secret-fathom-key', 'fathom_site_id' => 'ZZZZZZZZ'])
        ->assertSessionHasErrors('fathom_site_id');

    Queue::assertNothingPushed();
});

test('a fathom api key and a fathom site id are only accepted together', function (): void {
    Queue::fake();
    Http::fake(['api.usefathom.com/*' => Http::response([['uniques' => '1']])]);

    postFathomImport($this, ['fathom_api_key' => 'secret-fathom-key'])->assertSessionHasErrors('fathom_site_id');
    postFathomImport($this, ['fathom_site_id' => 'ABCDEFGH'])->assertSessionHasErrors('fathom_api_key');

    expect(fathomCalls())->toBeEmpty();

    Queue::assertNothingPushed();
});

test('a checked fathom api key is passed to the import job and not stored with the import', function (): void {
    Queue::fake();
    Http::fake(['api.usefathom.com/*' => Http::response([['uniques' => '1']])]);

    postFathomImport($this, ['fathom_api_key' => 'secret-fathom-key', 'fathom_site_id' => 'ABCDEFGH'])
        ->assertSessionHasNoErrors();

    Queue::assertPushed(fn (ProcessDataImportJob $job): bool => $job->fathomApiKey === 'secret-fathom-key' && $job->fathomSiteId === 'ABCDEFGH');

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer secret-fathom-key') && $request['entity_id'] === 'ABCDEFGH');

    expect(DB::table('data_imports')->get()->toJson())->not->toContain('secret-fathom-key', 'ABCDEFGH');
});

test('a fathom import without an api key does not call fathom', function (): void {
    Queue::fake();

    postFathomImport($this)->assertSessionHasNoErrors();

    Queue::assertPushed(fn (ProcessDataImportJob $job): bool => $job->fathomApiKey === null && $job->fathomSiteId === null);

    expect(fathomCalls())->toBeEmpty();
});

test('a fathom api key is ignored for the other import types', function (): void {
    Queue::fake();

    $this->post(route('data-import.store'), [
        'project_id' => $this->project->uuid,
        'type' => DataImportType::VISITORS->value,
        'file' => UploadedFile::fake()->createWithContent('visitors.csv', "visitor_hash,time\nv1,2026-10-01 10:00:00\n"),
        'fathom_api_key' => 'secret-fathom-key',
        'fathom_site_id' => 'ABCDEFGH',
    ])->assertSessionHasNoErrors();

    Queue::assertPushed(fn (ProcessDataImportJob $job): bool => $job->fathomApiKey === null && $job->fathomSiteId === null);

    expect(fathomCalls())->toBeEmpty();
});

test('the fathom api key is encrypted in the queue', function (): void {
    $dataImport = DataImport::forceCreate([
        'type' => DataImportType::FATHOM,
        'team_id' => $this->team->id,
        'project_id' => $this->project->id,
        'created_by' => $this->user->id,
        'rows_max' => 1,
    ]);

    $job = new ProcessDataImportJob($dataImport, 'imports/export.csv', 'secret-fathom-key', 'ABCDEFGH');
    $payload = (fn (): string => $this->createPayload($job, 'low'))->call(Queue::connection('sync'));

    expect($payload)->not->toContain('secret-fathom-key')
        ->and(unserialize(decrypt(json_decode($payload)->data->command))->fathomApiKey)->toBe('secret-fathom-key');
});

test('an import with a fathom api key leaves the key in no table', function (): void {
    // the form checks the key with one call, the import then asks for the entries
    Http::fake(['api.usefathom.com/*' => fn (Request $request) => Http::response(isset($request['field_grouping'])
        ? [['date' => '2026-10-15', 'entry_page' => '/', 'uniques' => '1']]
        : [['uniques' => '1']])]);

    postFathomImport($this, ['fathom_api_key' => 'secret-fathom-key', 'fathom_site_id' => 'ABCDEFGH'])
        ->assertSessionHasNoErrors();

    expect(StatsVisitor::count())->toBe(1)
        ->and(fathomCalls())->toHaveCount(2);

    foreach (['data_imports', 'tracked_jobs'] as $table) {
        expect(DB::table($table)->get()->toJson())->not->toContain('secret-fathom-key');
    }
});
