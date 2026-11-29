<?php

use App\Enums\SubscriptionInterval;
use App\Services\StatsService;

test('every subscription interval has a length in months', function (): void {
    $months = collect(SubscriptionInterval::cases())
        ->mapWithKeys(fn (SubscriptionInterval $interval): array => [$interval->value => $interval->months()])
        ->all();

    expect($months)->toBe(['month' => 1, 'quarter' => 3, 'year' => 12]);
});

test('the snapshot conditions hold a window start for every subscription interval', function (): void {
    $conditions = StatsService::mrrSnapshotWindowConditions([], '2026-06-21 12:00:00');

    // One interval plus 3 grace days before the as-of date.
    expect($conditions)->toBe([
        'asOfDate' => '2026-06-21 12:00:00',
        'monthWindowStart' => '2026-05-18 12:00:00',
        'quarterWindowStart' => '2026-03-18 12:00:00',
        'yearWindowStart' => '2025-06-18 12:00:00',
    ]);
});
