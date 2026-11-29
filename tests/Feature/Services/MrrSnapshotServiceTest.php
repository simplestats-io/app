<?php

use App\DTOs\StatsFilterDto;
use App\Enums\StatsRangeType;
use App\Enums\SubscriptionInterval;
use App\Models\Project;
use App\Models\User;
use App\Services\MrrAggregationService;
use Carbon\CarbonImmutable;
use Database\Seeders\TestUserSeeder;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-06-21 12:00:00');

    $this->seed(TestUserSeeder::class);
    $this->user = User::where('email', config('app.test.user')['email'])->firstOrFail();
    $this->project = Project::first();

    $this->team = $this->project->team;
    $this->pid = $this->project->id;

    DB::table('stats_payments')->delete();
    DB::table('stats_users')->delete();

    auth()->setUser($this->user);
    Context::add('team_id', $this->team->id);

    $this->service = resolve(MrrAggregationService::class);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

function insertStatsUser(string $id, int $teamId, int $projectId, ?int $sourceId = null): void
{
    DB::table('stats_users')->insert([
        'id' => $id,
        'team_id' => $teamId,
        'project_id' => $projectId,
        'stats_track_source_id' => $sourceId,
        'time' => '2026-01-01 00:00:00',
        'time_utc' => '2026-01-01 00:00:00',
    ]);
}

function insertPayment(string $id, string $userId, int $teamId, int $projectId, float $net, ?SubscriptionInterval $interval, string $time, ?float $origNet = null, ?string $origCurrency = null): void
{
    DB::table('stats_payments')->insert([
        'id' => $id,
        'stats_user_id' => $userId,
        'team_id' => $teamId,
        'project_id' => $projectId,
        'gross' => $net,
        'net' => $net,
        'currency' => 'EUR',
        'orig_gross' => $origNet,
        'orig_net' => $origNet,
        'orig_currency' => $origCurrency,
        'subscription_interval' => $interval?->value,
        'counter' => 1,
        'time' => $time,
        'time_utc' => $time,
    ]);
}

function dayFilter(int $projectId, string $rangeStart, int $trackSource = 0): StatsFilterDto
{
    return new StatsFilterDto(
        projectId: $projectId, rangeAmount: 1, rangeType: StatsRangeType::DAY,
        rangeStart: CarbonImmutable::parse($rangeStart), comparison: '0',
        trackSource: $trackSource,
    );
}

it('counts a monthly subscription in full and a yearly one as net/12', function (): void {
    insertStatsUser('u-month', $this->team->id, $this->pid);
    insertStatsUser('u-year', $this->team->id, $this->pid);
    insertPayment('p-month', 'u-month', $this->team->id, $this->pid, 50, SubscriptionInterval::MONTH, '2026-06-15 10:00:00');
    insertPayment('p-year', 'u-year', $this->team->id, $this->pid, 1200, SubscriptionInterval::YEAR, '2026-06-15 10:00:00');

    $snapshot = $this->service->getMrrSnapshot(dayFilter($this->pid, '2026-06-21'));

    expect($snapshot['mrr'])->toBe(150.0)
        ->and($snapshot['arr'])->toBe(1800.0);
});

it('counts a quarterly subscription as net/3', function (): void {
    insertStatsUser('u-quarter', $this->team->id, $this->pid);
    insertPayment('p-quarter', 'u-quarter', $this->team->id, $this->pid, 90, SubscriptionInterval::QUARTER, '2026-06-15 10:00:00');

    $snapshot = $this->service->getMrrSnapshot(dayFilter($this->pid, '2026-06-21'));

    expect($snapshot['mrr'])->toBe(30.0)
        ->and($snapshot['arr'])->toBe(360.0);
});

it('deduplicates per user and only counts the latest recurring payment', function (): void {
    insertStatsUser('u-1', $this->team->id, $this->pid);
    insertPayment('p-old', 'u-1', $this->team->id, $this->pid, 30, SubscriptionInterval::MONTH, '2026-06-01 10:00:00');
    insertPayment('p-new', 'u-1', $this->team->id, $this->pid, 50, SubscriptionInterval::MONTH, '2026-06-15 10:00:00');

    $snapshot = $this->service->getMrrSnapshot(dayFilter($this->pid, '2026-06-21'));

    expect($snapshot['mrr'])->toBe(50.0);
});

