<?php

namespace App\Builder;

use App\Enums\TrackablePerson;
use App\Services\StatsService;

/**
 * Buckets are grouped by DATE_TRUNC (a timestamp) and only formatted in the final
 * select: grouping by the TO_CHAR text made Postgres sort every row by a collated
 * string, which dominated the runtime on large teams.
 */
class StatsAggregationsSqlBuilder extends BaseSqlBuilder
{
    /**
     * Every condition that narrows the visitors. The filtered query applies all of them, and
     * the caller may only pick the unfiltered path while each one is empty.
     */
    public const array VISITOR_FILTERS = ['trackingCondition', 'eventConditionVisitor', 'propertyConditionVisitor', 'cohortConditionVisitor'];

    protected int $nauLoginCounter;

    protected int $daapuWindowDays;

    /**
     * @param  bool  $seedLtBaseline  When true, the lifetime (lt_*) values are a constant 0 instead of a
     *                                scan of the whole history before the range start. The caller then seeds
     *                                the baseline from the cached predecessor bucket (lazy carry-forward).
     * @param  bool  $visitorsFiltered  Whether any filter narrows the visitors. Without one the visitors are
     *                                  counted from the (team, project, time) index alone and the views come
     *                                  straight from stats_visitor_views, which carries the same scope columns.
     */
    public function __construct(
        protected TrackablePerson $trackablePerson,
        protected bool $seedLtBaseline = false,
        protected bool $visitorsFiltered = true,
    ) {
        $this->nauLoginCounter = StatsService::NAU_LOGIN_COUNTER;
        $this->daapuWindowDays = StatsService::DAAPU_WINDOW_DAYS;
    }

    public function build(): string
    {
        $this->applySql($this->getCTE());

        if ($this->trackablePerson === TrackablePerson::USER) {
            $this->applySql($this->getPD_REG());
            $this->applySql($this->getPD_NAU());
            $this->applySql($this->getPD_NAPU());
            $this->applySql($this->getPD_DAU());
            $this->applySql($this->getPD_DAPU());
            $this->applySql($this->getPD_DAAPU());
        }

        $this->applySql($this->getPD_VISITORS());

        if (! $this->visitorsFiltered) {
            $this->applySql($this->getPD_VIEWS());
        }

        $this->applySql($this->getPD_REVENUE());
        $this->applySql($this->getLT(), false);

        $this->applySql($this->getSELECT(), false);
        $this->applySql($this->getFROM(), false);
        $this->applySql($this->getORDER(), false);

        return $this->sql;
    }

