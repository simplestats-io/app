# Changelog

All notable changes to `simplestats-io/app` will be documented in this file.

## v7.32.0 - 2026-12-29

### Changed

- "Today" and other hourly ranges now compare with the same hours of the previous day(s) when "Previous period" is selected.
- "Previous cycle" is no longer a separate comparison type. Existing links, saved filters and API calls with `comparison=cycle` continue to work and use "Previous period".
- Redesigned recommendations page.

### Fixed

- Year over year comparisons of a range ending on February 29 stay in February.
- Dashboard charts load reliably when the comparison range includes a daylight saving time change.

### Upgrade notes

- No action required.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.31.3...v7.32.0

## v7.31.3 - 2026-12-22

### Changed

- Error monitoring (only active if you set a Sentry DSN) now sends less data: no URL query strings, no tokens from links, no values from database error messages, no log messages and no form input. Errors are still reported.

### Upgrade notes

- No action required. `SENTRY_BREADCRUMBS_LOGS_ENABLED` and `SENTRY_BREADCRUMBS_LIVEWIRE_ENABLED` no longer have an effect and can be removed.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.31.2...v7.31.3

## v7.31.2 - 2026-12-22

### Changed

- IP geolocation no longer falls back to other external services. If ip-api.com does not answer, only the local MaxMind database is used. Without it, the visitor is still tracked, just without a location.

### Fixed

- A failed location lookup is now retried by the next job instead of being remembered by the queue worker.

### Upgrade notes

- No action required. To keep locations while ip-api.com is rate limited, install the free MaxMind database (`MAXMIND_LICENSE_KEY`, then `php artisan location:update`) or set `IP_API_TOKEN` for ip-api Pro.
- `IPINFO_TOKEN` and `IP2LOCATIONIO_TOKEN` are no longer used and can be removed.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.31.1...v7.31.2

## v7.31.1 - 2026-12-22

### Changed

- Error monitoring (Sentry) now receives less data. Request bodies, outgoing HTTP calls, cache keys, query bindings, stack trace arguments and client IP headers are no longer sent. Errors are still reported.

### Upgrade notes

- No action required. If you use Sentry on your own installation, these variables no longer have any effect and can be removed: `SENTRY_BREADCRUMBS_CACHE_ENABLED`, `SENTRY_BREADCRUMBS_HTTP_CLIENT_REQUESTS_ENABLED`, `SENTRY_TRACE_CACHE_ENABLED`, `SENTRY_TRACE_HTTP_CLIENT_REQUESTS_ENABLED`.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.31.0...v7.31.1

## v7.31.0 - 2026-12-21

### Upgrade notes

- This release contains a database migration that removes AI assistant conversations of users who were permanently deleted in the past. The Docker image runs it on start, other setups run `php artisan migrate --force` as usual.

### Fixed

- Permanently deleting a user now also deletes their AI assistant conversations. Users who are only marked for deletion keep them until the deletion becomes final.
- The recovery dump of a deleted user now includes their AI assistant conversations.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.30.0...v7.31.0

## v7.30.0 - 2026-12-21

### Security

- Updated Laravel, Symfony, Guzzle, phpseclib and other dependencies to versions without known security advisories. Updating is recommended for all self-hosted installations.
- Password confirmation is now limited to 6 attempts per minute.

### Upgrade notes

- This release contains a database migration for the AI assistant's conversations. Existing conversations are kept. The Docker image runs it on start, other setups run `php artisan migrate --force` as usual.
- If your team uses its own AI key without choosing a model, "Provider default" now points to newer models for most providers (for example Claude Sonnet 5 for Anthropic). Pick a model in the team's AI settings to pin it. Gemini is unchanged.

### Fixed

- The password confirmation dialog now shows a message when there were too many attempts.
- The AI assistant keeps answering when the model tries to use an action that is not available to the user.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.29.1...v7.30.0

## v7.29.1 - 2026-12-21

### Changed

- Redesigned the payment alert, registration alert and report emails. The project (icon, name and domain) now appears once at the top, the heading names only the event, and the details are easier to scan.
- Payment alerts show the amount in the heading, and regular payment alerts also show it in the subject, so you see it in your inbox right away.
- The illustrations are smaller, so the numbers are visible sooner.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.29.0...v7.29.1

## v7.29.0 - 2026-12-17

### Added

- New command `php artisan app:create-team {name} {owner-email}` to add further teams on self-hosted installations, for example one per business or client. The owner switches to the new team in the team menu, finishes its setup and invites people. Before, this needed a second user account.

### Upgrade notes

No action required.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.28.0...v7.29.0

## v7.28.0 - 2026-12-17

### Added

- After two weeks of incoming data, the admin of a self-hosted installation (the first user) gets one mail and a dismissible note on the dashboard asking to share SimpleStats with a GitHub star or a post on X. Owners of other teams are never asked, and the mail has an unsubscribe link.
- The self-hosted docs explain how to add more teams, for example one per client: every user created with `php artisan app:create-new-user` gets their own team.

### Upgrade notes

No action required. The scheduler now also runs `app:send-lifecycle-mails --self-hosted` on self-hosted installations, which only sends the mail above.

### What's Changed

* Bump the npm-minor-and-patch group with 2 updates by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/421

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.27.0...v7.28.0

## v7.27.0 - 2026-12-14

### Security

This release contains security fixes. Please update your self-hosted installation.

- Hardened the dynamic environment favicon route.
- Tightened how a password can be set on an account.
- Regenerating a project token now uses a POST request.

### Upgrade notes

- Includes a database migration, run `php artisan migrate` as usual.

### Added

- Report and alert mails show the project's favicon and domain.

### Fixed

- Open tabs reload when a lazy loaded chunk is missing after a deploy.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.26.0...v7.27.0

## v7.26.0 - 2026-12-12

### Added

- Projects: the "Your Projects" list has a search field as soon as it spans more than one page. It matches the project name and the domain.
- Projects: each row now shows the domain below the project name.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.25.4...v7.26.0

## v7.25.4 - 2026-12-10

### Fixed

- Page views: a batch that is retried after a short outage now also schedules the matching of its pending views and marks the project as tracking page views.
- Page views: matching pending views to their visitors is safe to retry as well. The next attempt is always scheduled and the dashboard cache is recounted when an increment fails.
- Page views: the dashboard cache of a visitor at the daily view cap is incremented only by the views that were stored.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.25.3...v7.25.4

## v7.25.3 - 2026-12-10

### Changed

- Ingest jobs are retried with a backoff: four attempts (after 5, 30 and 120 seconds) instead of two in a row, so tracking keeps working through a short database restart. This includes the job that matches pending page views to their visitors.
- Updated npm dependencies (Vue 3.5.47, axios 1.22.0).

### What's Changed

