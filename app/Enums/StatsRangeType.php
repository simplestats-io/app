<?php

namespace App\Enums;

use Carbon\CarbonInterface;
use Exception;
use LaracraftTech\LaravelUsefulAdditions\Traits\UsefulEnums;

enum StatsRangeType: string
{
    use UsefulEnums;

    const DATE_FORMAT = 'Y-m-d H:i:s';

    case HOUR = 'hours';
    case DAY = 'days';
    case WEEK = 'weeks';
    case MONTH = 'months';
    case YEAR = 'years';

    public static function conditions(CarbonInterface $rangeStart, int $rangeAmount): array
    {
        $rangeAmount -= 1;

        return [
            self::HOUR->value => [
                'startDateStart' => $rangeStart->startOfHour()->subHours($rangeAmount)->format(self::DATE_FORMAT),
                'endDateStart' => $rangeStart->startOfHour()->format(self::DATE_FORMAT),
                'endDateEnd' => $rangeStart->endOfHour()->format(self::DATE_FORMAT),
                'intervalType' => str(self::HOUR->value)->singular(),
                'dateFormat' => self::HOUR->dateFormat()['db'],
                'dateFormatClear' => self::HOUR->dateFormatClear()['db'],
            ],
            self::DAY->value => [
                'startDateStart' => $rangeStart->startOfDay()->subDays($rangeAmount)->format(self::DATE_FORMAT),
                'endDateStart' => $rangeStart->startOfDay()->format(self::DATE_FORMAT),
                'endDateEnd' => $rangeStart->endOfDay()->format(self::DATE_FORMAT),
                'intervalType' => str(self::DAY->value)->singular(),
                'dateFormat' => self::DAY->dateFormat()['db'],
                'dateFormatClear' => self::DAY->dateFormatClear()['db'],
            ],
            self::WEEK->value => [
                'startDateStart' => $rangeStart->startOfWeek()->subWeeks($rangeAmount)->format(self::DATE_FORMAT),
                'endDateStart' => $rangeStart->startOfWeek()->format(self::DATE_FORMAT),
                'endDateEnd' => $rangeStart->endOfWeek()->format(self::DATE_FORMAT),
                'intervalType' => str(self::WEEK->value)->singular(),
                'dateFormat' => self::WEEK->dateFormat()['db'],
                'dateFormatClear' => self::WEEK->dateFormatClear()['db'],
            ],
            self::MONTH->value => [
                'startDateStart' => $rangeStart->startOfMonth()->subMonths($rangeAmount)->format(self::DATE_FORMAT),
                'endDateStart' => $rangeStart->startOfMonth()->format(self::DATE_FORMAT),
                'endDateEnd' => $rangeStart->endOfMonth()->format(self::DATE_FORMAT),
                'intervalType' => str(self::MONTH->value)->singular(),
                'dateFormat' => self::MONTH->dateFormat()['db'],
                'dateFormatClear' => self::MONTH->dateFormatClear()['db'],
            ],
            self::YEAR->value => [
                'startDateStart' => $rangeStart->startOfYear()->subYear($rangeAmount)->format(self::DATE_FORMAT),
                'endDateStart' => $rangeStart->startOfYear()->format(self::DATE_FORMAT),
                'endDateEnd' => $rangeStart->endOfYear()->format(self::DATE_FORMAT),
                'intervalType' => str(self::YEAR->value)->singular(),
                'dateFormat' => self::YEAR->dateFormat()['db'],
                'dateFormatClear' => self::YEAR->dateFormatClear()['db'],
            ],
        ];
    }

    public function dateFormat(): array
    {
        return match ($this) {
            self::HOUR => ['db' => 'HH24:00', 'php' => 'Y-m-d H:00'],
            self::DAY => ['db' => 'YYYY-MM-DD', 'php' => 'Y-m-d'],
            self::WEEK => ['db' => 'IYYY-IW', 'php' => 'o-W'],
            self::MONTH => ['db' => 'YYYY-MM', 'php' => 'Y-m'],
            self::YEAR => ['db' => 'YYYY', 'php' => 'Y'],
            default => throw new Exception('Unexpected match value'),
        };
    }

    public function dateFormatClear(): array
    {
        return match ($this) {
            self::HOUR => ['db' => 'YYYY-MM-DD HH24:00', 'php' => 'Y-m-d H:00'],
            self::DAY => ['db' => 'YYYY-MM-DD', 'php' => 'Y-m-d'],
            self::WEEK => ['db' => 'YYYY-MM-DD', 'php' => 'Y-m-d '],
            self::MONTH => ['db' => 'YYYY-MM-DD', 'php' => 'Y-m-d '],
            self::YEAR => ['db' => 'YYYY-MM-DD', 'php' => 'Y-m-d '],
            default => throw new Exception('Unexpected match value'),
        };
    }

