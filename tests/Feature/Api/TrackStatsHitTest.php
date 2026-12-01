<?php

use App\Jobs\ResolvePendingStatsViews;
use App\Location\Position;
use App\Models\Project;
use App\Models\StatsVisitor;
use Database\Seeders\TestUserSeeder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Stevebauman\Location\Facades\Location;

const HIT_CHROME = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

beforeEach(function (): void {
    $this->seed(TestUserSeeder::class);
    $this->project = Project::first();
    $this->token = $this->project->createToken('test-token')->plainTextToken;

    $datacenter = new Position;
    $datacenter->isHosting = true;
    $datacenter->isProxy = false;
    $datacenter->asn = 16509; // AWS
    Location::fake(['20.42.1.5' => $datacenter]);

    // TestUserSeeder leaves the test user on the web guard; forget it so the
    // Bearer token (the project) wins over Sanctum's stateful session check.
    auth()->forgetGuards();
});

function hitPayload(array $overrides = [], array $headers = []): array
{
    return array_merge([
        'url' => 'https://example.com/blog/hello?utm_source=newsletter&utm_campaign=launch',
        'method' => 'GET',
        'status' => 200,
        'content_type' => 'text/html; charset=utf-8',
        'ip' => '198.51.100.30',
        'user_agent' => HIT_CHROME,
        'headers' => array_merge([
            'accept' => 'text/html,application/xhtml+xml',
            'sec-fetch-dest' => 'document',
            'sec-fetch-mode' => 'navigate',
            'referer' => 'https://www.google.com/',
        ], $headers),
    ], $overrides);
}

function hitVisitors(Project $project): array
{
    return StatsVisitor::withoutGlobalScopes()
        ->where('stats_visitors.project_id', $project->id)
        ->leftJoin('stats_track_sources', 'stats_track_sources.id', '=', 'stats_visitors.stats_track_source_id')
        ->leftJoin('stats_track_referers', 'stats_track_referers.id', '=', 'stats_visitors.stats_track_referer_id')
        ->leftJoin('stats_page_entries', 'stats_page_entries.id', '=', 'stats_visitors.stats_page_entry_id')
        ->get(['stats_visitors.id', 'stats_track_sources.name as source', 'stats_track_referers.name as referer', 'stats_page_entries.name as entry'])
        ->map(fn (StatsVisitor $visitor): array => ['source' => $visitor->source, 'referer' => $visitor->referer, 'entry' => $visitor->entry])
        ->all();
}

function hitPageViews(Project $project): array
{
    return DB::table('stats_visitor_pages')
        ->join('stats_pages', 'stats_pages.id', '=', 'stats_visitor_pages.stats_page_id')
        ->where('stats_visitor_pages.project_id', $project->id)
        ->pluck('stats_visitor_pages.views', 'stats_pages.name')
        ->map(fn (mixed $views): int => (int) $views)
        ->sortKeys()
        ->all();
}

test('a page request is tracked as a visitor with its source and as a page view', function (): void {
    $this->postJson('/api/v1/stats-hit', hitPayload(), apiHeaders($this->token))
        ->assertOk()
        ->assertExactJson(['message' => 'Stats Hit Request accepted.', 'tracked' => true]);

    expect(hitVisitors($this->project))->toBe([['source' => 'newsletter', 'referer' => 'google.com', 'entry' => '/blog/hello']])
        ->and(hitPageViews($this->project))->toBe(['/blog/hello' => 1]);

    $this->assertDatabaseHas('stats_view_batches', ['project_id' => $this->project->id, 'mode' => 'hit']);
});

test('later hits of the same visitor add page views but keep the first visit', function (): void {
    $this->postJson('/api/v1/stats-hit', hitPayload(), apiHeaders($this->token))->assertOk();
    $this->postJson('/api/v1/stats-hit', hitPayload(['url' => 'https://example.com/pricing'], ['referer' => 'https://example.com/blog/hello']), apiHeaders($this->token))->assertOk();
    $this->postJson('/api/v1/stats-hit', hitPayload(['url' => 'https://example.com/pricing', 'status' => 304, 'content_type' => null]), apiHeaders($this->token))->assertOk();

    expect(hitVisitors($this->project))->toBe([['source' => 'newsletter', 'referer' => 'google.com', 'entry' => '/blog/hello']])
        ->and(hitPageViews($this->project))->toBe(['/blog/hello' => 1, '/pricing' => 2]);
});

test('a referer without a scheme is recorded and an empty-like campaign value is ignored', function (): void {
    $this->postJson('/api/v1/stats-hit', hitPayload(['url' => 'https://example.com/?utm_source=0&ref=partner'], ['referer' => 'news.ycombinator.com/item']), apiHeaders($this->token))
        ->assertOk();

    expect(hitVisitors($this->project))->toBe([['source' => 'partner', 'referer' => 'news.ycombinator.com', 'entry' => '/']]);
});

test('a referer of the site itself is not recorded', function (): void {
    $this->postJson('/api/v1/stats-hit', hitPayload(['url' => 'https://example.com/'], ['referer' => 'https://www.example.com/about']), apiHeaders($this->token))
        ->assertOk();

    expect(hitVisitors($this->project))->toBe([['source' => null, 'referer' => null, 'entry' => '/']]);
});

