<?php

use App\DTOs\StatsFilterDto;
use App\Enums\ComparisonType;
use App\Enums\StatsRangeType;
use App\Services\StatsService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

function makeFilter(StatsRangeType $type, int $amount, string $start, ComparisonType $comparison): StatsFilterDto
{
    return new StatsFilterDto(
        projectId: 1,
        rangeAmount: $amount,
        rangeType: $type,
        rangeStart: CarbonImmutable::parse($start),
        comparison: $comparison->value,
    );
}

function prevStart(StatsRangeType $type, int $amount, string $start, ComparisonType $comparison): string
{
    $filter = makeFilter($type, $amount, $start, $comparison);
    $prev = StatsService::createPrevFiltersForComparison($filter);

    return $prev->rangeStart->format('Y-m-d');
}

function prevRange(StatsRangeType $type, int $amount, string $start, ComparisonType $comparison): array
{
    $filter = makeFilter($type, $amount, $start, $comparison);
    $prev = StatsService::createPrevFiltersForComparison($filter);
    $conditions = StatsRangeType::conditions($prev->rangeStart, $prev->rangeAmount)[$prev->rangeType->value];

    return [
        'start' => substr($conditions['startDateStart'], 0, 10),
        'end' => substr($conditions['endDateEnd'], 0, 10),
    ];
}

// ===== "Last 6 months" with rangeStart Apr 20, 2026 =====
// Current covers Nov 2025 - Apr 2026

it('MONTH/6 PERIOD shifts prev start by 6 months', function (): void {
    expect(prevStart(StatsRangeType::MONTH, 6, '2026-04-20', ComparisonType::PERIOD))
        ->toBe('2025-10-20');
});

it('MONTH/6 PERIOD covers the preceding 6 months (May - Oct 2025)', function (): void {
    expect(prevRange(StatsRangeType::MONTH, 6, '2026-04-20', ComparisonType::PERIOD))
        ->toBe(['start' => '2025-05-01', 'end' => '2025-10-31']);
});

it('MONTH/6 YEAR covers Nov 2024 - Apr 2025', function (): void {
    expect(prevRange(StatsRangeType::MONTH, 6, '2026-04-20', ComparisonType::YEAR))
        ->toBe(['start' => '2024-11-01', 'end' => '2025-04-30']);
});

it('MONTH/1 YEAR stays in February when the range ends on a leap day', function (): void {
    expect(prevRange(StatsRangeType::MONTH, 1, '2028-02-29', ComparisonType::YEAR))
        ->toBe(['start' => '2027-02-01', 'end' => '2027-02-28']);
});

// ===== "Last 7 days" (default) =====

it('DAY/7 PERIOD covers the preceding 7 days', function (): void {
    expect(prevRange(StatsRangeType::DAY, 7, '2026-04-20', ComparisonType::PERIOD))
        ->toBe(['start' => '2026-04-07', 'end' => '2026-04-13']);
});

// ===== "Last 14 days" =====

it('DAY/14 PERIOD covers the preceding 14 days (no overlap)', function (): void {
    expect(prevRange(StatsRangeType::DAY, 14, '2026-04-20', ComparisonType::PERIOD))
        ->toBe(['start' => '2026-03-24', 'end' => '2026-04-06']);
});

// ===== "Last 4 weeks" =====

it('WEEK/4 PERIOD shifts 4 weeks back', function (): void {
    expect(prevStart(StatsRangeType::WEEK, 4, '2026-04-20', ComparisonType::PERIOD))
        ->toBe('2026-03-23');
});

// ===== Hours =====

it('HOUR PERIOD compares with the same hours of the preceding days', function (int $amount, string $start, string $end): void {
    $filter = makeFilter(StatsRangeType::HOUR, $amount, '2026-04-20 10:30', ComparisonType::PERIOD);

    $prev = StatsService::createPrevFiltersForComparison($filter);

    expect(StatsRangeType::conditions($prev->rangeStart, $prev->rangeAmount)[StatsRangeType::HOUR->value])
        ->toMatchArray(['startDateStart' => $start, 'endDateEnd' => $end]);
})->with([
    'today until 10:30' => [11, '2026-04-19 00:00:00', '2026-04-19 10:59:59'],
    'full day' => [24, '2026-04-18 11:00:00', '2026-04-19 10:59:59'],
    'more than a day' => [25, '2026-04-17 10:00:00', '2026-04-18 10:59:59'],
]);

// ===== NO comparison returns filters unchanged =====

it('NO comparison keeps rangeStart', function (): void {
    expect(prevStart(StatsRangeType::DAY, 7, '2026-04-20', ComparisonType::NO))
        ->toBe('2026-04-20');
});

// ===== Report use case: single-period shifts =====

it('report MONTH/1 PERIOD shifts exactly one month back', function (): void {
    expect(prevStart(StatsRangeType::MONTH, 1, '2026-03-31', ComparisonType::PERIOD))
        ->toBe('2026-02-28');
});

it('report WEEK/1 PERIOD shifts exactly one week back', function (): void {
    expect(prevStart(StatsRangeType::WEEK, 1, '2026-04-19', ComparisonType::PERIOD))
        ->toBe('2026-04-12');
});

it('report DAY/1 PERIOD shifts exactly one day back', function (): void {
    expect(prevStart(StatsRangeType::DAY, 1, '2026-04-19', ComparisonType::PERIOD))
        ->toBe('2026-04-18');
});
