<?php

use App\Enums\DataImportType;
use App\Helpers\ImportHelper;
use App\Jobs\ProcessDataImportJob;
use App\Models\DataImport;
use App\Models\Project;
use App\Models\StatsPage;
use App\Models\StatsUser;
use App\Models\StatsVisitor;
use App\Models\User;
use App\Validators\BaseStatsValidator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalTeam()->create();
    $this->team = $this->user->currentTeam;
    $this->team->update(['timezone' => 'UTC']);
    $this->project = Project::factory()->create(['team_id' => $this->team->id, 'domain' => 'example.com']);
    $this->actingAs($this->user);

    Mail::fake();
});

function runImport(DataImportType $type, string $csv, object $test): DataImport
{
    $dataImport = DataImport::forceCreate([
        'type' => $type,
        'team_id' => $test->team->id,
        'project_id' => $test->project->id,
        'created_by' => $test->user->id,
        'rows_max' => max(1, substr_count(trim($csv), "\n")),
    ]);

    $path = 'imports/'.$type->value.'-'.$dataImport->id.'.csv';
    Storage::put($path, $csv);

    dispatch_sync(new ProcessDataImportJob($dataImport, $path));

    return $dataImport->refresh();
}

function viewTotals(Project $project): array
{
    return [
        'views' => (int) DB::table('stats_visitor_views')->where('project_id', $project->id)->sum('views'),
        'viewers' => DB::table('stats_visitor_views')->where('project_id', $project->id)->count(),
    ];
}

test('the user import resolves the documented tracking columns, also when some cells are empty', function (): void {
    runImport(DataImportType::USERS, "id,time,track_source,page_entry\n1,2026-10-01 10:00:00,newsletter,/blog\n2,2026-10-01 11:00:00,,\n", $this);

    $user = StatsUser::with(['statsTrackSource', 'statsPageEntry'])->whereKey(1)->sole();

    expect(StatsUser::count())->toBe(2)
        ->and($user->statsTrackSource->name)->toBe('newsletter')
        ->and($user->statsPageEntry->name)->toBe('/blog');
});

test('visitors are imported with tracking lookups and tagged with the import', function (): void {
    $dataImport = runImport(DataImportType::VISITORS, implode("\n", [
        'visitor_hash,time,track_referer,track_source,page_entry',
        'v1,2026-10-01 10:00:00,www.google.com,newsletter,/pricing',
        'v2,2026-10-01 11:00:00,,,/',
    ])."\n", $this);

    $visitor = StatsVisitor::where('visitor_hash', 'v1')->sole();

    expect(StatsVisitor::count())->toBe(2)
        ->and($visitor->data_import_id)->toBe($dataImport->id)
        ->and($visitor->stats_track_source_id)->not->toBeNull()
        ->and($visitor->stats_track_referer_id)->not->toBeNull()
        ->and($visitor->stats_page_entry_id)->not->toBeNull();
});

test('a visitor import looks up each distinct tracking value once and leaves no cache behind', function (): void {
    $rows = ['visitor_hash,time,track_referer'];
    foreach (range(1, 20) as $i) {
        $rows[] = "v{$i},2026-10-01 10:00:00,www.google.com";
    }

    $refererQueries = 0;
    DB::listen(function ($query) use (&$refererQueries): void {
        if (str_contains($query->sql, 'stats_track_referers')) {
            $refererQueries++;
        }
    });

    runImport(DataImportType::VISITORS, implode("\n", $rows)."\n", $this);

    expect(StatsVisitor::count())->toBe(20)
        ->and(StatsVisitor::distinct()->count('stats_track_referer_id'))->toBe(1)
        ->and($refererQueries)->toBeLessThanOrEqual(2)
        ->and(StatsVisitor::$cacheTrackingLookups)->toBeFalse();
});

test('a visitor import keeps an already known visitor untouched', function (): void {
    runImport(DataImportType::VISITORS, "visitor_hash,time,page_entry\nv1,2026-10-01 10:00:00,/live\n", $this);
    $dataImport = runImport(DataImportType::VISITORS, "visitor_hash,time,page_entry\nv1,2026-10-02 10:00:00,/import\n", $this);

    expect(StatsVisitor::where('visitor_hash', 'v1')->sole()->data_import_id)->not->toBe($dataImport->id);
});

