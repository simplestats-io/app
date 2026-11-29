<?php

namespace App\Builder;

use App\Enums\SubscriptionInterval;
use App\Enums\TrackablePerson;
use App\Services\StatsService;

abstract class BaseSqlBuilder
{
    protected string $sql = '';

    abstract public function build(): string;

    /**
     * The single definition of "active MRR" shared by every MRR builder so the rule
     * cannot drift between them. Callers prepend their own projection and reference the
     * inner subquery via the `lr` alias.
     *
     * @param  string  $cutoff  time comparison including its operator, e.g. "<= ':asOfDate'" or "< $bucketEnd"
     * @param  array<string, string>  $windowStarts  SQL for the start of the active window per interval value,
     *                                               from snapshotWindowStarts() or bucketWindowStarts()
     */
    protected function activeSubscriptionsFrom(string $cutoff, array $windowStarts, array $extraColumns = []): string
    {
        $activeWindows = collect(SubscriptionInterval::cases())
            ->map(fn (SubscriptionInterval $interval): string => "(lr.subscription_interval = '$interval->value' AND lr.time > {$windowStarts[$interval->value]})")
            ->implode("\n                OR ");

        $columns = implode(', ', [
            'stats.stats_user_id',
            'stats.net',
            'stats.subscription_interval',
            ...$extraColumns,
            'stats.time',
        ]);

        return "
            FROM (
                SELECT DISTINCT ON (stats.stats_user_id) $columns
                FROM stats_payments stats
                :trackingUserJoinConditions
                WHERE :projectCondition
                    AND stats.subscription_interval IS NOT NULL
                    AND stats.stats_user_id IS NOT NULL
                    AND stats.time $cutoff
                ORDER BY stats.stats_user_id, stats.time DESC
            ) lr
            WHERE $activeWindows";
    }

    /**
     * Window starts for an as-of snapshot: the placeholders that
     * StatsService::mrrSnapshotWindowConditions() fills.
     *
     * @return array<string, string>
     */
    protected function snapshotWindowStarts(): array
    {
        return collect(SubscriptionInterval::cases())
            ->mapWithKeys(fn (SubscriptionInterval $interval): array => [
                $interval->value => "':".StatsService::mrrWindowStartKey($interval)."'",
            ])
            ->all();
    }

    /**
     * Window starts relative to a bucket end, one interval plus grace before it. They
     * differ per bucket, so they are computed in SQL.
     *
     * @return array<string, string>
     */
    protected function bucketWindowStarts(string $bucketEnd): array
    {
        $grace = StatsService::MRR_ACTIVE_GRACE_DAYS;

        return collect(SubscriptionInterval::cases())
            ->mapWithKeys(fn (SubscriptionInterval $interval): array => [
                $interval->value => "($bucketEnd - INTERVAL '{$interval->months()} months' - INTERVAL '$grace days')",
            ])
            ->all();
    }

    protected function mrrMonthlyAmount(string $alias = 'lr'): string
    {
        $longerIntervals = collect(SubscriptionInterval::cases())
            ->reject(fn (SubscriptionInterval $interval): bool => $interval->months() === 1)
            ->map(fn (SubscriptionInterval $interval): string => "WHEN $alias.subscription_interval = '$interval->value' THEN $alias.net / {$interval->months()}.0")
            ->implode(' ');

        return "CASE $longerIntervals ELSE $alias.net END";
    }

    protected function medianDaysBetween(string $start, string $end): string
    {
        return "PERCENTILE_CONT(0.5) WITHIN GROUP (ORDER BY EXTRACT(EPOCH FROM ($end - $start)) / 86400.0)";
    }

    protected function applySql(string $sql, bool $addComma = true): void
    {
        $this->sql .= $sql;

        if ($addComma) {
            $this->sql .= ',';
        }

        // break
        $this->sql .= '
        ';
    }

    protected function getDateSelect(): string
    {
        return "':startDateStart'::timestamp";
    }

    protected function getDateInterval(string $calc, string $date, int $amount, string $interval): string
    {
        $func = ($calc === 'add') ? '+' : '-';

        return "$date $func INTERVAL '$amount $interval'";
    }

    protected function getDistinctFields(array $fields): string
    {
        return '('.implode(', ', $fields).')';
    }

    protected function getDateFormat(string $date, string $format): string
    {
        return "TO_CHAR($date, '$format')";
    }

    protected function getGroupedOrderBy(string $sort, TrackablePerson $trackablePerson): string
    {
        $oder = "ORDER BY $sort DESC NULLS LAST, net DESC NULLS LAST";

        if ($trackablePerson === TrackablePerson::USER) {
            $oder .= ', reg DESC NULLS LAST';
        }

        $oder .= ', visitors DESC';

        return $oder;
    }

    protected function getEventsGroupedOrderBy(string $sort): string
    {
        return "ORDER BY {$sort} DESC NULLS LAST, triggered DESC NULLS LAST, visitors DESC";
    }
}