test('requests that are no page view are not counted', function (array $overrides, array $headers): void {
    $this->postJson('/api/v1/stats-hit', hitPayload($overrides, $headers), apiHeaders($this->token))
        ->assertOk()
        ->assertExactJson(['message' => 'Not counted as a page view.', 'tracked' => false]);

    expect(hitVisitors($this->project))->toBe([]);
})->with([
    'a POST' => [['method' => 'POST'], []],
    'a prefetch' => [[], ['sec-purpose' => 'prefetch;prerender']],
    'an image request' => [[], ['sec-fetch-dest' => 'image']],
    'a fetch call without Sec-Fetch headers' => [['user_agent' => 'Mozilla/5.0 (Windows NT 10.0; rv:115.0) Gecko/20100101 Firefox/115.0'], ['sec-fetch-dest' => null, 'sec-fetch-mode' => null, 'accept' => 'application/json']],
    'a redirect' => [['status' => 301, 'content_type' => null], []],
    'the 404 page' => [['status' => 404], []],
    'a feed' => [['content_type' => 'application/rss+xml'], []],
    'an asset' => [['url' => 'https://example.com/app.css', 'content_type' => 'text/css'], []],
    'a bot' => [['user_agent' => 'curl/8.4.0'], []],
    'a Chrome user agent without Sec-Fetch headers' => [[], ['sec-fetch-dest' => null, 'sec-fetch-mode' => null]],
]);

test('referrer spam is not counted', function (): void {
    Storage::fake('local');

    $this->postJson('/api/v1/stats-hit', hitPayload([], ['referer' => 'https://shop.aocr.org/']), apiHeaders($this->token))
        ->assertOk()
        ->assertJson(['tracked' => false]);

    expect(hitVisitors($this->project))->toBe([]);
});

test('an old browser without Sec-Fetch headers is counted by what it accepts', function (): void {
    $this->postJson('/api/v1/stats-hit', hitPayload(
        ['user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_13_6) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/12.1 Safari/605.1.15'],
        ['sec-fetch-dest' => null, 'sec-fetch-mode' => null],
    ), apiHeaders($this->token))
        ->assertOk()
        ->assertJson(['tracked' => true]);
});

test('a long path is cut like the entry page, so both read the same name', function (): void {
    $path = '/'.str_repeat('a', 300);

    $this->postJson('/api/v1/stats-hit', hitPayload(['url' => 'https://example.com'.$path]), apiHeaders($this->token))
        ->assertOk();

    $entry = hitVisitors($this->project)[0]['entry'];

    expect(mb_strlen($entry))->toBeLessThanOrEqual(255)
        ->and(hitPageViews($this->project))->toBe([$entry => 1]);
});

test('a visitor from a datacenter IP leaves no view waiting for a retry', function (): void {
    config(['location.datacenter_ip_filter' => true]);
    Queue::fake([ResolvePendingStatsViews::class]);

    $this->postJson('/api/v1/stats-hit', hitPayload(['ip' => '20.42.1.5']), apiHeaders($this->token))->assertOk();

    expect(hitVisitors($this->project))->toBe([]);
    Queue::assertNotPushed(ResolvePendingStatsViews::class);
});

test('reaching the monthly event limit records nothing', function (): void {
    $this->skipUnlessSaas();

    $team = $this->project->team;
    $team->update(['events_count_monthly' => $team->owner->sparkPlan()->options['Events']]);

    $this->postJson('/api/v1/stats-hit', hitPayload(), apiHeaders($this->token))
        ->assertOk()
        ->assertExactJson(['message' => 'Monthly event limit reached.', 'pause' => 3600]);

    expect(hitVisitors($this->project))->toBe([]);
});

test('an invalid hit is rejected with 422', function (): void {
    $this->postJson('/api/v1/stats-hit', hitPayload(['url' => 'not a url', 'status' => null]), apiHeaders($this->token))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['url', 'status']);
});

test('a url that is no http or https url with a host is rejected with 422', function (mixed $url): void {
    $this->postJson('/api/v1/stats-hit', hitPayload(['url' => $url]), apiHeaders($this->token))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['url']);
})->with([
    'a path' => ['/blog/hello'],
    'no host' => ['https://'],
    'another scheme' => ['ftp://example.com/blog/hello'],
    'an array' => [['https://example.com/blog/hello']],
]);

test('a query string with characters that browsers send unencoded is counted', function (string $source): void {
    $this->postJson('/api/v1/stats-hit', hitPayload(['url' => 'https://example.com/blog/hello?utm_source='.$source]), apiHeaders($this->token))
        ->assertOk()
        ->assertJson(['tracked' => true]);

    expect(hitVisitors($this->project))->toBe([['source' => $source, 'referer' => 'google.com', 'entry' => '/blog/hello']]);
})->with([
    'a pipe' => ['laravel|php'],
    'curly braces' => ['{keyword}'],
    'a percent sign without an escape' => ['50%off'],
]);

test('hits use the page view rate limit bucket', function (): void {
    RateLimiter::for('page-views', fn () => Limit::perMinute(1)->by('page-views-test'));

    $this->postJson('/api/v1/stats-hit', hitPayload(), apiHeaders($this->token))->assertOk();
    $this->postJson('/api/v1/stats-hit', hitPayload(), apiHeaders($this->token))->assertTooManyRequests();
});