it('drops a subscription whose last payment falls outside the interval window (churn)', function (): void {
    insertStatsUser('u-1', $this->team->id, $this->pid);
    // Last monthly payment in April, snapshot in June -> well past month + grace.
    insertPayment('p-1', 'u-1', $this->team->id, $this->pid, 50, SubscriptionInterval::MONTH, '2026-04-01 10:00:00');

    $snapshot = $this->service->getMrrSnapshot(dayFilter($this->pid, '2026-06-21'));

    expect($snapshot['mrr'])->toBe(0.0);
});

it('keeps a quarterly subscription active for three months plus grace', function (): void {
    insertStatsUser('u-active', $this->team->id, $this->pid);
    insertStatsUser('u-churned', $this->team->id, $this->pid);
    // Snapshot as of 2026-06-21 12:00 -> the quarter window (three months + 3 grace days) starts 2026-03-18 12:00.
    insertPayment('p-active', 'u-active', $this->team->id, $this->pid, 90, SubscriptionInterval::QUARTER, '2026-03-19 10:00:00');
    insertPayment('p-churned', 'u-churned', $this->team->id, $this->pid, 60, SubscriptionInterval::QUARTER, '2026-03-17 10:00:00');

    $snapshot = $this->service->getMrrSnapshot(dayFilter($this->pid, '2026-06-21'));

    expect($snapshot['mrr'])->toBe(30.0);
});

it('ignores one-time payments', function (): void {
    insertStatsUser('u-1', $this->team->id, $this->pid);
    insertPayment('p-1', 'u-1', $this->team->id, $this->pid, 500, null, '2026-06-20 10:00:00');

    $snapshot = $this->service->getMrrSnapshot(dayFilter($this->pid, '2026-06-21'));

    expect($snapshot['mrr'])->toBe(0.0)
        ->and($snapshot['arr'])->toBe(0.0);
});

it('reflects subscription growth between range start and range end', function (): void {
    insertStatsUser('u-1', $this->team->id, $this->pid);
    // First payment lands inside the month range (after start, before end).
    insertPayment('p-1', 'u-1', $this->team->id, $this->pid, 40, SubscriptionInterval::MONTH, '2026-06-10 10:00:00');

    $filter = new StatsFilterDto(
        projectId: $this->pid, rangeAmount: 1, rangeType: StatsRangeType::MONTH,
        rangeStart: CarbonImmutable::parse('2026-06-21'), comparison: '0',
    );

    $snapshot = $this->service->getMrrSnapshot($filter);

    // Active at range end, did not exist yet at range start.
    expect($snapshot['mrr'])->toBe(40.0)
        ->and($snapshot['mrr_prev'])->toBe(0.0);
});

it('attributes MRR per channel via the source filter', function (): void {
    $sourceId = DB::table('stats_track_sources')->insertGetId([
        'team_id' => $this->team->id,
        'name' => 'newsletter',
        'created_at' => '2026-06-01 12:00:00',
        'updated_at' => '2026-06-01 12:00:00',
    ]);

    insertStatsUser('u-newsletter', $this->team->id, $this->pid, $sourceId);
    insertStatsUser('u-direct', $this->team->id, $this->pid);
    insertPayment('p-newsletter', 'u-newsletter', $this->team->id, $this->pid, 50, SubscriptionInterval::MONTH, '2026-06-15 10:00:00');
    insertPayment('p-direct', 'u-direct', $this->team->id, $this->pid, 80, SubscriptionInterval::MONTH, '2026-06-15 10:00:00');

    $unfiltered = $this->service->getMrrSnapshot(dayFilter($this->pid, '2026-06-21'));
    $filtered = $this->service->getMrrSnapshot(dayFilter($this->pid, '2026-06-21', $sourceId));

    expect($unfiltered['mrr'])->toBe(130.0)
        ->and($filtered['mrr'])->toBe(50.0);
});