test('page views attach to known visitors and drop unknown ones without retrying', function (): void {
    runImport(DataImportType::VISITORS, "visitor_hash,time\nv1,2026-10-01 10:00:00\n", $this);

    runImport(DataImportType::PAGE_VIEWS, implode("\n", [
        'visitor_hash,page,views',
        'v1,/pricing?ref=x,3',
        'v1,/,1',
        'unknown,/,5',
    ])."\n", $this);

    expect(viewTotals($this->project))->toBe(['views' => 4, 'viewers' => 1])
        ->and(StatsPage::pluck('name')->sort()->values()->all())->toBe(['/', '/pricing'])
        ->and(DB::table('stats_views_pending')->count())->toBe(0)
        ->and($this->project->refresh()->page_views_since)->not->toBeNull();
});

test('rolling back a visitor import removes its page views too', function (): void {
    $visitorImport = runImport(DataImportType::VISITORS, "visitor_hash,time\nv1,2026-10-01 10:00:00\n", $this);
    $pageViewImport = runImport(DataImportType::PAGE_VIEWS, "visitor_hash,page,views\nv1,/,2\n", $this);

    $this->post(route('data-import.rollback', $pageViewImport))->assertForbidden();
    $this->post(route('data-import.rollback', $visitorImport))->assertRedirect();

    expect(StatsVisitor::count())->toBe(0)
        ->and(viewTotals($this->project))->toBe(['views' => 0, 'viewers' => 0]);
})->skip(fn (): bool => config('app.app_type') !== 'saas', 'rollback needs the SaaS plan options');

test('a fathom export keeps visitors, page views, entry pages and sources exact per day', function (): void {
    $csv = implode("\n", [
        'date,utm_source,utm_medium,utm_campaign,utm_term,utm_content,referrer_hostname,referrer_pathname,hostname,pathname,ai_source,pageviews,visits,uniques',
        '2026-10-15,,,,,,,,https://example.com,/,,10,4,4',
        '2026-10-15,laravelnews,link,laravelnews,,,laravel-news.com,/,https://example.com,/daily/post,,3,2,2',
        '2026-10-15,,,,,,www.google.com,/,https://example.com,/daily,,2,0,1',
        '2026-10-16,,,,,,,,https://example.com,/,,1,1,1',
    ])."\n";

    $dataImport = runImport(DataImportType::FATHOM, $csv, $this);

    $visitorsPerDay = StatsVisitor::query()
        ->selectRaw('time::date AS day, count(*) AS visitors')
        ->groupBy('day')->orderBy('day')
        ->pluck('visitors', 'day')->map(fn ($count): int => (int) $count)->all();

    $pageViews = DB::table('stats_visitor_pages')
        ->join('stats_pages', 'stats_pages.id', '=', 'stats_visitor_pages.stats_page_id')
        ->where('stats_visitor_pages.project_id', $this->project->id)
        ->groupBy('stats_pages.name')
        ->selectRaw('stats_pages.name, sum(views) AS views, count(*) AS viewers')
        ->get()->keyBy('name');

    expect($visitorsPerDay)->toBe(['2026-10-15' => 6, '2026-10-16' => 1])
        ->and(viewTotals($this->project))->toBe(['views' => 16, 'viewers' => 7])
        ->and((int) $pageViews['/daily']->views)->toBe(2)
        ->and((int) $pageViews['/daily']->viewers)->toBe(1)
        ->and((int) $pageViews['/daily/post']->viewers)->toBe(2)
        ->and(StatsVisitor::whereNotNull('stats_track_campaign_id')->count())->toBe(2)
        ->and(StatsVisitor::where('data_import_id', $dataImport->id)->count())->toBe(7)
        ->and($dataImport->rows_max)->toBe(7)
        ->and($dataImport->rows_imported)->toBe(7);
});

