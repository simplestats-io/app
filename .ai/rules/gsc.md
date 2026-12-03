---
paths:
  - 'app/Services/Gsc/**'
  - 'app/**/*Gsc*.php'
  - 'app/Builder/StatsKeywords*.php'
  - 'docs/google-search-console.md'
---

# Google Search Console Keywords

## Google Search Console Keywords

Projects can connect Google Search Console (`docs/google-search-console.md`) to get a **Keywords** tab in the Tracking card. Keep these properties when touching it:

- **One connection per project** (`gsc_connections`, unique `project_id`): OAuth tokens (`encrypted` casts) of the Google account that connected it, the linked `site_url` and `reconnect_required_at`. Only the user who connected Google may pick the property (`GscConnectionRequest`): their account may read properties of other clients that another editor of the project must not import. Connecting goes through `GscConnectionController` (Socialite GoogleProvider with the scope `webmasters.readonly`, fixed callback `/search-console/callback`, the project uuid travels in the session). The feature is only shown when `services.google_search_console.*` (`GSC_GOOGLE_CLIENT_ID`/`SECRET`, falling back to `GOOGLE_*`) are set (`GscConnection::isAvailable()`), so self-hosters need their own Google OAuth client. It is built via Socialite `buildProvider` (not the login's `google` driver) so it can get its own Google client if needed. The redirect URI registered at Google is `/search-console/callback`, never under `/oauth/` (Socialstream's `oauth/{provider}/callback`).
- **Storage:** `stats_keyword_totals` (project, GSC day, keyword) holds what the Keywords tab shows, fetched **without** the page dimension: Google counts one impression per shown page, so summing per-page rows inflates impressions and worsens the position for searches that show several of the site's pages (brand searches). `stats_keyword_daily` (project, GSC day, keyword, page: clicks, impressions, average position) is only for the entry page filter and the revenue estimate with the team-scoped lookups `stats_track_keywords` and `stats_pages` (the page-view lookup, never `stats_page_entries`, so GSC urls do not show up as entry pages). Page urls are reduced to the path and run through `PagePathHelper::normalize()` so they match entry pages by name. `date` is Google's day (Pacific Time), not the team timezone.
- **Sync** (`GscSyncService`, `SyncGscDataJob`, daily `app:sync-gsc-data`): every run re-fetches the last `RESYNC_DAYS` days, because Google revises them, and **replaces** the window (delete + insert in one transaction) instead of upserting. Linking a property queues a 16 month backfill as independent weekly window jobs (no chain: one failing window must not cancel the rest), newest first, on the `low` queue (the `default` queue's `retry_after` of 90s is shorter than a large window). A window only writes while its connection still exists (row lock), so a disconnect during a sync leaves no rows behind. A 401/403 or `invalid_grant` sets `reconnect_required_at` and stops syncing until the user reconnects, never retry endlessly.
- **Query** (`StatsKeywordsSqlBuilder`, `StatsService::KEYWORDS_TYPE`): deliberately **not** in `StatsService::$statsTypes` (like Top Pages), whitelisted on the dashboard and in the MCP breakdown only. GSC rows have no visitors, so only project, date range and the entry page filter (matched by path) apply. Position is weighted by impressions. `est_net` is an **estimate** (page revenue times `clicks(keyword, page) / GREATEST(clicks(page), visitors(page))`) and must always be labeled as one in UI, docs and AI answers.