it('reports the same current MRR for day and month ranges (as-of now, not the future bucket end)', function (): void {
    insertStatsUser('u-1', $this->team->id, $this->pid);
    // Last monthly payment on May 20: still active today (June 21, within grace),
    // but already lapsed relative to the month-end (June 30) bucket boundary.
    insertPayment('p-1', 'u-1', $this->team->id, $this->pid, 60, SubscriptionInterval::MONTH, '2026-05-20 10:00:00');

    $day = $this->service->getMrrSnapshot(dayFilter($this->pid, '2026-06-21'));

    $month = $this->service->getMrrSnapshot(new StatsFilterDto(
        projectId: $this->pid, rangeAmount: 6, rangeType: StatsRangeType::MONTH,
        rangeStart: CarbonImmutable::parse('2026-06-21'), comparison: '0',
    ));

    expect($day['mrr'])->toBe(60.0)
        ->and($month['mrr'])->toBe(60.0);
});

it('caps the latest time-series bucket at now so it matches the day snapshot', function (): void {
    insertStatsUser('u-1', $this->team->id, $this->pid);
    insertPayment('p-1', 'u-1', $this->team->id, $this->pid, 60, SubscriptionInterval::MONTH, '2026-05-20 10:00:00');

    $series = $this->service->getMrrTimeSeries(new StatsFilterDto(
        projectId: $this->pid, rangeAmount: 6, rangeType: StatsRangeType::MONTH,
        rangeStart: CarbonImmutable::parse('2026-06-21'), comparison: '0',
    ));

    expect(collect($series)->first()['mrr'])->toBe(60.0);
});

it('returns zero when there are no recurring payments', function (): void {
    $snapshot = $this->service->getMrrSnapshot(dayFilter($this->pid, '2026-06-21'));

    expect($snapshot['mrr'])->toBe(0.0)
        ->and($snapshot['arr'])->toBe(0.0)
        ->and($snapshot['mrr_prev'])->toBe(0.0);
});

function monthFilter(int $projectId, string $rangeStart, int $rangeAmount, int $trackSource = 0): StatsFilterDto
{
    return new StatsFilterDto(
        projectId: $projectId, rangeAmount: $rangeAmount, rangeType: StatsRangeType::MONTH,
        rangeStart: CarbonImmutable::parse($rangeStart), comparison: '0',
        trackSource: $trackSource,
    );
}

it('builds one MRR snapshot per bucket and reflects churn over time', function (): void {
    insertStatsUser('u-1', $this->team->id, $this->pid);
    // One monthly payment in March that is never renewed -> active only in its window.
    insertPayment('p-1', 'u-1', $this->team->id, $this->pid, 30, SubscriptionInterval::MONTH, '2026-03-10 10:00:00');

    $series = $this->service->getMrrTimeSeries(monthFilter($this->pid, '2026-06-21', 6));

    // Buckets ordered newest first: 06, 05, 04, 03, 02, 01.
    expect(collect($series)->pluck('mrr')->all())->toBe([0.0, 0.0, 0.0, 30.0, 0.0, 0.0]);
});

it('normalises yearly to net/12 and counts monthly in full per bucket', function (): void {
    insertStatsUser('u-month', $this->team->id, $this->pid);
    insertStatsUser('u-year', $this->team->id, $this->pid);
    insertPayment('p-month', 'u-month', $this->team->id, $this->pid, 50, SubscriptionInterval::MONTH, '2026-06-15 10:00:00');
    insertPayment('p-year', 'u-year', $this->team->id, $this->pid, 1200, SubscriptionInterval::YEAR, '2026-06-15 10:00:00');

    $series = $this->service->getMrrTimeSeries(dayFilter($this->pid, '2026-06-21'));

    expect(collect($series)->pluck('mrr')->all())->toBe([150.0]);
});

it('normalises quarterly to net/3 and keeps it for three monthly buckets', function (): void {
    insertStatsUser('u-1', $this->team->id, $this->pid);
    // One quarterly payment in January that is never renewed -> active for three months.
    insertPayment('p-1', 'u-1', $this->team->id, $this->pid, 90, SubscriptionInterval::QUARTER, '2026-01-10 10:00:00');

    $series = $this->service->getMrrTimeSeries(monthFilter($this->pid, '2026-06-21', 6));

    // Buckets ordered newest first: 06, 05, 04, 03, 02, 01.
    expect(collect($series)->pluck('mrr')->all())->toBe([0.0, 0.0, 0.0, 30.0, 30.0, 30.0]);
});