test('a large fathom export is streamed instead of loaded into memory', function (): void {
    // rows without traffic keep the test fast, the reader still has to get through them
    $csv = implode("\n", [
        'date,referrer_hostname,pathname,pageviews,visits,uniques',
        '2026-10-15,,/,3,2,2',
        ...array_fill(0, 20000, '2026-10-15,,/empty,0,0,0'),
        '2026-10-15,www.google.com,/daily,2,0,1',
        '2026-10-16,,/,1,1,1',
    ])."\n";

    memory_reset_peak_usage();
    $before = memory_get_peak_usage();

    $dataImport = runImport(DataImportType::FATHOM, $csv, $this);

    expect(memory_get_peak_usage() - $before)->toBeLessThan(16 * 1024 * 1024)
        ->and(StatsVisitor::count())->toBe(3)
        ->and(viewTotals($this->project))->toBe(['views' => 6, 'viewers' => 3])
        ->and($dataImport->rows_max)->toBe(3)
        ->and($dataImport->rows_imported)->toBe(3);
});

test('a fathom export with an invalid row is rejected before anything is imported', function (): void {
    $csv = implode("\n", [
        'date,pathname,pageviews,visits,uniques',
        '2026-10-15,/,1,1,1',
        '2026-10-16,/,,1,1',
    ])."\n";

    expect(fn (): DataImport => runImport(DataImportType::FATHOM, $csv, $this))
        ->toThrow(ValidationException::class, 'The 3.pageviews field is required.')
        ->and(StatsVisitor::count())->toBe(0);
});