* Bump the npm-minor-and-patch group with 3 updates by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/420

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.25.2...v7.25.3

## v7.25.2 - 2026-12-07

### Security

- Updated the passkey dependencies (`spomky-labs/pki-framework` 1.6.4, `web-auth/webauthn-lib` 5.3.18, `spomky-labs/cbor-php` 3.5.0, `web-auth/cose-lib` 4.9.0) to address recently published security advisories. Self-hosters should update.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.25.1...v7.25.2

## v7.25.1 - 2026-12-06

### Added

- Home page: scrolling logo strip of companies and creators using SimpleStats, in light and dark mode (static for visitors with reduced motion).

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.25.0...v7.25.1

## v7.25.0 - 2026-12-05

### Added

- MCP and Ask AI: `get-grouped-breakdown` supports the new `custom_property` dimension (with the `property` and optional `lifetime` parameters) and returns the same registrations, payments and revenue per value as the custom property card on the dashboard.
- MCP and Ask AI: `list-stats-capabilities` lists the tracked custom event names and custom property names per project.

### Security

- The team-scoped stats tools are no longer registered on the local (stdio) MCP server, which runs without a signed-in user.
- Every MCP stats tool is covered by tests for foreign teams and for projects outside a member's project selection.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.24.2...v7.25.0

## v7.24.2 - 2026-12-05

### Fixed

- Report mails: the name column of the breakdown tables now uses the available width. With fewer tracked metrics (e.g. only visitors) names are shown up to 50 characters instead of being cut at 20.
- Report mails: page paths are shortened at their start, all other dimensions (campaigns, referrers, countries, ...) at their end, so the distinguishing part stays visible.
- Report mails: names containing a "|" no longer break the table, and long names wrap on phones instead of widening the table.
- Payment alert mail: replaced a typographic apostrophe in the heading.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.24.1...v7.24.2

## v7.24.1 - 2026-12-05

### Changed

- Updated Composer dependencies, including Laravel 12.75.
- Added a test that fails when a team-owned model is not scoped to the current team.

### What's Changed

* Bump laravel/framework from 12.72.0 to 12.74.0 by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/419

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.24.0...v7.24.1

## v7.24.0 - 2026-12-04

### Added

- **Share links:** share a project's stats on a public, read-only page that anyone with the link can open without an account. Create links in the new "Share Dashboard" section of the project page. Visitors, registrations and activity are always included; revenue and the top referrers and countries are optional. Links can get an expiry date and can be revoked at any time. Viewers of the page can switch between a few time ranges. The page is rate limited, not indexed by search engines and shows a small "Powered by" badge.

### Changed

- The unused branding settings and the related Inertia prop were removed. The logo and auth background paths now live in the views.

### Upgrade notes

- Run the migrations (`php artisan migrate`): this release adds the `share_links` table.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.23.0...v7.24.0

## v7.23.0 - 2026-12-03

### Added

- **Input fields on the Ask AI confirmation card:** when the assistant proposes a change (a campaign, ad spend, a project, team settings or an invitation), the card now shows real input fields: selects for projects and campaigns, checkboxes for tracked usages and flags, and the stored values for updates. You can fill in what is missing and change the proposed values before confirming, so the assistant no longer has to ask for every detail first. Invalid entries keep the card open for correction.

### Changed

- Cards and chat forms state "All projects" when a campaign or an invitation is not limited to selected projects.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.22.0...v7.23.0

## v7.22.0 - 2026-12-03

### Added

- **Forms in the chat of MCP clients:** when you ask Claude (or another MCP client that supports MCP Apps) to create a campaign, record ad spend, update a project or change team settings and details are missing, it now opens a real form right in the chat instead of asking for each value. Projects and campaigns are offered as selects, tracked usages and flags as checkboxes, and updates show the stored values. Nothing changes until you submit the form, and the change is checked against your role and project access as before. Requires a connection with "Also allow changes".

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.21.0...v7.22.0

## v7.21.0 - 2026-12-03

### Changed

- The dashboard loads several times faster on long ranges when the aggregation cache is not filled yet. The main KPI query was rebuilt for that.
- The breakdown cards (referrers, UTM values, entry pages, locations, devices) read visitors from a new covering index on `stats_visitors`, for a single project and for "All projects".
- Autovacuum of `stats_visitors` now starts after a fixed number of inserts, so the dashboard queries stay fast on large tables.

### Fixed

- Hour ranges longer than 24 hours mixed up the same hour of different days. A migration clears the cached hour values, they refill with the correct numbers.

### Upgrade notes

- `php artisan migrate` builds a new index on `stats_visitors` and vacuums the table afterwards. Writes are not blocked. On large installations this takes a few minutes once and needs free disk space of up to the size of the `stats_visitors` table.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.20.0...v7.21.0

## v7.20.0 - 2026-12-03

### Added

