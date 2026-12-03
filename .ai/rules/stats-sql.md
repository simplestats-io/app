---
paths:
  - 'app/Builder/**'
  - 'app/Services/Stats*.php'
  - 'app/Models/Stats*.php'
  - 'database/migrations/*stats*'
  - 'app/Console/Commands/*PageView*.php'
  - 'app/Jobs/ResolvePendingStatsViews.php'
---

# Stats Queries and Page Views

## Stats Queries on Large Teams

Measured on a team with 1.7 million visitors per year (2026-12). Keep these properties when touching the stats SQL builders:

- **Group by `DATE_TRUNC`, format last.** The period query (`StatsAggregationsSqlBuilder`) buckets by `DATE_TRUNC(':intervalType', time)` and calls `TO_CHAR` only in the final select. Grouping or joining on the formatted text makes Postgres sort every row by a collated string (the old query spent most of its time there), and for hours it merged the same hour of different days.
- **Count distinct accounts in a subquery** (`SELECT DISTINCT ...`, then `COUNT(*)`), not with `COUNT(DISTINCT (a, b))`: the aggregate form always sorts, the subquery can hash.
- **Unfiltered visitors take a separate path** (`visitorsFiltered: false`): one index-only range count per bucket on `(team_id, project_id, time)`, and the views come straight from `stats_visitor_views`. Any new condition that narrows visitors must be added to `StatsAggregationsSqlBuilder::VISITOR_FILTERS`, which feeds both the filtered WHERE clause and the choice of the path; a placeholder written only into the SQL would be ignored on the unfiltered path.
- **Index-only scans need a fresh visibility map.** With a stale one the period query is 3 to 4 times slower. `stats_visitors` is therefore vacuumed after every 10,000 inserts (storage parameters set by migration). Give another large insert-mostly table the same parameters before relying on index-only scans there.
- **Check a rewrite against the old query** over ranges, filters and both scopes (project, all projects) on a production clone, row by row, before trusting a timing.
- **The grouped cards read visitors from one covering index:** `stats_visitors_team_id_project_id_time_dimensions_index` on `(team_id, project_id, time) INCLUDE (id, all dimension ids)` (about 630 MB on 5 million rows; a 30 day card reads about 2,700 pages instead of 30,000). `id` is included for the page views join. A new dimension column on `stats_visitors` must be added to it (build the extended index concurrently under a new name, then drop the old one; `VACUUM` after a backfill), otherwise every card falls back to the heap as soon as that dimension is grouped or filtered; `StatsVisitorsDimensionsIndexTest` fails until it is. With a stale visibility map the index is slower than none. The plain `(team_id, project_id, time)` index stays: pure counts read a third of the pages there. The index needs a project to range-scan by time. "All projects" has no `project_id` equality (and Postgres before 18 no skip scan), so the grouped builder scans visitors with `:visitorsProjectCondition`, which names the team's project ids as `project_id IN (...)` in that scope (a 30 day card of a team with 27 projects: 48 instead of 131 ms). `StatsFilterConditionsBuilder::build()` only returns it with `withVisitorsProjectCondition: true`, because the list costs a query. Use it for range scans of `stats_visitors` that read dimensions, never for plain counts: those run index-only on `(team_id, time)` and would lose that plan. A key of `(team_id, time)` was measured and rejected, it is worse for every project view.
- Measured and rejected: raising `work_mem` per query (halves referrer filters, slows device filters), `random_page_cost = 1.1` (slower grouped queries), one covering index per dimension (13 x 240 MB), extended statistics for the dependency of `team_id` on `project_id` in `stats_visitors` (the planner treats both columns as independent and underestimates rows; with the corrected estimate it picks slower plans for the largest single-project team, filtered 12 month query 393 -> 786 ms).

## Page Views

Since laravel-client v6 the client reports every qualified page view (including the visitor's first one, the visitor event is no view) as one small queue job; a long-running worker buffers them in RAM and sends one batch per minute. Page views are **on by default** in the client (always off on `sync`/`deferred`/`background` queues; the only option is `page_views.enabled`, everything else is opinionated and hard-coded) and **do not count as events** against the plan quota.

Backend design (keep these properties when touching it):

- **Storage:** `stats_visitor_views` (one row per visitor-day: total `views`, `last_viewed_at`) and `stats_visitor_pages` (visitor x page) plus the team-scoped lookup `stats_pages`. Both carry copies of `team_id`/`project_id`/`time` from `stats_visitors` (written via `INSERT ... SELECT`, never from PHP) so queries can range-scan and hash join them. No click order, no per-click timestamps.
- **Ingest** (`StatsViewIngestService`): query builder only, never Eloquent (a `StatsVisitor` update would fire the observer and wipe the cache). The batch marker (`stats_view_batches`) and the upserts share one transaction, so a retry is either fully counted or not at all. Hashes not yet known go to `stats_views_pending` and are retried after 2, 15 and 90 minutes (`ResolvePendingStatsViews`), then dropped. Hard cap 500 views per visitor-day.
- **Cache:** `pd_view`, `pd_viewer`, `pd_bounce` are additive and belong to exactly one bucket (the visitor's arrival), so `StatsIncrementService::handleViews()` increments them in closed buckets too instead of invalidating. It runs **after** the commit (no long-held row locks). A retry that finds the marker without `cache_applied_at` drops the visitors' buckets instead. A cached row without `pd_view` counts as a miss in `getAggregatedData()` (lazy refill, no flush on deploy). `app:refresh-page-view-aggregations` drops yesterday's buckets nightly to heal the lazy-fill/increment race.
- **Visibility:** no usage bit. `Project::hasRecentPageViews()` / `Team::hasRecentPageViews()` (views in the last 30 days via `page_views_seen_at`) gate the views join in the grouped builders, the dashboard prop `pageViews` and the MCP keys. `page_views_since` tells "not tracked yet" from 0.
- **Top Pages** (`StatsTopPagesSqlBuilder`, `StatsService::TOP_PAGES_TYPE`) is deliberately **not** in `StatsService::$statsTypes` (that list feeds API, MCP, reports and ingest lookups); it is whitelisted explicitly where offered (dashboard, Query API grouped, MCP breakdown).
- Ratios (`vpv`, `bounce_rate`) always divide by viewers, never by visitors.