test('a fathom export has to be a csv file', function (): void {
    $this->post(route('data-import.store'), [
        'project_id' => $this->project->uuid,
        'type' => DataImportType::FATHOM->value,
        'file' => UploadedFile::fake()->create('export.xlsx', 10, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
    ])->assertSessionHasErrors('file');
});

test('a fathom export with NUL bytes for an unknown country can be uploaded', function (): void {
    Queue::fake();

    $csv = "date,pathname,country,country_code,pageviews,visits,uniques\n2026-10-15,/,\0\0,\0\0,1,1,1\n";

    $this->post(route('data-import.store'), [
        'project_id' => $this->project->uuid,
        'type' => DataImportType::FATHOM->value,
        'file' => UploadedFile::fake()->createWithContent('export.csv', $csv),
    ])->assertSessionHasNoErrors();

    Queue::assertPushed(ProcessDataImportJob::class);
});

test('two spellings of one page are counted as one page of the visitor', function (): void {
    runImport(DataImportType::FATHOM, implode("\n", [
        'date,pathname,pageviews,visits,uniques',
        '2026-10-15,/daily/,1,1,1',
        '2026-10-15,/daily,2,0,1',
    ])."\n", $this);

    expect(StatsVisitor::count())->toBe(1)
        ->and(DB::table('stats_visitor_pages')->where('project_id', $this->project->id)->count())->toBe(1)
        ->and(viewTotals($this->project))->toBe(['views' => 3, 'viewers' => 1]);
});

test('a page gets its further viewers from visitors who entered on another page', function (): void {
    // "/pricing" has three viewers: two visitors entered there, the third one entered on "/blog".
    // The first row needs a viewer without an entry, and that is never its own visitor or the
    // visitor of the second row, who have both viewed the page already.
    runImport(DataImportType::FATHOM, implode("\n", [
        'date,referrer_hostname,pathname,pageviews,visits,uniques',
        '2026-10-15,www.google.com,/pricing,2,1,2',
        '2026-10-15,,/pricing,1,1,1',
        '2026-10-15,,/blog,1,1,1',
    ])."\n", $this);

    $viewersOfPricing = DB::table('stats_visitor_pages')
        ->join('stats_pages', 'stats_pages.id', '=', 'stats_visitor_pages.stats_page_id')
        ->where('stats_visitor_pages.project_id', $this->project->id)
        ->where('stats_pages.name', '/pricing')
        ->count();

    expect(StatsVisitor::count())->toBe(3)
        ->and($viewersOfPricing)->toBe(3)
        ->and(viewTotals($this->project))->toBe(['views' => 4, 'viewers' => 3]);
});

test('the visitors of a fathom day stay on that day when daylight saving time starts', function (): void {
    $this->team->update(['timezone' => 'Europe/Berlin']);

    runImport(DataImportType::FATHOM, "date,pathname,pageviews,visits,uniques\n2026-03-29,/,24,24,24\n", $this);

    expect(StatsVisitor::query()->pluck('time')->map(fn (string $time): string => substr($time, 0, 10))->unique()->all())
        ->toBe(['2026-03-29']);
});

test('fathom names of operating systems and browsers are stored like live tracking', function (): void {
    runImport(DataImportType::FATHOM, implode("\n", [
        'date,pathname,operating_system,browser,pageviews,visits,uniques',
        '2026-10-15,/,OS X,Edge,1,1,1',
        '2026-10-15,/a,AndroidOS,Samsung Internet,1,1,1',
    ])."\n", $this);

    expect(DB::table('stats_device_platforms')->orderBy('name')->pluck('name')->all())->toBe(['Android', 'Mac'])
        ->and(DB::table('stats_device_browsers')->orderBy('name')->pluck('name')->all())->toBe(['Chrome', 'Microsoft Edge']);
});

test('a fathom export that is not sorted by date keeps every visitor', function (): void {
    $csv = implode("\n", [
        'date,pathname,pageviews,visits,uniques',
        '2026-10-15,/,1,1,1',
        '2026-10-16,/,1,1,1',
        '2026-10-15,/,1,1,1',
    ])."\n";

    runImport(DataImportType::FATHOM, $csv, $this);

    expect(StatsVisitor::count())->toBe(3)
        ->and(viewTotals($this->project))->toBe(['views' => 3, 'viewers' => 3]);
});

test('the rows of an upload are counted without loading the file', function (): void {
    $file = UploadedFile::fake()->createWithContent('export.csv', "date,pathname,pageviews\n".str_repeat("2026-10-15,/,1\n", 20000));

    memory_reset_peak_usage();
    $before = memory_get_peak_usage();

    expect(ImportHelper::countImportRows($file))->toBe(20000)
        ->and(memory_get_peak_usage() - $before)->toBeLessThan(8 * 1024 * 1024);
});

test('a fathom export with unknown columns is rejected before the import starts', function (): void {
    $dataImport = new DataImport;
    $dataImport->type = DataImportType::FATHOM;

    expect(fn () => resolve(BaseStatsValidator::class)->validateImportFields($dataImport, ['date', 'pathname', 'pageviews', 'revenue']))
        ->toThrow(ValidationException::class);
});

test('a fathom export with the country dimension is accepted and stores the country like live tracking', function (): void {
    $columns = 'date,referrer_hostname,pathname,country,country_code,pageviews,visits,uniques';

    $dataImport = new DataImport;
    $dataImport->type = DataImportType::FATHOM;
    resolve(BaseStatsValidator::class)->validateImportFields($dataImport, explode(',', $columns));

    // Fathom writes NUL bytes into both columns when it does not know the country
    runImport(DataImportType::FATHOM, implode("\n", [
        $columns,
        '2026-10-15,,/,United States of America,US,2,2,2',
        "2026-10-15,,/,\0\0,\0\0,1,1,1",
    ])."\n", $this);

    expect(StatsVisitor::count())->toBe(3)
        ->and(StatsVisitor::whereNull('stats_location_country_id')->count())->toBe(1)
        ->and(DB::table('stats_location_countries')->pluck('name')->all())->toBe(['United States (US)']);
});

test('tool imports are offered as cards, not as raw import types', function (): void {
    $this->get(route('data-import.index'))
        ->assertInertia(fn ($page) => $page
            ->where('importTypes', fn ($types): bool => collect($types)->pluck('id')->doesntContain(DataImportType::FATHOM->value))
            ->where('toolImportTypes.0.id', DataImportType::FATHOM->value)
            ->where('toolImportTypes.0.domain', 'usefathom.com'));
});