    protected function getCTE(): string
    {
        return 'WITH RECURSIVE date_sequence AS (
            SELECT '.$this->getDateSelect().' AS date_seq
            UNION ALL
            SELECT '.$this->getDateInterval('add', 'date_seq', 1, ':intervalType')."
            FROM date_sequence
            WHERE date_seq < ':endDateStart'
        )";
    }

    protected function getBucket(string $date): string
    {
        return "DATE_TRUNC(':intervalType', $date)";
    }

    /**
     * number of registrations
     */
    protected function getPD_REG(): string
    {
        return 'pd_reg_cte AS (
            SELECT '.$this->getBucket('stats.time')." AS bucket, COUNT(*) AS count
            FROM stats_users stats
            WHERE :projectCondition AND stats.time >= ':startDateStart' AND stats.time <= ':endDateEnd' :trackingCondition :eventConditionUser :propertyConditionUser :cohortConditionUser
            GROUP BY bucket
        )";
    }

    /**
     * nau: Number of unique accounts who returned on this day (=2nd login) after the registration (=1st login).
     * The total actives (pd_tau) are the same count.
     */
    protected function getPD_NAU(): string
    {
        return 'pd_nau_cte AS (
            SELECT '.$this->getBucket('stats.time')." AS bucket, COUNT(*) AS count
            FROM stats_logins stats
            :trackingUserJoinConditions
            WHERE :projectCondition AND stats.time >= ':startDateStart' AND stats.time <= ':endDateEnd' AND stats.counter = $this->nauLoginCounter
            GROUP BY bucket
        )";
    }

    /**
     * napu: Number of unique accounts who did their first payment on this day.
     * The paying users (pd_pu) are the same count.
     */
    protected function getPD_NAPU(): string
    {
        return 'pd_napu_cte AS (
            SELECT '.$this->getBucket('stats.time')." AS bucket, COUNT(*) AS count
            FROM stats_payments stats
            :trackingUserJoinConditions
            WHERE :projectCondition AND stats.time >= ':startDateStart' AND stats.time <= ':endDateEnd' AND stats.counter = 1
            GROUP BY bucket
        )";
    }

    /**
     * dau: Number of unique accounts who logged in or registered on this day. Uses
     * counter >= 1 (any login, including the registration login) to match the
     * standard DAU definition used by Amplitude/Mixpanel/GA4 and the dapu/daapu
     * siblings below; only nau (the "first return" event) keeps counter = 2.
     */
    protected function getPD_DAU(): string
    {
        return $this->getDistinctAccounts('pd_dau_cte', 'AND stats.counter >= 1');
    }

    /**
     * dapu: Number of unique accounts who logged in or registered on this day and did at least one payment over lifetime (including today)
     */
    protected function getPD_DAPU(): string
    {
        return $this->getDistinctAccounts('pd_dapu_cte', 'AND EXISTS (
                    SELECT 1
                    FROM stats_payments sp
                    WHERE stats.stats_user_id = sp.stats_user_id
                        AND stats.project_id = sp.project_id
                )');
    }

    /**
     * daapu: Number of unique accounts who logged in or registered on this day and did at least one payment in the last 20 days (including today)
     */
    protected function getPD_DAAPU(): string
    {
        return $this->getDistinctAccounts('pd_daapu_cte', 'AND EXISTS (
                    SELECT 1
                    FROM stats_payments sp
                    WHERE stats.stats_user_id = sp.stats_user_id
                        AND stats.project_id = sp.project_id
                        AND sp.time >= '.$this->getDateInterval('sub', 'stats.time', $this->daapuWindowDays, 'day').'
                        AND sp.time <= stats.time
                )');
    }

    /**
     * Deduplicates in a subquery instead of COUNT(DISTINCT (user, project)): the aggregate
     * form always sorts its input by a record of a collated string, the subquery can hash.
     */
    protected function getDistinctAccounts(string $cteName, string $condition): string
    {
        return $cteName.' AS (
            SELECT bucket, COUNT(*) AS count
            FROM (
                SELECT DISTINCT '.$this->getBucket('stats.time')." AS bucket, stats.stats_user_id, stats.project_id
                FROM stats_logins stats
                :trackingUserJoinConditions
                WHERE :projectCondition AND stats.time >= ':startDateStart' AND stats.time <= ':endDateEnd' $condition
            ) accounts
            GROUP BY bucket
        )";
    }

    protected function getPD_VISITORS(): string
    {
        if (! $this->visitorsFiltered) {
            $bucket = $this->getBucket('ds.date_seq');

            // One index-only range count per bucket: no per-row DATE_TRUNC and no hash
            // aggregate over millions of rows, which the planner would not parallelize.
            return "pd_visitors_cte AS (
                SELECT $bucket AS bucket, visitors.count
                FROM date_sequence ds
                CROSS JOIN LATERAL (
                    SELECT COUNT(*) AS count
                    FROM stats_visitors stats
                    WHERE :projectCondition AND stats.time >= $bucket AND stats.time < ".$this->getDateInterval('add', $bucket, 1, ':intervalType')."
                        AND stats.time >= ':startDateStart' AND stats.time <= ':endDateEnd'
                ) visitors
            )";
        }

        return 'pd_visitors_cte AS (
            SELECT '.$this->getBucket('stats.time').' AS bucket, COUNT(*) AS count,
                COALESCE(SUM(vv.views), 0) AS views,
                COUNT(vv.views) AS viewers,
                COUNT(*) FILTER (WHERE vv.views = 1) AS bounces
            FROM stats_visitors stats
            '.self::viewsJoin()."
            WHERE :projectCondition AND stats.time >= ':startDateStart' AND stats.time <= ':endDateEnd' ".$this->getVisitorFilters().'
            GROUP BY bucket
        )';
    }

    protected function getVisitorFilters(): string
    {
        return collect(self::VISITOR_FILTERS)->map(fn (string $key): string => ":$key")->implode(' ');
    }

    /**
     * Only for unfiltered visitors: stats_visitor_views copies team, project and time of
     * its visitor, so it yields the same buckets without touching stats_visitors.
     */
    protected function getPD_VIEWS(): string
    {
        return 'pd_views_cte AS (
            SELECT '.$this->getBucket('vv.time')." AS bucket,
                COALESCE(SUM(vv.views), 0) AS views,
                COUNT(vv.views) AS viewers,
                COUNT(*) FILTER (WHERE vv.views = 1) AS bounces
            FROM stats_visitor_views vv
            WHERE :viewsProjectCondition AND vv.time >= ':startDateStart' AND vv.time <= ':endDateEnd'
            GROUP BY bucket
        )";
    }

    /**
     * The join is 1:1 per visitor, so COUNT(*) stays the visitor count and every filter on
     * the stats alias narrows the views too.
     */
    public static function viewsJoin(): string
    {
        return "LEFT JOIN stats_visitor_views vv ON vv.stats_visitor_id = stats.id
                AND :viewsProjectCondition AND vv.time >= ':startDateStart' AND vv.time <= ':endDateEnd'";
    }

    /**
     * Revenue is attributed through the user and through the visitor (guest checkout).
     */
    protected function getPD_REVENUE(): string
    {
        $bucket = $this->getBucket('stats.time');

        return "pd_revenue_cte AS (
            SELECT bucket, SUM(gross) AS gross, SUM(net) AS net
            FROM (
                SELECT $bucket AS bucket, SUM(stats.gross) AS gross, SUM(stats.net) AS net
                FROM stats_payments stats
                :trackingUserJoinConditions
                WHERE :projectCondition AND stats.time >= ':startDateStart' AND stats.time <= ':endDateEnd'
                GROUP BY bucket
                UNION ALL
                SELECT $bucket AS bucket, SUM(stats.gross) AS gross, SUM(stats.net) AS net
                FROM stats_payments stats
                :trackingVisitorJoinConditions
                WHERE :projectCondition AND stats.time >= ':startDateStart' AND stats.time <= ':endDateEnd'
                GROUP BY bucket
            ) AS combined_results
            GROUP BY bucket
        )";
    }

    /**
     * Lifetime totals before the range start, as a single row: the baseline every
     * bucket starts from before the per-bucket values are rolled forward in PHP.
     */
    protected function getLT(): string
    {
        $columns = [];

        if ($this->trackablePerson === TrackablePerson::USER) {
            $columns['reg'] = "(
                    SELECT COUNT(*)
                    FROM stats_users stats
                    WHERE :projectCondition AND stats.time < ':startDateStart' :trackingCondition :eventConditionUser :propertyConditionUser :cohortConditionUser
                )";

            $columns['tau'] = "(
                    SELECT COUNT(*)
                    FROM stats_logins stats
                    :trackingUserJoinConditions
                    WHERE :projectCondition AND stats.time < ':startDateStart' AND stats.counter = $this->nauLoginCounter
                )";

            $columns['pu'] = "(
                    SELECT COUNT(*)
                    FROM stats_payments stats
                    :trackingUserJoinConditions
                    WHERE :projectCondition AND stats.time < ':startDateStart' AND stats.counter = 1
                )";
        }

        $columns['visitor'] = "(
                    SELECT COUNT(*)
                    FROM stats_visitors stats
                    WHERE :projectCondition AND stats.time < ':startDateStart' ".$this->getVisitorFilters().'
                )';

        $columns['net'] = "COALESCE((
                    SELECT SUM(stats.net)
                    FROM stats_payments stats
                    :trackingUserJoinConditions
                    WHERE :projectCondition AND stats.time < ':startDateStart'
                ), 0) + COALESCE((
                    SELECT SUM(stats.net)
                    FROM stats_payments stats
                    :trackingVisitorJoinConditions
                    WHERE :projectCondition AND stats.time < ':startDateStart'
                ), 0)";

        $select = collect($columns)
            ->map(fn (string $sql, string $name): string => ($this->seedLtBaseline ? '0' : $sql)." AS $name")
            ->implode(",\n                ");

        return "lt_cte AS (
            SELECT
                $select
        )";
    }

    protected function getSELECT(): string
    {
        $sql = 'SELECT
            '.$this->getDateFormat('ds.date_seq', ':dateFormat').' AS date,
            '.$this->getDateFormat('ds.date_seq', ':dateFormatClear').' AS date_clear,';

        if ($this->trackablePerson === TrackablePerson::USER) {
            $sql .= '
                COALESCE(pd_reg_cte.count, 0) AS pd_reg,
                COALESCE(pd_nau_cte.count, 0) AS pd_tau,
                COALESCE(pd_napu_cte.count, 0) AS pd_pu,
                COALESCE(pd_nau_cte.count, 0) AS pd_nau,
                COALESCE(pd_napu_cte.count, 0) AS pd_napu,
                COALESCE(pd_dau_cte.count, 0) AS pd_dau,
                COALESCE(pd_dapu_cte.count, 0) AS pd_dapu,
                COALESCE(pd_daapu_cte.count, 0) AS pd_daapu,
                lt_cte.reg AS lt_reg,
                lt_cte.pu AS lt_pu,
                lt_cte.tau AS lt_tau,';
        }

        $views = $this->visitorsFiltered ? 'pd_visitors_cte' : 'pd_views_cte';

        $sql .= "
            COALESCE(pd_visitors_cte.count, 0) AS pd_visitor,
            COALESCE($views.views, 0) AS pd_view,
            COALESCE($views.viewers, 0) AS pd_viewer,
            COALESCE($views.bounces, 0) AS pd_bounce,
            COALESCE(pd_revenue_cte.gross, 0) AS pd_gross,
            COALESCE(pd_revenue_cte.net, 0) AS pd_net,
            lt_cte.visitor AS lt_visitor,
            lt_cte.net AS lt_net";

        return $sql;
    }

    protected function getFROM(): string
    {
        $ctes = ['pd_visitors_cte', 'pd_revenue_cte'];

        if (! $this->visitorsFiltered) {
            $ctes[] = 'pd_views_cte';
        }

        if ($this->trackablePerson === TrackablePerson::USER) {
            $ctes = ['pd_reg_cte', 'pd_nau_cte', 'pd_napu_cte', 'pd_dau_cte', 'pd_dapu_cte', 'pd_daapu_cte', ...$ctes];
        }

        $bucket = $this->getBucket('ds.date_seq');

        $joins = collect($ctes)
            ->map(fn (string $cte): string => "LEFT JOIN $cte ON $cte.bucket = $bucket")
            ->implode("\n            ");

        return "FROM
            date_sequence ds
            CROSS JOIN lt_cte
            $joins";
    }

    protected function getORDER(): string
    {
        return 'ORDER BY date_clear DESC;';
    }
}