it('attributes the MRR line per channel via the source filter', function (): void {
    $sourceId = DB::table('stats_track_sources')->insertGetId([
        'team_id' => $this->team->id,
        'name' => 'newsletter',
        'created_at' => '2026-06-01 12:00:00',
        'updated_at' => '2026-06-01 12:00:00',
    ]);

    insertStatsUser('u-newsletter', $this->team->id, $this->pid, $sourceId);
    insertStatsUser('u-direct', $this->team->id, $this->pid);
    insertPayment('p-newsletter', 'u-newsletter', $this->team->id, $this->pid, 50, SubscriptionInterval::MONTH, '2026-06-15 10:00:00');
    insertPayment('p-direct', 'u-direct', $this->team->id, $this->pid, 80, SubscriptionInterval::MONTH, '2026-06-15 10:00:00');

    $unfiltered = $this->service->getMrrTimeSeries(dayFilter($this->pid, '2026-06-21'));
    $filtered = $this->service->getMrrTimeSeries(dayFilter($this->pid, '2026-06-21', $sourceId));

    expect(collect($unfiltered)->first()['mrr'])->toBe(130.0)
        ->and(collect($filtered)->first()['mrr'])->toBe(50.0);
});

it('returns a zero line when there are no recurring payments', function (): void {
    $series = $this->service->getMrrTimeSeries(dayFilter($this->pid, '2026-06-21'));

    expect($series)->toHaveCount(1)
        ->and(collect($series)->pluck('mrr')->all())->toBe([0.0]);
});

it('matches the headline snapshot on the latest bucket', function (): void {
    insertStatsUser('u-1', $this->team->id, $this->pid);
    insertPayment('p-1', 'u-1', $this->team->id, $this->pid, 50, SubscriptionInterval::MONTH, '2026-06-15 10:00:00');

    $filter = dayFilter($this->pid, '2026-06-21');

    $series = $this->service->getMrrTimeSeries($filter);
    $snapshot = $this->service->getMrrSnapshot($filter);

    expect(collect($series)->first()['mrr'])->toBe($snapshot['mrr']);
});

it('counts active subscribers per bucket and drops them on churn', function (): void {
    insertStatsUser('u-1', $this->team->id, $this->pid);
    insertStatsUser('u-2', $this->team->id, $this->pid);
    // u-1 active in June, u-2 only paid in March -> churned by June, active in March.
    insertPayment('p-1', 'u-1', $this->team->id, $this->pid, 50, SubscriptionInterval::MONTH, '2026-06-15 10:00:00');
    insertPayment('p-2', 'u-2', $this->team->id, $this->pid, 30, SubscriptionInterval::MONTH, '2026-03-10 10:00:00');

    $series = $this->service->getMrrTimeSeries(monthFilter($this->pid, '2026-06-21', 6));

    // Buckets ordered newest first: 06, 05, 04, 03, 02, 01.
    expect(collect($series)->pluck('subscribers')->all())->toBe([1, 0, 0, 1, 0, 0]);
});

it('reports a zero subscriber count when there are no recurring payments', function (): void {
    $series = $this->service->getMrrTimeSeries(dayFilter($this->pid, '2026-06-21'));

    expect(collect($series)->pluck('subscribers')->all())->toBe([0]);
});

it('classifies a new subscription and its later churn as movements', function (): void {
    insertStatsUser('u-1', $this->team->id, $this->pid);
    insertPayment('p-1', 'u-1', $this->team->id, $this->pid, 30, SubscriptionInterval::MONTH, '2026-03-10 10:00:00');

    $movements = $this->service->getMrrMovements(monthFilter($this->pid, '2026-06-21', 6));

    expect($movements)->toHaveCount(6)
        ->and(collect($movements)->sum('new'))->toBe(30.0)
        ->and(collect($movements)->sum('churn'))->toBe(30.0)
        ->and(collect($movements)->sum('reactivation'))->toBe(0.0)
        ->and(collect($movements)->firstWhere('new', 30.0)['starting_mrr'])->toBe(0.0)
        ->and(collect($movements)->firstWhere('new', 30.0)['ending_mrr'])->toBe(30.0);
});