- Laravel Go client: the official client for apps on [Laravel Go](https://laravel.com/go) is released as [`github.com/simplestats-io/laravel-go-client`](https://github.com/simplestats-io/laravel-go-client) v1.0.0. It tracks visitors, registrations, logins, payments, page views, custom events and custom properties and sends them to the same API as the PHP and Rust clients.
- Docs page [Laravel Go](https://simplestats.io/docs/laravel-go.html) with setup, payments, logins, custom events and properties.
- Landing page `/laravel-go-analytics` with translations (SaaS only, self-hosted builds do not serve it).
- Docs: how to keep a custom payment model in sync on refunds.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.19.2...v7.20.0

## v7.19.2 - 2026-12-02

### Security

- Hardened account linking for Google and GitHub login: when a provider login is linked to an existing account whose email address was never verified, all credentials previously set up on that account are reset.

### Fixed

- The login page now shows a hint when Google or GitHub cannot be reached, instead of an error page.
- Error messages of the Google and GitHub login (for example an expired login session) are now shown on the login and registration pages.
- Email addresses are now stored in lowercase on registration, profile updates and team invitations, so a mixed-case address still matches a later Google or GitHub login.
- File imports of visitors and users are much faster: tracking lookups are cached during the import (a 50k row import took about 25 minutes before).

### Docs

- Noted that PHP settings changed in Forge reach Octane only after a restart of the daemon.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.19.1...v7.19.2

## v7.19.1 - 2026-12-01

### Changed

- Renamed "Laravel for Rust" to "Laravel Rust" on the landing page, docs and blog post, following Laravel's own renaming.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.19.0...v7.19.1

## v7.19.0 - 2026-12-01

### Added

- **Laravel for Rust:** SimpleStats now has an official client for [Laravel for Rust](https://laravel.com/rust) apps, the crate [`simplestats-laravel-rust-client`](https://crates.io/crates/simplestats-laravel-rust-client) ([GitHub](https://github.com/simplestats-io/laravel-rust-client)). It tracks visitors, registrations, logins, payments, page views and custom events into the same dashboard as the PHP client. New docs page `docs/laravel-rust.md` and a landing page `/laravel-rust-analytics` (SaaS only).

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.18.1...v7.19.0

## v7.18.1 - 2026-12-01

### Fixed

- `POST /api/v1/stats-hit` no longer rejects page URLs whose query string contains characters that browsers send unencoded, such as `|`, `{`, `}` or a `%` without an escape (for example `?utm_term=laravel|php` or `?utm_content={keyword}`). These hits were answered with a 422 and not counted. Thanks @joelclermont!

### What's Changed

* Bump the npm-minor-and-patch group with 2 updates by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/417
* Accept stats-hit URLs with query characters that browsers send unencoded by @joelclermont in https://github.com/simplestats-io/app/pull/418

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.18.0...v7.18.1

## v7.18.0 - 2026-12-01

### Added

- **Exact visitors for Fathom imports:** the Fathom import takes an optional Fathom API key and site ID. With them, the import reads the real entries from the Fathom API and creates one visitor per entry instead of one per viewed page. The CSV stays the source for everything else, and without a key the import works as before. The key is only used for this one import and never stored. Thanks to @joelclermont for building and testing it against five years of real data.

### Changed

- The docs group the guides for sites and apps outside a plain Laravel setup under "Beyond Laravel", and the static caching guide links the Cloudflare Workers guide.

### What's Changed

* Import exact visitors from a Fathom export with a Fathom API key by @joelclermont in https://github.com/simplestats-io/app/pull/416

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.17.0...v7.18.0

## v7.17.0 - 2026-12-01

### Added

- **`POST /api/v1/stats-hit`:** an edge function in front of a site without Laravel (for example a Cloudflare Worker) forwards each raw page request, and SimpleStats decides whether it is a page view and records the visitor with its referrer and campaign together with the view. See the new guide [Static Sites on Cloudflare Workers](https://simplestats.io/docs/cloudflare-workers.html) and the "Create Hit" section of the Ingest API docs.

### Changed

- The visitor hash, host and page path normalization, the page view rules, the subscription interval lengths and the bot detection now come from `simplestats-io/php-client` 1.1, the same code the Laravel client runs. No change to stored data.
- The blog shows six posts per page.

### Upgrade notes

- Nothing to do for self-hosters: the Docker image and `composer install` pick up `simplestats-io/php-client` 1.1 from Packagist.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.16.2...v7.17.0

## v7.16.2 - 2026-12-01

### Fixed

- A social login that the provider rejects (for example after reloading the callback page) now shows a "please try again" message instead of an error page.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.16.1...v7.16.2

## v7.16.1 - 2026-12-01

### Fixed

- Registrations, payments and custom events sent with an empty (null) `visitor_hash` are tracked again instead of failing in the queue.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.16.0...v7.16.1

## v7.16.0 - 2026-12-01

### Security

- Updated dependencies that had published security advisories.

### Upgrade notes

- Includes a migration, it runs automatically on deploy and with the Docker image.
- All outgoing mails are now sent through the queue with retries. Make sure a queue worker (Horizon) is running, as it already must for ingesting data.

### Added

- The first registration of a project gets its own registration alert, with where the user came from.
- Blog: posts dated in the future stay hidden and go live on their day automatically, without a deploy.
- Blog: filter posts by tag, and every post shows related posts.

### Fixed

- A failing alert mail no longer fails the data ingest. Alerts are retried instead of lost.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.15.1...v7.16.0

## v7.15.1 - 2026-11-30

### Changed

- Landing page headlines render in semibold again, as before v7.15.0. Figtree 800 is no longer loaded, which saves one font file.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.15.0...v7.15.1

## v7.15.0 - 2026-11-30

### Upgrade notes

- Two new migrations (`first_payment_tracked_at` on projects, click and goal tracking on lifecycle mails). The Docker image runs them on start; on other setups run `php artisan migrate --force`. Projects that already have payments are backfilled, so they do not get a "first payment" alert for their next one.

### Added

- The payment alert celebrates the first payment of a project: its own subject, where the paying customer came from (campaign, referrer or source) and a link to the revenue by channel.
- New landing page `/laravel-analytics` (all languages), linked from the homepage, docs and blog.

### Changed

- The landing page shows one fixed hero instead of rotating between A/B variants, and its title, meta description and headline now lead with "Laravel Analytics".
- Headlines using `font-extrabold` now load and render the real Figtree 800 weight.
- The description of project alerts now correctly says they are on by default for the events a project tracks.

### Fixed

- Tracked values (e.g. `utm_campaign`) are escaped in the payment and registration alert mails, so a crafted value can no longer render as a clickable link.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.14.2...v7.15.0

## v7.14.2 - 2026-11-30

### Changed

- The landing page footer is now grouped into four columns: Why SimpleStats?, Resources, Community and Legal, with the links sorted by topic.
- Updated a testimonial on the landing page.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.14.1...v7.14.2

## v7.14.1 - 2026-11-29

### Fixed

- Fathom import: exports with NUL bytes for an unknown country can be uploaded.
- Fathom import and page view import: two spellings of one page (e.g. `/daily/` and `/daily`) no longer stop the import with a database error.
- Fathom import: on the day daylight saving time starts or ends, all visitors stay on that day.
- Fathom import: operating system and browser names are stored like live tracking (e.g. "Mac" instead of "OS X"), so one system no longer shows up twice.
- Fathom import docs: they explain that imported visitors and entry pages are higher than in Fathom for visitors who view several pages.
- Ask AI: links to the docs and the blog open in a new tab.

### What's Changed

* Bump the npm-minor-and-patch group across 1 directory with 5 updates by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/415

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.14.0...v7.14.1

## v7.14.0 - 2026-11-29

### Added

- Quarterly subscriptions: payments with `subscription_interval` set to `quarter` count in MRR (as net / 3), in the subscriber count and as the current plan of a user. A quarterly subscription stays active for three months plus the grace days after its latest payment. Accepted by the ingest API and the payment import.
- The subscription intervals are now derived from one place, so further intervals are a small change.

### Upgrade notes

- Update your server before updating `simplestats-io/laravel-client` to the version that tracks quarterly subscriptions. An older server rejects quarterly payments.

### What's Changed

* Track quarterly subscriptions by @joelclermont in https://github.com/simplestats-io/app/pull/413

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.13.2...v7.14.0

## v7.13.2 - 2026-11-29

### Fixed

- Octane (FrankenPHP): requests now run in the current release directory, so features that start subprocesses (e.g. OG image generation) keep working after old releases are removed.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.13.1...v7.13.2

## v7.13.1 - 2026-11-29

### Fixed

- Google Search Console: when the Search Console permission was left unticked on the Google consent screen, connecting now asks Google once more instead of showing an error.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.13.0...v7.13.1

## v7.13.0 - 2026-11-29

### Fixed

- Google Search Console keywords: impressions and average position now match Search Console. Searches that show several pages of your site (e.g. brand searches) were counted once per page. Reconnect Search Console on the project page (Disconnect, then Connect) to re-import the history with the corrected numbers.

### Upgrade notes

- One new migration, run automatically by the Docker image.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.12.1...v7.13.0

## v7.12.1 - 2026-11-29

### Fixed

- Fathom import: exports with the Country dimension are accepted. The `country_code` column is used for the location, so countries, regions and cities are stored like live tracking ("United States (US)").
- Fathom import: large exports (several years, hundreds of thousands of rows) can be uploaded and imported. The upload counts rows without loading the file, and the import streams the CSV bucket by bucket instead of holding it in memory.
- Data imports in general: counting the rows of an upload no longer loads the whole file.

### Upgrade notes

- The Fathom import now only accepts CSV files (`csv`, `txt`), which is the format Fathom exports.

### What's Changed

* Accept the country code column of a Fathom export by @joelclermont in https://github.com/simplestats-io/app/pull/411
* Import large Fathom exports without loading the whole file by @joelclermont in https://github.com/simplestats-io/app/pull/412

### New Contributors

* @joelclermont made their first contribution in https://github.com/simplestats-io/app/pull/411

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.12.0...v7.12.1

## v7.12.0 - 2026-11-29

### Added

- Google Search Console integration: connect a project to Search Console and see which Google keywords bring visitors in a new Keywords tab of the Tracking card, with clicks, impressions, CTR, average position and an estimated revenue per keyword. The property matching the project domain is linked automatically, up to 16 months of history are imported and the keywords update daily.
- Projects with Google traffic that are not connected yet get a Keywords tab inviting to connect Search Console.
- Ask AI and the MCP server can break down stats by Google keyword.

### Upgrade notes

- Three new migrations, run automatically by the Docker image.
- Self-hosted: the integration only shows up once you configure your own Google OAuth client (`GSC_GOOGLE_CLIENT_ID` / `GSC_GOOGLE_CLIENT_SECRET`), see [Google Search Console](https://simplestats.io/docs/google-search-console.html). Nothing to do if you do not want it.

### What's Changed

* Google Search Console keywords by @Sairahcaz in https://github.com/simplestats-io/app/pull/409
* Fix CLA allowlist casing by @Sairahcaz in https://github.com/simplestats-io/app/pull/410

### New Contributors

* @Sairahcaz made their first contribution in https://github.com/simplestats-io/app/pull/409

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.11.0...v7.12.0

## v7.11.0 - 2026-11-27

### Added

- Campaigns page: totals for the selected period across all channels (ad spend, net revenue, revenue after ad spend and blended ROAS) above the campaign table.

### Changed

- Campaigns table: long campaign names are truncated and the run dates are shown on two lines.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.10.0...v7.11.0

## v7.10.0 - 2026-11-27

### Added

- **Simpler installation step:** three numbered steps, a live status that shows when the first data arrives, and a link to the troubleshooting guide when nothing arrives after a few minutes. Setups whose landing page is not rendered by Laravel (marketing site or separate frontend app) sit behind a disclosure.
- **Install with your AI agent:** a prefilled prompt for Claude Code, Cursor, Codex and other coding agents installs the client, picks the setup for your frontend and adds registration and payment tracking, following the new [agent install guide](https://simplestats.io/docs/agent-install.md).
- **Setup guides per frontend:** Next.js, Nuxt, Astro, Webflow, Framer and WordPress, plus the beacon based setup for single page apps on another domain (requires laravel-client 6.4).

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.9.1...v7.10.0

## v7.9.1 - 2026-11-27

### Fixed

- Ask AI and the MCP `search-docs` tool find the right documentation page more reliably: rare, specific terms count more than common words, results show up to two excerpts per page, and the assistant can now read a whole doc page.
- Mails: code blocks wrap and get a light background, section headings are larger and stand out from bold text.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.9.0...v7.9.1

## v7.9.0 - 2026-11-26

### Added

- **Ad spend per source:** ad spend entries get an optional name (e.g. "Reddit") and the `utm_source` of their ads. The campaign page then shows spend and cost per visitor per source in the "By source" table. The MCP tools `record-ad-spend`, `update-ad-spend` and `list-campaigns` support both fields.

### Fixed

- Editing or deleting an ad spend entry, editing or deleting a custom date range preset, and cancelling or rolling back a data import did nothing in the browser.
- Deploys no longer trigger a false "schedule did not run" health check mail.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.8.1...v7.9.0

## v7.8.1 - 2026-11-26

### Fixed

- Existing users can log in with Google and GitHub again. The social login was rejected and redirected back to the provider.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.8.0...v7.8.1

## v7.8.0 - 2026-11-26

### Upgrade notes

- Set `ADMIN_MAIL` in your `.env` to your own address. It receives health check, queue (Horizon) and backup alerts as well as user feedback. Without it these mails are not sent, and the feedback entry is hidden.
- Two new migrations run automatically on start of the Docker `app` container (otherwise run `php artisan migrate --force`).

### Added

- Users purged for inactivity are archived with name, email and creation date only, and the archive is pruned after 365 days (`model:prune`). A migration strips existing archive entries down to these fields.
- Docs: tracking a marketing site outside Laravel (Next.js, Nuxt, Astro, Webflow, Framer, WordPress) with the beacon script of laravel-client v6.3.0.

### Fixed

- Admin and alert mails no longer fall back to a default recipient when `ADMIN_MAIL` is not set.
- The app's built-in self-tracking only runs when `SIMPLESTATS_API_TOKEN` is set (or `SIMPLESTATS_ENABLED` is set explicitly).
- The support chat entry is only shown on the hosted version.
- A `www.` inside a referer host is no longer stripped, so a host like `my-www.app.com` is no longer mistaken for the project's own domain.
- The hosted docs route only serves files from the built docs folder (self-hosted installs redirect docs urls to the public docs and were not affected).
- Requests for a directory below `/docs/` return 404 instead of a server error.
- Requests to `/oauth/<unknown provider>` return 404 instead of a server error.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.7.0...v7.8.0

## v7.7.0 - 2026-11-24

### Added

- **Campaign traffic quality:** the campaign page shows visitors, cost per visitor, registrations and bounce rate for the selected period, plus a breakdown by utm_source.
- **Total spend:** when the selected period covers only part of a campaign, the Spend card also shows the campaign's total spend.
- The MCP server and Ask AI report the total spend and the cost per visitor of a campaign.

### Changed

- Visitors from paid ads (`utm_medium=paid`) that link to `#pricing` now land at the top of the landing page.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.6.1...v7.7.0

## v7.6.1 - 2026-11-24

### Fixed

- MCP clients can request write access again: the OAuth discovery metadata lists the `mcp:write` scope in production too, so the "Also allow changes" option shows up on the consent screen. Reconnect your MCP client to get it.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.6.0...v7.6.1

## v7.6.0 - 2026-11-24

### Upgrade notes

- The MCP server now signs in with OAuth. Project API tokens no longer work on `/mcp`: reconnect your MCP client once, it opens the browser for the sign-in. See the [MCP server docs](https://simplestats.io/docs/mcp-server.html) for every client.
- Self-hosted: nothing to configure. The OAuth key pair is generated in `storage/` on first use. For several app servers without shared storage, set `PASSPORT_PRIVATE_KEY` and `PASSPORT_PUBLIC_KEY`.

### Added

- **Manage SimpleStats from your AI agent:** the MCP server can now create and update campaigns, record ad spend, create projects (returns the API token), change tracking settings, read and update team settings, list team members and invite editors or viewers.
- **Read-only by default:** a new MCP connection only reads. Changes need the "Also allow changes" opt-in on the consent screen.
- **Ask AI can make changes:** the in-app chat uses the same tools. Every change is shown as a card and only runs after you confirm it.
- **Team-wide campaigns:** a campaign can apply to all projects of a team, e.g. one campaign running on several shops.

### Fixed

- OpenCode setup instructions match the current OpenCode config format.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.5.3...v7.6.0

## v7.5.3 - 2026-11-23

### Added

- Blog post on tracking Stripe, Paddle, Mollie and Polar payments in Laravel, linked from the related docs and blog posts.

### Fixed

- The promo banner on the landing page now stays pinned above the header while scrolling, also after jumping to the pricing section.
- Docs: every payment provider page now lists the webhook events it needs.
- Docs and landing page: Mollie and Polar are marked as beta, Lemon Squeezy as ending.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.5.2...v7.5.3

## v7.5.2 - 2026-11-23

### Fixed

- A fully refunded payment (`POST /api/v1/stats-payment` with a gross amount of 0 for a tracked payment id) is now removed instead of ignored, so it no longer counts as revenue, paying user or subscriber. The user's later payments move up, so the next one becomes the first payment. A gross of 0 for an unknown payment id is still ignored.
- Page view KPIs show an empty state until the first page views arrive, with a link to the setup docs, also for projects that do not track visitors.

### Added

- Docs: new page "Payment Providers" for laravel-client v6.2, which tracks Cashier Stripe, Cashier Paddle, Lemon Squeezy, Cashier Mollie and Polar payments with one line of config.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.5.1...v7.5.2

## v7.5.1 - 2026-11-22

### Fixed

- Payments with a gross amount of 0 are ignored on ingest (`POST /api/v1/stats-payment`). Payment providers create completed transactions without any charge, e.g. Paddle when a customer changes the payment method. They are no revenue, but were stored as payments and triggered payment alerts. The API answers them with 200 and does not store them. laravel-client v6.1.1 stops sending them in the first place.
- Calendar range presets are sorted after the rolling ones.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.5.0...v7.5.1

## v7.5.0 - 2026-11-22

### Upgrade notes

- The Docker image now serves the app with Laravel Octane on FrankenPHP (`serversideup/php` frankenphp-alpine) instead of nginx and PHP-FPM. `docker-compose.yml` and `.env` stay unchanged, nothing needs to be configured. To run without Octane, override the `app` command as described in [Laravel Octane](https://github.com/simplestats-io/app/blob/main/docs/self-hosted.md#laravel-octane).
- Classic installs (without Docker): Octane is optional, PHP-FPM keeps working. If you run Octane, call `php artisan app:reload-octane` after every update.

### Added

- Laravel Octane with FrankenPHP: the app boots once per worker, so requests (ingest included) skip the framework bootstrap and respond noticeably faster.
- `app:reload-octane` restarts the FrankenPHP workers without dropping requests.
- Compliance (GDPR, CCPA, PECR) and security pages.

### Changed

- Visitors are always tracked. The project form no longer offers them as an option, and a migration enables them on projects where they were switched off. Their visitor data was stored all along and shows up again.

### Fixed

- The tracking and project option pickers no longer show a stale selection after creating a project.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.4.0...v7.5.0

## v7.4.0 - 2026-11-21

### Added

- Visitors with a known referrer spam domain are dropped at ingest. Some bots send a real browser User-Agent from residential IPs and only give themselves away through a faked referer. The domains come from the community-maintained Matomo referrer spam list, which ships with the app and is refreshed weekly by the scheduler (`app:update-referrer-spam-list`).
- The visitor endpoint answers a spam referer with a `skip` hint, so laravel-client v6.1.0 and newer stop sending visitors from that domain for a day.

### Changed

- The bot check result is cached per User-Agent for a day, which makes the visitor and user endpoints noticeably faster.

### Upgrade notes

- Nothing to do. The weekly list refresh runs through the existing scheduler. Without outbound access to GitHub the bundled list is used.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.3.5...v7.4.0

## v7.3.5 - 2026-11-18

### Fixed

- Backups: removed the fixed size limits from the backup cleanup and monitor. The rotation already limits the number of backups, and a full disk shows up in the disk space health check.
- Sentry: errors thrown by Microsoft's link scanner (Outlook Safe Links) are no longer reported.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.3.4...v7.3.5

## v7.3.4 - 2026-11-18

### Changed

- Backups are now monitored with `backup:monitor`, scheduled daily at 06:00 when backups are enabled. It mails the admin address (`ADMIN_MAIL`) when the newest backup on a backup disk is older than one day. The daily "healthy backup" mail is turned off, so only problems are reported.
- This replaces the backup health checks added in v7.3.3, so they no longer appear on the health page.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.3.3...v7.3.4

## v7.3.3 - 2026-11-18

### Security

- Updated dependencies with security advisories (Laravel 12.72.0, Symfony components, phpseclib 3.0.58).

### Upgrade notes

- The `local` backup disk now keeps only the newest backup, the rotation only applies to other disks such as `s3`. If you back up to `local` only and want older backups, add an off-server disk via `BACKUP_DISKS=local,s3`.

### Added

- The health checks now report a failure when the newest backup on a backup disk is older than 26 hours, so a backup that silently stopped running is noticed.
- Owners who never finished the onboarding setup get a reminder mail.

### Fixed

- Backup cleanup runs after the backup, and the storage limit for the rotation is raised to 50,000 MB.
- Landing page performance and accessibility improvements.
- Removed an outdated custom events toggle from the docs.

### What's Changed

* Bump the npm-minor-and-patch group with 4 updates by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/405

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.3.2...v7.3.3

## v7.3.2 - 2026-11-17

### Fixed

- Stats groups with only a few value columns now show the full column labels (e.g. "Visitors" instead of "Vis.") whenever there is enough space. Views per Visitor is labelled "VPV" with an explanatory tooltip.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.3.1...v7.3.2

## v7.3.1 - 2026-11-16

### Fixed

- Entry pages and page views whose path merely ends in letters like a file extension (e.g. `/blog/accept-json`, `/blog/holding-you-back`) are no longer dropped. Only a real dotted extension of the last path segment (e.g. `/report.pdf`) marks a file now. The same fix ships in laravel-client v6.0.1.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.3.0...v7.3.1

## v7.3.0 - 2026-11-16

### Added

- **Visitor import:** import historical visitors with referrer, UTM parameters, entry page, location and device.
- **Page view import:** attach page views to imported or tracked visitors via their `visitor_hash`.
- **Fathom Analytics import:** upload a Fathom pageview export as it is on the new "Switch from another Tool" card on the Data Imports page. Visitors, page views, entry pages and sources match Fathom per day. See [How to import existing data](https://simplestats.io/docs/how-to-import-existing-data.html#importing-a-fathom-analytics-export).

### Fixed

- The user import failed when the file contained the documented tracking columns (`track_*`, `page_entry`, `location_*`, `device_*`).
- A finished data import could make later queue jobs of the same worker drop attributes on save.

### Upgrade notes

- Contains a migration (`stats_visitors.data_import_id`, index built concurrently). It runs automatically on container start.

### What's Changed

* Bump laravel/framework from 12.70.1 to 12.71.0 by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/404

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.2.1...v7.3.0

## v7.2.1 - 2026-11-16

### Fixed

- Page view KPIs show "-" instead of 0 for periods before a project's first tracked page view. The Query API returns `null` for these periods.

### Docs

- The event definition in Plans and Limits now states that page views are not events.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.2.0...v7.2.1

## v7.2.0 - 2026-11-16

### Added

- **Page Views.** SimpleStats now shows how many pages your visitors open:
  
  - a **Views** column in every dashboard breakdown
  - a **Top Pages** tab next to Entry Pages
  - the new KPIs **Page Views**, **Views per Visitor** and **Bounce Rate**
  
  The numbers appear automatically once a project sends page views with [laravel-client v6](https://github.com/simplestats-io/laravel-client). They are also available in the Query API and the MCP tools, and they do not count against the monthly event quota. See [Page Views](https://simplestats.io/docs/how-to-track-page-views.html) and [Counting Page Views](https://simplestats.io/docs/counting-page-views.html).
  
- New ingest endpoint `POST /api/v1/stats-views` for page views. It has its own rate limit.
  

### Upgrade notes

- The new tables are created by migrations, which the Docker image runs on start. No new environment variables are needed.
- Page views are sent by apps running laravel-client v6 through their queue (not on the `sync` queue). A long-running worker (`queue:work` or Horizon) sends them once a minute.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.1.0...v7.2.0

## v7.1.0 - 2026-11-15

### Fixed

- Dashboard views filtered to a registration cohort could show slightly inflated numbers for the current period (e.g. visitors or registrations that do not belong to the cohort), because their cached rows were incremented like unfiltered ones. These rows are now recomputed instead, and a migration clears the affected cache rows once.

### Upgrade notes

- Contains one migration (it only clears cache rows, they are rebuilt on the next page load). No action needed beyond the usual `php artisan migrate`.

### What's Changed

* Bump the npm-minor-and-patch group with 3 updates by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/403

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.0.4...v7.1.0

## v7.0.4 - 2026-11-12

### Fixed

- In dark mode the browser renders native UI dark as well (navigation bar, scrollbars, form controls), instead of light.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.0.3...v7.0.4

## v7.0.3 - 2026-11-12

### Fixed

- The browser status bar, including the one of the installed app, now matches the light or dark theme instead of always being white.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.0.2...v7.0.3

## v7.0.2 - 2026-11-11

### Fixed

- The web app manifest versions its icon URLs by content, so browsers that cached an older icon pick up the new one.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.0.1...v7.0.2

## v7.0.1 - 2026-11-11

### Fixed

- The app icons leave more room around the logo, so it no longer fills the whole launcher circle on Android. Reinstall the app to pick up the new icon.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v7.0.0...v7.0.1

## v7.0.0 - 2026-11-11

### Upgrade notes

- **The name and logo are no longer configurable through env.** `APP_NAME` no longer changes the displayed app name, and `APP_MARK_IMG`, `APP_LOGO_IMG`, `APP_LOGO_MAIL` and `APP_BACKGROUND` are no longer read. Installations that used them show the SimpleStats name and logo again after the upgrade. The name and logo are trademarks, see the [Trademark Guidelines](https://simplestats.io/trademark) for what is allowed with modified versions.
- Keep `APP_NAME` in your `.env` if it is set: it still serves as the prefix for cache, session, Redis and Horizon keys. Removing or changing it logs out all users.
- When building the frontend yourself, `VITE_APP_NAME` is no longer needed in `.env`.

### Added

- Self-hosted report and alert mails include a short note that cloud customers fund the development of the self-hosted edition.

### Changed

- The Trademark Guidelines now cover modified and publicly hosted versions and allow the name in a subdomain of your own installation.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v6.9.0...v7.0.0

## v6.9.0 - 2026-11-11

### Fixed

- The web app manifest now carries the configured app name (`APP_NAME`), starts on the dashboard and ships sharp icons, including a maskable icon for Android. Chromium browsers offer to install the app.

### Upgrade notes

- Includes a migration (`add_scheduling_to_announcements_table`) that runs automatically on deploy. It only backs a SaaS admin feature, self-hosted installations need no action.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v6.8.0...v6.9.0

## v6.8.0 - 2026-11-10

### Upgrade notes

- This release contains a data migration that runs `app:unify-locations` once. It merges duplicate country rows into one per country code. It commits per team, so it can take a while on large databases, but needs no manual action.

### Fixed

- Country names are now derived from the ISO country code, so the same country no longer shows up in several rows ("Netherlands" vs "The Netherlands"). Regions and cities without a name are no longer stored.
- Projects that track payments now require visitors or registrations to be tracked as well.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v6.7.0...v6.8.0

## v6.7.0 - 2026-11-04

### Upgrade notes

- Contains a new migration (`teams.installation_reminder_sent_at`). It runs automatically when the `app` container starts, no manual steps needed.

### Added

- New users are guided to their first data: until a team has received its first event, the dashboard shows a setup window with the installation steps (including the API token) and checks for incoming data live. As soon as the first data arrives it switches to a success message with an optional dashboard tour.

### Changed

- The dashboard tour no longer starts automatically, it is offered after the first data arrived.
- Removed the "Open Docs" banner, the setup window covers it.
- The setup page now ends with "Go to dashboard".

### Development

- `composer test` and CI run the test suite in parallel.
- Tests no longer send real HTTP requests: stray requests are blocked and the Paddle customer, pricing preview and self-tracking calls are stubbed.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v6.6.2...v6.7.0

## v6.6.2 - 2026-11-04

### Fixed

- The Retention page now shows a clear notice for projects that do not track registrations, instead of repeating the dashboard charts and breakdown.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v6.6.1...v6.6.2

## v6.6.1 - 2026-11-03

### Fixed

- Dropdowns inside dialogs (e.g. "Manage Access") are no longer cut off.
- Dropdowns open upwards when there is not enough room below them.
- Team invitations that are limited to selected projects now name those projects in the invitation mail.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v6.6.0...v6.6.1

## v6.6.0 - 2026-11-03

### Upgrade notes

- Contains a migration (`project_ids` on `team_user` and `team_invitations`). It runs automatically on container start (Docker) or with `php artisan migrate --force`.

### Added

- Per-project access for team members: administrators can limit an Editor or Viewer to selected projects, both when inviting and when updating a member. Limited members only see their projects, get per-project dashboards, only receive reports and alerts for their projects and don't see the other team members. Thanks @jhhazelaar!

### Security

- Tightened authorization for ad spend changes and for manually triggering reports.

### Changed

- Pull requests now come with a template that asks for screenshots of UI changes.
- Updated npm dependencies.

### What's Changed

* Bump the npm-minor-and-patch group with 3 updates by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/398
* Bump follow-redirects from 1.16.1 to 1.16.2 by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/400
* Bump glob and sucrase by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/401
* Bump minimatch and sucrase by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/402
* Add per-project access for editors and viewers by @jhhazelaar in https://github.com/simplestats-io/app/pull/399

### New Contributors

* @jhhazelaar made their first contribution in https://github.com/simplestats-io/app/pull/399

**Full Changelog**: https://github.com/simplestats-io/app/compare/v6.5.2...v6.6.0

## v6.5.2 - 2026-10-29

### Security

- Updated `symfony/mime` to 7.4.22 for [CVE-2026-45070](https://symfony.com/cve-2026-45070) (email header injection through MIME parameter names). Thanks @edgrosvenor!
- Updated the `qs` build dependency to 6.17.1 for [GHSA-6pq8-jhm2-2vcw](https://github.com/advisories/GHSA-6pq8-jhm2-2vcw). Thanks @edgrosvenor!

### Fixed

- Dropdown lists with long select options can now grow taller instead of cutting the options off.

### What's Changed

* Update qs to fix GHSA-6pq8-jhm2-2vcw by @edgrosvenor in https://github.com/simplestats-io/app/pull/397
* Update symfony/mime to fix CVE-2026-45070 by @edgrosvenor in https://github.com/simplestats-io/app/pull/396

**Full Changelog**: https://github.com/simplestats-io/app/compare/v6.5.1...v6.5.2

## v6.5.1 - 2026-10-27

### Changed

- `app:create-new-user` now prints a link to the GitHub repo after creating the first user of a self-hosted install. Nothing else changes, no action needed.
- The docs now install the client, Filament and Statamic packages via their new install commands (`simplestats-client:install`, `simplestats-filament:install`, `simplestats-statamic:install`).

**Full Changelog**: https://github.com/simplestats-io/app/compare/v6.5.0...v6.5.1

## v6.5.0 - 2026-10-27

### Changed

- Campaign revenue is now attributed by acquisition date, like the ad platforms do: the selected range picks a campaign's ad spend and the customers it acquired in that range, and revenue is everything those customers have paid to date. Before, spend in the range was compared with payments in the range, which mixed the cost of one period with revenue from customers acquired in earlier periods. Pick "All Time" to see whether a campaign paid off overall. Recently acquired customers have had little time to pay yet, so short ranges show a lower ROAS.
- CAC and CAC payback stay empty when a campaign has no ad spend in the selected range, instead of showing 0.

### Added

- Campaigns page: a "Runs" column shows the period covered by a campaign's ad spend entries.
- Campaigns page: campaigns without spend, registrations or revenue in the selected range are collapsed below the active ones and marked "No activity in this range".

### Fixed

- The "All Time" range covered only the last two months for projects whose stats start had not been calculated yet (it is updated nightly). It now falls back to the start of last year until then.
- Picking a range preset on the Campaigns page did nothing when the page had been opened with a range but without a preset.

### Upgrade notes

No action required. Docker installations pick up the release with `docker compose pull && docker compose up -d`.

### What's Changed

* Bump the github-actions group with 5 updates by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/395
* Bump the npm-minor-and-patch group with 3 updates by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/394

**Full Changelog**: https://github.com/simplestats-io/app/compare/v6.4.1...v6.5.0

## v6.4.1 - 2026-10-26

### Security

- Session and XSRF cookies are now marked `secure` automatically when `APP_URL` uses `https://`. Before, they were only secure if `SESSION_SECURE_COOKIE` was set explicitly. An explicit `SESSION_SECURE_COOKIE` value still takes precedence.

### Upgrade notes

No action required. Docker installations pick up the fix with `docker compose pull && docker compose up -d`.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v6.4.0...v6.4.1

## v6.4.0 - 2026-10-26

### Added

- **Official Docker image and compose setup.** SimpleStats now ships as a prebuilt image (`ghcr.io/simplestats-io/app`, amd64 and arm64) together with a `docker-compose.yml` that runs the app, Horizon, the scheduler, PostgreSQL and Redis. An optional Caddy profile takes care of HTTPS. Migrations run automatically on start, and updating is `docker compose pull && docker compose up -d`. See [Docker](https://simplestats.io/docs/self-hosted.html#docker-recommended) in the self-hosted docs.
- `/up` health endpoint for container and load balancer probes.
- `TRUSTED_PROXIES` env variable to trust a reverse proxy, so HTTPS and client IPs are detected correctly behind Caddy, Traefik, nginx and the like.

### Fixed

- Horizon workers on the self-hosted build no longer crash with "The stop-when-empty-for option does not exist". Shared dependencies now resolve to the same versions as the hosted version.
- `php artisan optimize` failed on the self-hosted build while caching views. The docs now use `php artisan optimize --except=views`.

### Security

- Updated `postcss-selector-parser` to 6.1.5 (GHSA-rj75-hqrm-r3gf). It is only used while building the frontend assets.

### Upgrade notes

No action required for existing installations. Recommended for classic (non Docker) setups:

- Run `php artisan optimize --except=views` instead of `php artisan optimize` when deploying.
- If SimpleStats runs behind a reverse proxy, set `TRUSTED_PROXIES` (`*` or the proxy IPs).

**Full Changelog**: https://github.com/simplestats-io/app/compare/v6.3.1...v6.4.0

## v6.3.1 - 2026-10-26

### Security

- Entry pages are now correctly scoped to the current team. Previously the `GET /api/v1/stats/groups?stats_type=page_entry` endpoint could return entry pages that did not belong to the requesting team. Updating is recommended for all self-hosted installations.

### Fixed

- The groups endpoint for entry pages no longer runs out of memory on installations with many entry pages.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v6.3.0...v6.3.1

## v6.3.0 - 2026-10-24

### Upgrade notes

- Contains a migration that recalculates the login and payment counters once. It runs automatically with `php artisan migrate` and takes a few seconds even on large databases.

### Fixed

- Paying Users, Reg-to-Pay, ARPPU and Time to Pay could be too high in projects whose payment ids also occur in another project. The nightly counter check now ranks payments per project, and affected dashboards refresh automatically.

### Improved

- Logins of paying users no longer discard the cached current period, so dashboards with month or year ranges stay fast throughout the day.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v6.2.1...v6.3.0

## v6.2.1 - 2026-10-24

### Security

- Upgrade `laravel/mcp` to 1.1.1 (fixes GHSA-m25c-38v7-94p8). The MCP endpoint now also supports the 2026-07-28 protocol revision, existing MCP clients keep working unchanged.
- Upgrade `livewire/livewire` to 4.4.8 (fixes GHSA-mhf7-xp6r-6qrc).
- Upgrade `vite` to 6.4.5 to fix the `launch-editor` advisories (build tooling only).

### Fixed

- Bump `follow-redirects` to 1.16.1 and `driver.js` to 1.10.1.
- Update `laravel/framework` to 12.70.1 and related dependencies.

### Upgrade notes

No action required. Run `composer install` and `npm ci && npm run build` as usual.

### What's Changed

* Bump driver.js from 1.9.0 to 1.10.1 in the npm-minor-and-patch group by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/391
* Bump follow-redirects from 1.16.0 to 1.16.1 by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/392

**Full Changelog**: https://github.com/simplestats-io/app/compare/v6.2.0...v6.2.1

## v6.2.0 - 2026-10-19

### Upgrade notes

- Run `php artisan migrate`: a migration adds the missing `check_name` and `check_label` columns to the health check history table.
- No new required environment variables. New optional ones:
  - `CACHE_STORE` (the Laravel 11+ name) is now read; `CACHE_DRIVER` keeps working as a fallback.
  - `BACKUP_ENABLED` (default `true`) turns scheduled backups off where the platform already backs up the database. On Laravel Cloud backups are off by default and target the attached bucket.
  - `SHARED_DISK` (default `local`) selects the disk used to hand data import uploads to the queue worker, for setups where web and worker do not share a filesystem.
  

### Added

- The first user created with `php artisan app:create-new-user` is now an admin, so a fresh self-hosted install can reach the admin panel, Horizon and Pulse right away.
- Trademark guidelines page and a license & trademarks section in the README.
- Horizon and Pulse are linked for admins in the profile dropdown, which is now grouped into sections.

### Fixed

- Scheduled project reports no longer abort when one of the recipients' accounts is deactivated, so all other reports of that run are sent again.
- Project reports and alerts are no longer sent to deactivated accounts.
- Removing a member from a team (or leaving it) now also removes their report and alert subscriptions for that team's projects.
- The Horizon health check is only registered when the queue actually runs on Horizon.
- Data imports work when the web server and queue worker run on separate filesystems.
- Page titles no longer render as "undefined SimpleStats" in builds without a local `.env`.
- The `storage/` skeleton is part of the repository again, so a fresh clone installs without errors.
- Broken API link in the landing page footer; the old API documentation URL now redirects to the ingest API docs.

### What's Changed

* Keep the storage skeleton in the repository by @edgrosvenor in https://github.com/simplestats-io/app/pull/383
* Read the cache store from CACHE_STORE as well as CACHE_DRIVER by @edgrosvenor in https://github.com/simplestats-io/app/pull/384
* Stop page titles rendering as "undefined SimpleStats" by @edgrosvenor in https://github.com/simplestats-io/app/pull/386
* Register the Horizon health check only when the queue runs on Horizon by @edgrosvenor in https://github.com/simplestats-io/app/pull/388
* Let backups default to off where the platform already backs the database up by @edgrosvenor in https://github.com/simplestats-io/app/pull/389
* Add the missing check_name and check_label health history columns by @edgrosvenor in https://github.com/simplestats-io/app/pull/385
* Hand data import uploads to the queue worker on a shared disk by @edgrosvenor in https://github.com/simplestats-io/app/pull/387
* Make the first user created by app:create-new-user an admin by @edgrosvenor in https://github.com/simplestats-io/app/pull/390

### New Contributors

* @edgrosvenor made their first contribution in https://github.com/simplestats-io/app/pull/383

**Full Changelog**: https://github.com/simplestats-io/app/compare/v6.1.1...v6.2.0

## v6.1.1 - 2026-10-15

**Full Changelog**: https://github.com/simplestats-io/app/compare/v6.1.0...v6.1.1

## v6.1.0 - 2026-10-14

### Upgrade notes

- **Backup disks are now configurable via `BACKUP_DISKS`** (comma-separated, default `local`). Previously backups were always written to `local` and `s3`. If you rely on off-server backups on S3, set `BACKUP_DISKS=local,s3` in your `.env` before updating, otherwise backups are only stored on the server. See `docs/self-hosted.md` (Backups).

### Fixes

- Server-side rendered public pages (landing page, auth pages) briefly showed `[object Promise]` before the page loaded, caused by the Vue 3.5.44 update in v6.0.1.

### What's Changed

* Bump ramsey/composer-install from 3 to 4 by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/379
* Bump actions/cache from 4 to 6 by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/377
* Bump actions/checkout from 5 to 7 by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/378
* Bump the npm-minor-and-patch group with 13 updates by @dependabot\[bot\] in https://github.com/simplestats-io/app/pull/382

### New Contributors

* @dependabot\[bot\] made their first contribution in https://github.com/simplestats-io/app/pull/379

**Full Changelog**: https://github.com/simplestats-io/app/compare/v6.0.1...v6.1.0

## v6.0.1 - 2026-10-13

### Security

Updates dependencies with known vulnerabilities: `maatwebsite/excel` 3.1.70, `phpoffice/phpspreadsheet` 1.30.7, `livewire/livewire` 4.4.7, `phpseclib/phpseclib` 3.0.57, `web-auth/webauthn-lib` 5.3.9 and `vue` 3.5.44, plus several patched npm packages. No configuration changes are required, a regular update (`composer install`, `npm ci`, `npm run build`) is enough.

**Full Changelog**: https://github.com/simplestats-io/app/compare/v6.0.0...v6.0.1

## v6.0.0 - 2026-10-13

First tagged release of the open source version. Self-hosted installations should use tagged releases from now on, see the updating guide: https://simplestats.io/docs/self-hosted.html#updating