    public function rangeStart(CarbonInterface $date): CarbonInterface
    {
        return match ($this) {
            self::HOUR => $date->startOfHour(),
            self::DAY => $date->startOfDay(),
            self::WEEK => $date->startOfWeek(),
            self::MONTH => $date->startOfMonth(),
            self::YEAR => $date->startOfYear(),
            default => throw new Exception('Unexpected match value'),
        };
    }

    public function toSortWeight(int $amount): int
    {
        return match ($this) {
            self::HOUR => max(100, (int) ceil($amount / 24) * 100),
            self::DAY => $amount * 100,
            self::WEEK => $amount * 800,
            self::MONTH => $amount * 3100,
            self::YEAR => $amount * 36500,
        };
    }

    public function defaultRangeAmount(): int
    {
        return match ($this) {
            self::HOUR => 24,
            self::DAY => 7,
            self::WEEK => 4,
            self::MONTH => 6,
            self::YEAR => 3,
            default => throw new Exception('Unexpected match value'),
        };
    }

    public function getPrevStartForPeriod(CarbonInterface $rangeStart, int $rangeAmount): CarbonInterface
    {
        return match ($this) {
            // Whole days, so a partial "Today" is compared with the same hours of
            // yesterday instead of yesterday's afternoon and evening.
            self::HOUR => $rangeStart->copy()->subDays((int) ceil($rangeAmount / 24)),
            self::DAY => $rangeStart->copy()->subDays($rangeAmount),
            self::WEEK => $rangeStart->copy()->subWeeks($rangeAmount),
            self::MONTH => $rangeStart->copy()->subMonthsNoOverflow($rangeAmount),
            self::YEAR => $rangeStart->copy()->subYearsNoOverflow($rangeAmount),
            default => throw new Exception('Unexpected match value'),
        };
    }

    /**
     * Day offsets for the retention breakdown checkpoints: 1 range unit, ~1/4 and
     * ~1/2 of the range. The largest checkpoint must stay well below the range
     * length, since the cohort only contains users registered inside the range,
     * a checkpoint at the full range length has an always-empty censored
     * denominator (structurally blank column). HOUR falls back to a day ladder:
     * sub-day retention is meaningless and the cells are censored anyway.
     * Mirrored in retentionCheckpointLabels() (StringHelpers.js).
     *
     * @return array{int, int, int}
     */
    public function retentionCheckpointDays(int $rangeAmount): array
    {
        if ($this === self::HOUR) {
            return [1, 7, 30];
        }

        $unitDays = match ($this) {
            self::DAY => 1,
            self::WEEK => 7,
            self::MONTH => 30,
            self::YEAR => 365,
        };

        $second = max(2, intdiv($rangeAmount, 4));
        $third = max($second + 1, intdiv($rangeAmount, 2));

        return [$unitDays, $second * $unitDays, $third * $unitDays];
    }

    public function getDAUDates(CarbonInterface $endDateStart): array
    {
        return match ($this) {
            self::HOUR => $endDateStart->greaterThanOrEqualTo(now()->startOfHour()) ? [
                'start' => now()->subHour()->startOfHour()->format(self::DATE_FORMAT),
                'end' => now()->subHour()->endOfHour()->format(self::DATE_FORMAT),
            ] : [],
            self::DAY => $endDateStart->greaterThanOrEqualTo(today()) ? [
                'start' => now()->subDay()->startOfDay()->format(self::DATE_FORMAT),
                'end' => now()->subDay()->endOfDay()->format(self::DATE_FORMAT),
            ] : [],
            self::WEEK => $endDateStart->greaterThanOrEqualTo(now()->startOfWeek()) ? [
                'start' => now()->subWeek()->startOfWeek()->format(self::DATE_FORMAT),
                'end' => now()->subWeek()->endOfWeek()->format(self::DATE_FORMAT),
            ] : [],
            self::MONTH => $endDateStart->greaterThanOrEqualTo(now()->startOfMonth()) ? [
                'start' => now()->subMonth()->startOfMonth()->format(self::DATE_FORMAT),
                'end' => now()->subMonth()->endOfMonth()->format(self::DATE_FORMAT),
            ] : [],
            self::YEAR => $endDateStart->greaterThanOrEqualTo(now()->startOfYear()) ? [
                'start' => now()->subYear()->startOfYear()->format(self::DATE_FORMAT),
                'end' => now()->subYear()->endOfYear()->format(self::DATE_FORMAT),
            ] : [],
        };
    }
}