it('classifies an unrenewed quarterly subscription as churn after three months', function (): void {
    insertStatsUser('u-1', $this->team->id, $this->pid);
    insertPayment('p-1', 'u-1', $this->team->id, $this->pid, 90, SubscriptionInterval::QUARTER, '2026-01-10 10:00:00');

    $movements = collect($this->service->getMrrMovements(monthFilter($this->pid, '2026-06-21', 6)));

    expect($movements->sum('new'))->toBe(30.0)
        ->and($movements->sum('churn'))->toBe(30.0)
        ->and($movements->where('ending_mrr', 30.0))->toHaveCount(3)
        ->and($movements->firstWhere('churn', 30.0)['starting_mrr'])->toBe(30.0)
        ->and($movements->firstWhere('churn', 30.0)['ending_mrr'])->toBe(0.0);
});

it('classifies plan changes as expansion and contraction', function (): void {
    insertStatsUser('u-1', $this->team->id, $this->pid);
    insertPayment('p-1', 'u-1', $this->team->id, $this->pid, 50, SubscriptionInterval::MONTH, '2026-03-05 10:00:00');
    insertPayment('p-2', 'u-1', $this->team->id, $this->pid, 80, SubscriptionInterval::MONTH, '2026-04-05 10:00:00');
    insertPayment('p-3', 'u-1', $this->team->id, $this->pid, 60, SubscriptionInterval::MONTH, '2026-05-05 10:00:00');

    $movements = $this->service->getMrrMovements(monthFilter($this->pid, '2026-06-21', 6));

    expect(collect($movements)->sum('new'))->toBe(50.0)
        ->and(collect($movements)->sum('expansion'))->toBe(30.0)
        ->and(collect($movements)->sum('contraction'))->toBe(20.0)
        ->and(collect($movements)->sum('churn'))->toBe(60.0)
        ->and(collect($movements)->sum('reactivation'))->toBe(0.0);
});

it('distinguishes reactivation from new when a user returns after churn', function (): void {
    insertStatsUser('u-1', $this->team->id, $this->pid);
    insertPayment('p-1', 'u-1', $this->team->id, $this->pid, 50, SubscriptionInterval::MONTH, '2026-02-05 10:00:00');
    insertPayment('p-2', 'u-1', $this->team->id, $this->pid, 50, SubscriptionInterval::MONTH, '2026-05-05 10:00:00');

    $movements = $this->service->getMrrMovements(monthFilter($this->pid, '2026-06-21', 6));

    expect(collect($movements)->sum('new'))->toBe(50.0)
        ->and(collect($movements)->sum('reactivation'))->toBe(50.0)
        ->and(collect($movements)->sum('churn'))->toBe(100.0)
        ->and(collect($movements)->sum('expansion'))->toBe(0.0);
});

it('keeps starting + movements = ending per bucket', function (): void {
    insertStatsUser('u-1', $this->team->id, $this->pid);
    insertStatsUser('u-2', $this->team->id, $this->pid);
    insertPayment('p-1', 'u-1', $this->team->id, $this->pid, 50, SubscriptionInterval::MONTH, '2026-03-05 10:00:00');
    insertPayment('p-2', 'u-1', $this->team->id, $this->pid, 80, SubscriptionInterval::MONTH, '2026-04-05 10:00:00');
    insertPayment('p-3', 'u-2', $this->team->id, $this->pid, 120, SubscriptionInterval::YEAR, '2026-04-20 10:00:00');

    $movements = $this->service->getMrrMovements(monthFilter($this->pid, '2026-06-21', 6));

    foreach ($movements as $m) {
        $expected = round($m['starting_mrr'] + $m['new'] + $m['reactivation'] + $m['expansion'] - $m['contraction'] - $m['churn'], 2);
        expect($m['ending_mrr'])->toBe($expected)
            ->and($m['net_change'])->toBe(round($m['ending_mrr'] - $m['starting_mrr'], 2));
    }
});

it('returns no movements when there are no recurring payments', function (): void {
    $movements = $this->service->getMrrMovements(monthFilter($this->pid, '2026-06-21', 6));

    expect($movements)->toHaveCount(6)
        ->and(collect($movements)->sum('new'))->toBe(0.0)
        ->and(collect($movements)->sum('ending_mrr'))->toBe(0.0);
});

it('derives nrr, grr and quick ratio from the movement totals', function (): void {
    insertStatsUser('u-stable', $this->team->id, $this->pid);
    insertStatsUser('u-expand', $this->team->id, $this->pid);
    insertStatsUser('u-churn', $this->team->id, $this->pid);

    // Active at range start (April leading bucket) and renewing across the range.
    insertPayment('s-1', 'u-stable', $this->team->id, $this->pid, 100, SubscriptionInterval::MONTH, '2026-04-15 10:00:00');
    insertPayment('s-2', 'u-stable', $this->team->id, $this->pid, 100, SubscriptionInterval::MONTH, '2026-05-15 10:00:00');
    insertPayment('s-3', 'u-stable', $this->team->id, $this->pid, 100, SubscriptionInterval::MONTH, '2026-06-15 10:00:00');

    insertPayment('e-1', 'u-expand', $this->team->id, $this->pid, 50, SubscriptionInterval::MONTH, '2026-04-15 10:00:00');
    insertPayment('e-2', 'u-expand', $this->team->id, $this->pid, 50, SubscriptionInterval::MONTH, '2026-05-15 10:00:00');
    insertPayment('e-3', 'u-expand', $this->team->id, $this->pid, 80, SubscriptionInterval::MONTH, '2026-06-15 10:00:00');

    // Only active at range start, lapses inside the range.
    insertPayment('c-1', 'u-churn', $this->team->id, $this->pid, 40, SubscriptionInterval::MONTH, '2026-04-15 10:00:00');

    $retention = $this->service->getMrrRetention(monthFilter($this->pid, '2026-06-21', 2));

    expect($retention['starting_mrr'])->toBe(190.0)
        ->and($retention['ending_mrr'])->toBe(180.0)
        ->and($retention['expansion'])->toBe(30.0)
        ->and($retention['churn'])->toBe(40.0)
        ->and($retention['contraction'])->toBe(0.0)
        ->and($retention['new'])->toBe(0.0)
        ->and($retention['grr'])->toBe(78.9)
        ->and($retention['nrr'])->toBe(94.7)
        ->and($retention['quick_ratio'])->toBe(0.75);
});

it('returns null retention ratios when there is no starting mrr', function (): void {
    insertStatsUser('u-1', $this->team->id, $this->pid);
    insertPayment('p-1', 'u-1', $this->team->id, $this->pid, 50, SubscriptionInterval::MONTH, '2026-05-20 10:00:00');

    $retention = $this->service->getMrrRetention(monthFilter($this->pid, '2026-06-21', 2));

    expect($retention['starting_mrr'])->toBe(0.0)
        ->and($retention['nrr'])->toBeNull()
        ->and($retention['grr'])->toBeNull();
});

it('treats FX conversion jitter between renewals as unchanged instead of expansion or contraction', function (): void {
    insertStatsUser('u-1', $this->team->id, $this->pid);
    // Same 20 USD subscription converting to a different EUR amount each renewal
    // (2000 -> 2015, daily exchange rates), then a real upgrade to 21.50 USD.
    insertPayment('p-1', 'u-1', $this->team->id, $this->pid, 2000, SubscriptionInterval::MONTH, '2026-03-05 10:00:00', origNet: 2000, origCurrency: 'USD');
    insertPayment('p-2', 'u-1', $this->team->id, $this->pid, 2015, SubscriptionInterval::MONTH, '2026-04-05 10:00:00', origNet: 2000, origCurrency: 'USD');
    insertPayment('p-3', 'u-1', $this->team->id, $this->pid, 2150, SubscriptionInterval::MONTH, '2026-05-05 10:00:00', origNet: 2150, origCurrency: 'USD');

    $movements = $this->service->getMrrMovements(monthFilter($this->pid, '2026-06-21', 6));

    // the jitter renewal is no movement; the real upgrade diffs against the
    // smoothed 2000, not the jittered 2015
    expect(collect($movements)->sum('new'))->toBe(2000.0)
        ->and(collect($movements)->sum('expansion'))->toBe(150.0)
        ->and(collect($movements)->sum('contraction'))->toBe(0.0);

    // the smoothed value keeps the waterfall exact in every bucket
    foreach ($movements as $m) {
        $expected = round($m['starting_mrr'] + $m['new'] + $m['reactivation'] + $m['expansion'] - $m['contraction'] - $m['churn'], 2);
        expect($m['ending_mrr'])->toBe($expected);
    }
});
