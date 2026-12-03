# SimpleStats Project Guidelines

## Overview

SimpleStats is a **server-side analytics SaaS** built specifically for Laravel applications. It provides precise insights into user origins, behaviors, and revenue attribution by tracking visitors, registrations, logins, and payments. The platform is **GDPR-compliant** and unaffected by ad blockers since all tracking occurs server-side.

### Why Server-Side Tracking?

- Ad blockers can block **30-50%** of client-side analytics data
- Server-side tracking ensures more accurate and comprehensive data collection
- Enhanced data security without relying on third-party cookies
- Full compliance with data protection regulations (GDPR)

## Architecture

### Two-Part System

1. **SimpleStats App** (this repository): The main Laravel SaaS application hosted at https://simplestats.io
   - Dashboard for viewing analytics
   - Team and project management
   - Data import functionality
   - API endpoints for receiving tracking data

2. **Laravel Client Package** (`packages/simplestats-io/laravel-client`): Composer package installed by customers
   - Located at `composer require simplestats-io/laravel-client`
   - Supports Laravel 11, 12, and 13
   - Sends tracking data to the SimpleStats API

### Tech Stack

- **Backend**: Laravel 12 (VILT Stack)
- **Frontend**: Vue 3 / Inertia.js / Tailwind CSS
- **Database**: PostgreSQL 14+
- **Queue**: Laravel Horizon for background job processing

### Database Strategy

- **SimpleStats app (SaaS)**: PostgreSQL
- **SimpleStats app (self-hosted)**: PostgreSQL
- **Client package (`packages/simplestats-io/laravel-client`)**: **DB-agnostic.** The client package is installed into the *customer's* Laravel app, whose database is unknown to us (MySQL, MariaDB, SQLite, PostgreSQL, ...). Never assume PostgreSQL when working in the client package. Anything the package touches (migrations, cache/DB-backed features, column sizes/types) must work across all Laravel-supported drivers, and code/config decisions must account for driver-specific limits (e.g. the MySQL `cache.value` column size limit for the DB cache driver). The PostgreSQL assumption applies **only** to the SimpleStats app itself, never to the client package.

### Migrations: No `down()` / No Rollbacks

- **We do not use `down()` methods.** Migrations are forward-only. Never add a `down()` method to a migration; rolling back is not part of our workflow (`migrate:rollback` is unused).

### Deployment Options

1. **SaaS** (recommended): Hosted at https://simplestats.io with automatic updates and dedicated support
2. **Self-hosted**: Free and open source (AGPL-3.0, public repo `simplestats-io/app`), full control over data and deployment
   - Runs on the fixed, unlimited `Self-Hosted` plan (`UserBase::selfHostedPlanConfig()`): no event/project limits, all features. Spark plans and `PLAN_AUTO_MAX_USERS` only apply to the SaaS.
   - SaaS-only scheduled chores (plan alarm, inactive-user cleanup) are not scheduled on self-hosted (`app/Console/Kernel.php`)
   - Setup, maintenance, and troubleshooting are the operator's responsibility
   - Requires: PHP 8.3+, Laravel 12+, PostgreSQL 14+, Node.js 21.6+

### Docker Image (Self-Hosted)

Self-hosters are pointed to the official image `ghcr.io/simplestats-io/app` (built by `.github/workflows/docker.yml` on every published release, amd64 + arm64, tags `X.Y.Z` / `X.Y` / `X` / `latest`) and the root `docker-compose.yml` (app, horizon, scheduler, postgres, redis, optional Caddy via `--profile https`). Keep these in mind:

- The image is the **self-hosted build** (`composer.json`), based on `serversideup/php` (`frankenphp-alpine` variant). The `app` container runs Laravel Octane on FrankenPHP (`CMD` in the `Dockerfile`, with the image's Caddyfile so trusted proxies, security headers and the `/up` health check keep working); horizon and scheduler override the command. Its entrypoint runs `storage:link`, `migrate --force` and `optimize` on start of the `app` container (`AUTORUN_*` env vars).
- **Never enable the view cache for self-hosted builds** (`view:cache`, plain `php artisan optimize`): it compiles every Blade file, and the SaaS-only views (Filament pages, og-image) reference components that do not exist without `composer.saas.json`, so the command fails. Use `php artisan optimize --except=views`; views compile lazily.
- `VITE_*` values are baked into the bundle at image build time (`VITE_APP_ENV=production`), runtime env cannot change them. `VITE_APP_NAME` is not an env value at all, see "Branding Is Not Configurable".
- Configuration is runtime env only (`env_file: .env` next to the compose file, template `.env.docker.example`). Nothing environment-specific belongs in the image.
- New PHP extensions, required env vars or changed processes must be reflected in `Dockerfile`, `docker-compose.yml` and `.env.docker.example`. A change that forces self-hosters to edit their compose file or `.env` is a **major** release.
- Reverse proxies are trusted via `TRUSTED_PROXIES` (`config/trustedproxy.php`, read by the framework's TrustProxies middleware). `/up` is the unauthenticated health probe, registered outside the `web` group so probes do not create sessions.

### Laravel Octane (FrankenPHP)

The app runs under Laravel Octane: the Docker image always, the SaaS on Forge (Octane daemon on FrankenPHP). PHP-FPM must keep working too (classic self-hosted setups, local Herd), so code has to be correct in both runtimes.

- **No process-wide state that outlives a request.** Octane resets the container, config, auth, session, locale and more per request (`config/octane.php` listeners), but not plain PHP state: static properties, `static` variables, globals, `date_default_timezone_set()`, `setlocale()`, `ini_set()`. If code must change such state, reset it in an Octane listener (example: `App\Listeners\ResetDefaultTimezone` on `RequestReceived`, needed because `AppHelper::ensureTeamTimezone()` sets PHP's default timezone).
- **The worker cwd is a stale release.** FrankenPHP resolves the `current` symlink of the document root once at daemon start (`resolve_root_symlink`), and deploys do not restart the daemon. `App\Listeners\ChangeToCurrentReleaseDirectory` therefore `chdir`s into `public_path()` on every request; without it subprocesses started without an explicit cwd (Browsershot for OG images) fail once the start release is pruned. Never rely on `getcwd()`, use `base_path()` / `public_path()`.
- **Singletons live as long as the worker** (up to `--max-requests`, 500). Only bind stateless services or deliberate caches as `singleton()` (`LocationService` memo is capped, `ReferrerSpamService` keeps the spam list until the worker restarts). Anything depending on the request, the user or the session must be `scoped()` (see `ConversationStore`). Never inject `Request`, the auth user or config values into a singleton's constructor.
- **Reload with `app:reload-octane`, never `octane:reload` or `octane:stop`.** `octane:reload` re-applies the whole Caddy config, requests arriving meanwhile fail with 500 or hang (measured: about 2% of requests under load per reload). `octane:stop` leaves a 1 to 2 second gap of 502s. `app:reload-octane` calls FrankenPHP's `/frankenphp/workers/restart`, which drains requests (measured: 0 failures under load, release switch included).
- **SaaS deploy:** `scripts/deploy.sh --restart-octane` runs `app:reload-octane` after activating the release. The Octane daemon must start the server with `APP_BASE_PATH=<base>/current`: without it `base_path()` is the resolved release directory, and restarted workers would boot the old release again. `app:reload-octane` reads that value from the FrankenPHP process (`/proc/<pid>/environ`, the cached config only holds resolved paths) and refuses to run when it is not the symlink. Enabling Forge's Octane toggle appends `$FORGE_PHP artisan octane:reload` to the Forge deploy script (even when the script already mentions it): remove that line again, `deploy.sh` reloads the workers.
- **Forge setup of the SaaS sites** (test, demo and prod, all on lc1, Octane ports 8000 / 8001 / 8002):
  - Site root directory `/current` (web directory `/public`), so Forge shows the Laravel panel and `$FORGE_SITE_PATH` ends in `/current`. The Forge deploy script calls `bash "$FORGE_SITE_PATH/scripts/deploy.sh" ...`.
  - Daemon: `env APP_BASE_PATH=/home/forge/<site>/current PHPRC=/etc/php/8.5/fpm/php.ini php8.5 artisan octane:start --no-interaction --port=<port> --max-requests=500`. Without `PHPRC` the FrankenPHP binary reads no `php.ini` (128M memory instead of the Forge settings). A shell check like `./frankenphp php-cli -r 'echo ini_get(...);'` without `PHPRC` therefore always shows the PHP defaults (2M upload), not what the daemon uses; prefix it with the same `PHPRC=...`.
  - PHP settings changed in Forge (upload size, memory limit, ...) reach Octane only after a restart of the daemon (Forge: Daemons, Restart): FrankenPHP reads the `php.ini` once at process start. `app:reload-octane` only restarts the workers inside that process and keeps the old values. The upload size also sets nginx `client_max_body_size`, which applies right away, so a too large upload then fails in Laravel ("The file failed to upload.") instead of with a 413.
  - Everything on the SaaS runs PHP 8.5 (FPM, CLI, Horizon, SSR, cron): the FrankenPHP binary embeds its own PHP and there is no 8.3 build. `composer.json` keeps `^8.3` with the 8.3 platform pin, CI tests 8.3, the Docker image stays on 8.3.
  - The binary is pinned: `<site>/shared/frankenphp` (v1.13.5, PHP 8.5), linked into every release by `deploy.sh`. Forge's Octane toggle and `octane:start` without a binary download the latest release (v1.14 ships PHP 8.6, Laravel 12 workers fail to boot), so relink after enabling the toggle.
  - nginx (`location @octane`): `X-Forwarded-Proto` / `X-Forwarded-Port` headers plus `TRUSTED_PROXIES=127.0.0.1` in `.env`, otherwise Laravel sees plain HTTP and forms post to `http://`. Proxy buffers of 32k for the large Vite `Link` headers. `error_page 502 = @fpm` with a `location @fpm` (fastcgi to `php8.5-fpm.sock`, `$realpath_root/index.php`) serves requests through PHP-FPM while the daemon restarts. Only 502: a 504 means Octane already ran the request. Enabling the Forge Octane toggle rewrites the nginx config without these parts.
  - Restarting the daemon (command change, PHP or binary update) closes the port for 1 to 3 seconds; the FPM fallback covers it. Deploys never restart the daemon.
- `public/frankenphp-worker.php` is committed (Octane stub), so the image and every release contain it.

### Open Source Repo: Self-Hosted Is the Default Build

The repo is public. Its default build is the self-hosted one, the SaaS is the special case:

- `composer.json` / `composer.lock`: **self-hosted** (default, what contributors and self-hosters install with a plain `composer install`).
- `composer.saas.json` / `composer.saas.lock`: **SaaS** (adds Spark, Filament, og-image, blog/landing/translation tooling, path repos for the client packages). Locally always run Composer through `scripts/composer-saas.sh` (wraps `COMPOSER=composer.saas.json composer ...`, defaults to `install`); a plain `composer install` would swap the local `vendor/` to the self-hosted build. `scripts/deploy.sh` sets the same env var.
- `APP_TYPE` defaults to self-hosted; only `APP_TYPE=saas` enables SaaS code paths.
- External contributions require the signed CLA (`CLA.md`, `.github/workflows/cla.yml`). It is what allows combining contributed AGPL code with proprietary Spark in the SaaS. Never merge an external PR without a signed CLA.
- Issues in the public `simplestats-io/app` repo are visible to everyone (GitHub has no private issues in public repos), so they are reserved for external bug reports and feature requests. Internal ideas, roadmap items and maintainer-only tasks live as issues in the **private repo `simplestats-io/internal`** (all pre-launch issues were transferred there on 2026-10-13 and got new numbers; old `#123` references in commit messages do not match the `internal` numbers, but the old `github.com/simplestats-io/app/issues/123` URLs redirect to the transferred issue for maintainers). Never put customer names, domains, dashboard screenshots or other internal details into public issues, PRs or commit messages. Internal notes stay in `notes/` (gitignored).
- **New issues in `simplestats-io/internal` go onto the Kanban board:** add them to the org project "SimpleStats" (number 1) with status **Backlog** and assign the maintainer who asked for it (`--assignee @me`), unless they say otherwise or work on the issue starts right away (then status In Progress). Otherwise the issue does not show up on the board.
  ```bash
  url=$(gh issue create -R simplestats-io/internal --title "..." --body-file body.md --assignee @me --project SimpleStats)
  item=$(gh project item-list 1 --owner simplestats-io --format json --limit 500 --jq ".items[] | select(.content.url == \"$url\") | .id")
  gh project item-edit --project-id PVT_kwDOCWrhT84AcEuv --id "$item" --field-id PVTSSF_lADOCWrhT84AcEuvzgSHakE --single-select-option-id 39a85e23 # Backlog (In Progress: 47fc9ee4)
  ```
- **`notes/` is its own git repository**, a checkout of the private `simplestats-io/internal` repo nested inside the app working tree (not a submodule, so the private URL never appears in the public repo). Commit and push notes from inside `notes/` (`git -C notes ...`), never from the app repo, and only after the maintainer's go-ahead like any other commit. On a fresh clone of the app, restore it with `git clone git@github.com:simplestats-io/internal.git notes`.

### Keep `composer.json` and `composer.saas.json` in Sync

The two manifests are maintained by hand, neither is generated from the other. Whenever one changes, decide explicitly and mirror where needed:

- **New package for a shared feature** (available self-hosted, e.g. `laravel/ai` + `laravel/mcp` for the AI assistant): add it to both files with the same version constraint.
- **New saas-only package** (e.g. Spark, Filament, og-image, blog/landing/translation tooling): add it to `composer.saas.json` only, and guard every call site behind `config('app.app_type') === 'saas'` (see `AppServiceProvider`, `app/Models/User.php`).
- **Version bumps of shared packages** (especially security fixes): bump in both files.
- **Exception `simplestats-io/php-client`:** used in both builds, but `composer.json` requires the tagged `^1.1` from Packagist while `composer.saas.json` requires `dev-main` from the path repository (see "Shared and Mirrored Surface Between Backend and Clients"). Its versions differ between the two locks on purpose; bump the `composer.json` constraint when A needs a newer C feature.
- **PHP requirement or `config.platform` changes**: mirror them (both are on `php: ^8.3` + platform pin `8.3.32` since `laravel/ai` requires `^8.3`). Also update the requirements lists in `README.md`, `docs/self-hosted.md`, and this file.
- After editing, regenerate the lock that does not belong to your local `vendor/` with `--no-install`, e.g. `composer update <packages> --with-all-dependencies --no-install --no-scripts` for the self-hosted lock while working on the SaaS vendor. Verify the resolved versions of shared packages match between `composer.lock` and `composer.saas.lock`.

### CI, Code Quality and Releases

GitHub Actions run on every push to `main` and every PR: `tests.yml` (Pest incl. the `Arch` suite, PostgreSQL service) and `static-analysis.yml` (Pint, Larastan, Rector dry-run). Locally the same checks are `composer check` and `composer test`; `composer lint` / `composer refactor` apply the fixes.

- **`composer test` runs Pest in parallel** (`pest --parallel --compact`, one `simplestats_test_N` database per process). Use it (or `vendor/bin/pest --parallel --compact`) for the full suite instead of `php artisan test`, which runs serially. Single files or filters may run serially.
- **Tests never make real HTTP requests:** `tests/TestCase.php` calls `Http::preventStrayRequests()` and stubs the always-present calls: the app's own client tracking (it tracks itself via `simplestats-client.api_url`), Paddle `customers` (Spark creates a customer on every user insert; `Cashier::fake()` alone fakes no HTTP) and `pricing-preview`. Inertia SSR is off in `phpunit.xml.dist`. A test that needs another external API must `Http::fake()` it.
- **CI installs the self-hosted build (`composer.json`)**, never the SaaS one: no Spark credentials needed and fork PRs work. Every test that needs saas-only packages or code paths must call `$this->skipUnlessSaas()` (in `beforeEach` for whole files). Locally (`APP_TYPE=saas`) these tests still run.
- **Larastan** runs on level 6 with `phpstan-baseline.neon`. The baseline must be generated on the self-hosted build (otherwise its "class not found" entries are missing and CI fails): a temporary checkout with a plain `composer install`, then `composer types:generate-baseline`. Files that declare classes on top of saas-only packages are listed under `excludePaths.analyse` in `phpstan.neon`. `tests/` is not analysed until Pest 5 makes `pestphp/pest-plugin-phpstan` available.
- **Rector** runs with prepared sets plus rector-laravel. `CarbonToDateFacadeRector` and `IssetOnPropertyObjectToPropertyExistsRector` are skipped on purpose (semantic changes). Run Rector before Pint; Rector sometimes needs a second pass.
- **Arch tests** (`tests/ArchTest.php`) encode project conventions (no private controller helpers, no mutable Carbon, enums/concerns/requests shapes, Pest php/security presets). Existing violations are listed via `->ignoring()`; do not add new ones.
- **Dependabot** only updates GitHub Actions and npm. Composer updates stay manual because both manifests must be bumped together. Dependabot alerts only cover `composer.lock`, never `composer.saas.lock` (production), so `security-audit.yml` runs `composer audit --locked` on both locks weekly (no install, no Spark credentials needed). Locally: `composer audit --locked` and `COMPOSER=composer.saas.json composer audit --locked`.
- **Releases:** the SaaS is deployed from `main`, but only manually: the maintainer triggers every production deploy personally in Forge (auto-deploy is intentionally off), so a push to `main` is not live yet. Never deploy on your own initiative; only when the maintainer explicitly asks (`forge deploy simplestats.io`, after CI is green). Self-hosters use tags. Create a GitHub release (`gh release create vX.Y.Z --generate-notes`), `update-changelog.yml` then writes the notes into `CHANGELOG.md` on `main` (never edit it by hand). SemVer: **major** = self-hosters must act (new required env var, raised PHP/PostgreSQL requirement, breaking config), **minor** = features and migrations, **patch** = fixes. Breaking steps go into the release notes.
- **Release notes must be complete when the release is published.** Two pitfalls, both hit with v6.1.1:
  - `--generate-notes` builds the notes from merged **PRs** only. Commits pushed directly to `main` do not show up, so a release without PRs gets nothing but the "Full Changelog" link. Write the notes yourself and pass them with `--notes` / `--notes-file` (`gh` prepends them to the generated part), e.g. `gh release create vX.Y.Z --generate-notes --notes-file notes.md`. Group by `## Security` / `## Upgrade notes` / `## Added` / `## Fixed`, and never put customer names or exploit details into them (public repo).
  - `update-changelog.yml` only runs on `release: released`, i.e. once at publish time. Editing the notes afterwards (`gh release edit`) updates the GitHub release but **not** `CHANGELOG.md`. To review first, create the release with `--draft`, check it, then publish with `gh release edit vX.Y.Z --draft=false`.
  - The workflow pushes an "Update CHANGELOG" commit to `main` right after publishing, so run `git pull` before the next local commit.
  - **Only the workflow writes `CHANGELOG.md`**, in this repo and in every package repo. PRs and commits never add or edit entries (no "Unreleased" or next-version block): the workflow would add the release notes a second time. What belongs into a release goes into the PR description; the release notes are written from it at release time. Remove a hand-written entry before releasing and reuse its text as the notes.
- **Production runs the client packages from their `main` branch:** `composer.saas.json` requires `simplestats-io/laravel-client` and `simplestats-io/php-client` as `dev-main` through path repositories, and `scripts/deploy.sh` runs `git pull` in both shared package checkouts on every deploy (and reloads FPM when one changed). So every app deploy picks up whatever is on the packages' `main` at that moment, no Composer update needed. A package change pushed after the last app deploy is not live until the next one. Order therefore: push the packages first (php-client before laravel-client), then deploy the app. A change of `composer.saas.json` dependencies of a package (e.g. a new requirement of laravel-client) still needs `scripts/composer-saas.sh update` and a committed `composer.saas.lock`.
- On the server `storage` is a symlink to the shared folder. `scripts/deploy.sh` hides it with `skip-worktree` so `git status` in a release stays clean, which also means git does not show manual changes inside it.
- **Release cadence (self-hosted):** self-hosters only get what is tagged, so untagged work silently never reaches them. Every production deploy is tagged right away: push to `main` → CI green → Forge deploy → GitHub release. Deploy and tag happen together on purpose, a release postponed to "later" gets forgotten.
  - Exception: a deploy whose changes only affect the SaaS (e.g. Filament admin features, saas-only scheduled commands) gets no tag of its own, since self-hosters would miss nothing. The next release then picks its version from **everything since the last tag**, so a skipped SaaS-only migration still makes it at least **minor** and belongs in its release notes. Check it before every release: `git diff --name-only $(git describe --tags --abbrev=0)..HEAD -- database/migrations` lists every migration since the last tag.
  - Pick the version from what the deploy contains: **patch** for fixes (security fixes are mentioned in the release notes), **minor** for features or migrations, **major** when self-hosters must act.
  - When finishing a feature, a fix with user impact, or a migration, say which version bump the next deploy needs (patch, minor or major). Deploy and tag only when the maintainer asks for it.
- **New public pages need an indexing request:** after a deploy that adds a new public URL (landing page, blog post, docs page), remind the maintainer to request indexing for each new URL in Google Search Console (URL Inspection, "Request Indexing"), listing the exact production URLs. The sitemap covers discovery, but a manual request gets new pages indexed within hours instead of days. Not needed for changes to existing pages; Google limits manual requests to about 10 per day per property.

## Laravel Boost

This project uses **Laravel Boost**, an MCP server that auto-generates `CLAUDE.md` from the files in `.ai/guidelines/`.

- **Never edit `CLAUDE.md` directly** — it is auto-generated and will be overwritten.
- All project guidelines must be added/edited in `.ai/guidelines/` (e.g., `.ai/guidelines/project_guidelines.md`).
- Laravel Boost provides MCP tools for database queries, Artisan commands, documentation search, tinker, and more — use them.

## Skills

Domain-specific skills are available in `.claude/skills/` and should be activated when working in their domain:

- **`pest-testing`** — Activate when writing or debugging tests, adding assertions, or working with Pest.
- **`inertia-vue-development`** — Activate when creating/editing Vue pages, forms, or navigation with Inertia.
- **`tailwindcss-development`** — Activate when adding or modifying styles, working with Tailwind CSS utilities.

## Performance is Critical

The app must handle **hundreds of thousands of requests** and store massive amounts of data efficiently.

### Performance Guidelines

- Optimize all database queries - use indexes appropriately
- Use eager loading to prevent N+1 queries
- Leverage Laravel's queue system for heavy operations
- Use database-level aggregations where possible
- Cache frequently accessed data appropriately
- ~~Consider read replicas for high-traffic scenarios~~

## Data Model Concepts

### Entities Tracked

1. **Visitors**: Unique visitors identified by a GDPR-compliant hash (IP + User-Agent + daily salt)
2. **Users**: Registered users (linked to customer's User model)
3. **Logins**: User authentication events
4. **Payments**: Financial transactions with gross/net amounts in cents
5. **Page Views**: Pages opened by tracked visitors, counted per visitor-day and per page (see "Page Views" below)

### Flexible Tracking Configuration

Clients choose their tracking combination during registration. Not all apps need every feature:

| Tracking Type | Description |
|---------------|-------------|
| **Visitors** | Track anonymous visitors with UTMs, location, devices, etc. |
| **Registrations** | Track user signups and logins, including timestamps |
| **Payments** | Track revenue and link it back to visitors or registrations |
| **Subscriptions** | Track subscriptions (MRR/ARR). Requires Registrations + Payments. |

Common combinations:
- **Visitors only**: Landing pages, content sites
- **Visitors + Registrations**: Apps without payments
- **Visitors + Payments**: E-commerce without user accounts (guest checkout)
- **Visitors + Registrations + Payments**: SaaS with one-time payments / lifetime deals
- **All four (+ Subscriptions)**: Subscription SaaS

This is stored as a bitmask per project (`USAGE_*` on the `Project` model).

The **Subscriptions** bit (`Project::USAGE_SUBSCRIPTION`) is an explicit per-project *intent*, not inferred from whether a subscription payment already arrived. It gates all MRR/ARR surfaces (dashboard MRR chart, the Subscriptions area at route `recurring-revenue`, the nav link via `Team::tracksRecurring()` / shared `teamTracksRecurring` prop) so a subscription project shows an empty MRR line from day one instead of the chart silently appearing only after the first recurring payment. It implies Registrations + Payments (enforced in `ProjectRequest`), so checking the single bit is sufficient. The bit reuses value `8` from the retired "events" bit, which the `2026_06_11` migration cleared from all rows.

### Project Flags (business-model properties, separate from `usage`)

`projects` carries a **second** `smallInteger` bitmask, `flags` (default `0`), kept deliberately separate from `usage`. The distinction is semantic: `usage` answers *what is tracked* (Visitors/Registrations/Payments/Subscriptions, nouns for data kinds), while `flags` answers *what the project's business model is like* (properties). Keeping them apart means a property never collides with a tracking bit and the form UI can present them as distinct sections.

Both bitmasks live on the **`Project` model** (not in `StatsService`) and follow one consistent naming convention keyed off the column name (`usage` / `flags`, no "tracking" prefix): the usage bits as `Project::USAGE_*` + `Project::getUsages()` + `Project::getUsageBitsCount()` + `Project::hasUsages()`, and the flags as `Project::FLAG_*` + `Project::getFlags()` + `Project::getFlagBitsCount()` + `Project::hasFlags()`. Each `get*()` returns UI metadata (shape `['key' => ['bit', 'name', 'descr']]`). They are project configuration (columns on `projects`), not stats-aggregation logic, so the model is their home; `StatsService` keeps only stats/aggregation helpers.

The first flag is **`FLAG_PAID_ONLY`** (key `paid_only`, label "Paid users only"). It is an explicit per-project intent (never inferred from data) declaring that every registered user is a paying customer (subscription-only SaaS or a paid paywall, no free plan / no unpaid trial). Note the positive framing: the toggle the user enables states what *is* true, rather than a "no free tier" negation. When set, the "X" vs "paying X" KPI pairs collapse to identical values, so the redundant paying-variants are hidden from the dashboard and the metric detail menu: ARPPU (`lt_arppu`), Paying Users (`lt_pu`), DAPU (`pd_dapu`), NAPU (`pd_napu`), Reg-to-Pay (`lt_reg2pu`). ARPU↔ARPS and Subscribers↔Paying-Users are intentionally **kept** (their gap is meaningful: average lifetime, and the churned-customer segment). Hiding works via `hideWhenPaidOnly: true` on the KPI defs plus a `kpiVisible` clause in `useChartDefinitions.js`, driven by the `useProjectFlags` composable. The flag implies Registrations + Payments (enforced in `ProjectRequest`, same pattern as the Subscription bit), and the project-properties form section ("How does your project work?") is only shown when both are tracked.

The prop names mirror this too: `commonProps()` shares the `usageBits` / `flagBits` maps (`{key => bit}`) for the dashboard, and the project/setup controllers pass the full metadata as `usages` / `flags`. One difference: the **"All Projects"** pseudo-filter merges `flags` with bitwise **AND** (not OR like `usage`), so a property applies to the aggregate view only when *every* project has it.

The form UI lives under `resources/js/Components/Project/` and is layered: `FlagsSelector.vue` (the card/radio picker over the metadata) and `UsageSelector.vue` are the low-level pickers, each wrapped by a field component — `FlagsField.vue` / `UsageField.vue` — that bundles the label, the shared sub-text, the picker, and `InputError`. The field components centralize those texts in one place and carry a `stacked` prop for the Setup (`FullscreenCard`) layout vs. the `FormSection` grid, so Create/Edit/Setup all reuse the same wrapper. `FlagsField` also owns its own visibility rule (only shown when Registrations + Payments are tracked). The matching composables are `useUsage` / `useFlags`.

### Tracking Codes (UTM Parameters)

The client package tracks these dimensions:
- `source`: utm_source, ref
- `medium`: utm_medium, adGroup, adGroupId
- `campaign`: utm_campaign
- `term`: utm_term
- `content`: utm_content

The `tracking_codes` config is the source of truth for the `utm_*`/source params only. The `referer` is the real document referrer and is handled separately by `CheckTracking::getReferer()`: it comes from the HTTP `Referer` header (or an explicitly forwarded `document.referrer` via the `document_referer` param / `X-Document-Referer` header for headless/SPA setups). URL query params like `?referer=`/`?referrer=` are not tracked at all. `ref` stays a `source` alias because it is often a campaign tag (e.g. `?ref=newsletter`); the app backend still maps a domain-like `source` (one containing a dot) to a referer for backwards compatibility with older clients. Neither the client nor the backend ever records the app's own domain as a source or referer.

Payments are **always** associated with the user's registration tracking codes for campaign ROI analysis.

## API Design

### Base URL

`https://simplestats.io/api/v1/`

### Rate Limits

Rate limits are defined per plan in `config/spark.php` under `ApiRateLimit`:

| Plan       | Rate Limit |
|------------|------------|
| Free       | 200/min    |
| Starter    | 500/min    |
| Plus       | 1,000/min  |
| Business   | 2,500/min  |
| Scale      | 3,000/min  |
| Premium    | 3,500/min  |
| Ultimate   | 4,000/min  |
| Enterprise | 5,000/min  |

### Endpoints

| Method | Endpoint | Purpose |
|--------|----------|---------|
| POST | `/stats-visitor` | Track unique visitor |
| POST | `/stats-user` | Track new registration |
| POST | `/stats-login` | Track login event |
| POST | `/stats-payment` | Track payment (amounts in cents) |
| POST | `/stats-views` | Track a batch of page views (own rate limiter, not counted as events) |
| POST | `/stats-hit` | Track one raw page request of an edge function (visitor + page view, the backend decides what counts; page view rate limiter) |

### Important API Rules

- All amounts (gross, net) must be in **cents** (e.g., $1 = 100)
- Currency must be **ISO-4217** format (EUR, USD, GBP)
- Time format: `Y-m-d H:i:s P`
- IP and User-Agent are used for geo/device detection but **not stored**

## Client Package Architecture

Located in `packages/simplestats-io/laravel-client/`:

### Key Components

- **SimplestatsClientServiceProvider**: Registers middleware, observers, and event listeners
- **CheckTracking Middleware**: Captures visitor data on first GET request
- **UserObserver**: Tracks user registrations
- **PaymentObserver**: Tracks payments
- **UserLoginListener**: Tracks login events
- **SendApiRequest Job**: Queued API calls with retry logic

### SimplestatsClient Stays Orchestrator-Only

`SimplestatsClient` must remain a thin orchestrator: it builds payloads, fires events, and dispatches the queued API calls. Any non-trivial logic (e.g. invoking the customer's custom properties resolvers) belongs in small dedicated service classes under `src/Services/` (see `CustomPropertiesResolver`).

### Keep Client Config in Sync (Three Places)

Whenever the client package config changes (a new key, a changed default, an updated comment block), the same change must be applied in **all three** of these places, they are not generated from one another:

1. `packages/simplestats-io/laravel-client/config/simplestats-client.php` (the actual published config)
2. `packages/simplestats-io/laravel-client/README.md` (the config block in the README)
3. `docs/installation.md` (the full config listing under "Configuration")

Keep the comment blocks and defaults identical across all three so customers see the same thing wherever they look.

### Contracts for Customer Implementation

- `TrackablePerson`: Basic user tracking
- `TrackablePersonWithCondition`: Conditional user tracking (e.g., after email verification)
- `TrackablePayment`: Basic payment tracking
- `TrackablePaymentWithCondition`: Conditional payment tracking (e.g., after status = completed)
- `ResolvesUserCustomProperties` / `ResolvesVisitorCustomProperties`: Custom properties resolvers, registered in the `custom_properties_resolvers` config. Resolver failures must never break the host app (report + skip), a misconfigured resolver class (missing contract) is treated the same way.

### Visitor Hash

```php
// Hash = hash(User-Agent + IP + daily_salt)
// Stored in session: session('simplestats.visitor_hash')
```

### Shared and Mirrored Surface Between Backend and Clients

Three codebases implement the same tracking rules:

- **(A) backend**: the SimpleStats app (`app/`), Laravel 12, PostgreSQL only.
- **(B) laravel-client**: `packages/simplestats-io/laravel-client/`, runs inside customer apps, must stay DB-agnostic, lightweight, and Laravel-version-spanning.
- **(C) php-client**: `packages/simplestats-io/php-client/`, framework-agnostic plain PHP (no Laravel), only guzzle and `matomo/device-detector` as dependencies.

**Shared rules live in C (decision, 2026-12, phase 1):** the pure-PHP rules that A and B used to copy by hand are small static classes in `SimpleStatsIo\PhpClient\Rules` (string/array inputs, no framework types), and A and B depend on C. Never create a separate shared package for this, and never add a further dependency to C: it is installed by customers too (`matomo/device-detector` is the deliberate exception for the bot rule, phase 2). Each side keeps its own adapter for what legitimately differs (where "own domain" comes from, B's `Request`/`Response`, A's `Str::limit(..., 252)`, B's Inertia/Livewire/Turbo/htmx/`except` logic, A's datacenter-IP filter), the adapter only calls the rule. Change a rule only in C, with a test there.

| Rule (in C) | A adapter | B adapter | Notes |
|-------------|-----------|-----------|-------|
| `VisitorHash::make()` (load-bearing) | `AppHelper::createVisitorHash()` | `SimplestatsClient::createVisitorHash()` | `substr(hash('sha256', ip.userAgent.day.salt), 0, 32)`, salt is `config('app.key')`. A regenerates it as a server-side fallback when a client omits it, so any change splits visitors. A fixed expected hash is tested in C, A and B. C's public `VisitorHashGenerator` delegates to it. |
| `Host::extract()` / `Host::isOwn()` | `HasStatsTracking::isOwnProjectDomain()`, `StatsHitService` | `CheckTracking::extractHost()` / `isOwnDomain()` | Bare lowercased host without leading `www.`, exact compare (subdomains are no own domain). The own domains are resolved per side: project domain (A), `app.url` + `own_domains` (B), `appUrl` argument (C). |
| `PagePath::normalize()` | `PagePathHelper::normalize()` | `Services\PagePath::normalize()` | Strip one trailing slash except `/`, **keep case**, null for non-page file extensions. Query, fragment, leading-slash check and length are the caller's: B strips query and fragment, requires a leading slash and cuts at 255, A cuts at 252 plus "..." where it stores. |
| `PageView` (`qualifies()`, `isSpeculative()`, `isDocumentRequest()`, `hasInconsistentBrowserHeaders()`, `isPageResponse()`, `isSuccessfulStatus()`, `isHtml()`) | `StatsHitService` (`POST /stats-hit`) | `PageViewQualifier`, `CheckTracking::isPrefetchRequest()` / `hasInconsistentBrowserHeaders()` | Headers as an array with lowercase names (string or list values, Symfony `HeaderBag::all()` works as is). B adds Precognition, the framework headers, `Content-Disposition: attachment` and `except`/auth routes on top, and keeps counting every 304 (A only a 304 without or with an HTML content type). A has no per-visitor state: every hit sends the visitor again and the first stored one wins, so with several `ingest` workers a fast second hit can win over the landing hit and its referrer and campaign are lost (B prevents this with its tracking storage). |
| `TrackingCodes::DEFAULTS` / `resolve()` | `StatsHitService` | (not used) | Default aliases `source: utm_source, ref`, `medium: utm_medium, adGroup, adGroupId`, `campaign`, `term`, `content`; the first non-empty scalar wins. B keeps them configurable via `tracking_codes` (default in its config file, see "Keep Client Config in Sync (Three Places)"), so a change of the defaults must be mirrored there. |
| `SubscriptionInterval` enum (`months()`, `fromBillingCycle()`) | `App\Enums\SubscriptionInterval::months()` | `Enums\SubscriptionInterval::months()` / `fromBillingCycle()` | A and B keep their own enum class (A: `UsefulEnums`, `Rule::enum`, casts; B: customers type against it), both delegate to C. The values `month`/`quarter`/`year` are the wire format A validates. |
| `Bot::isBot($userAgent, $cache)` (phase 2) | `BotDetectionService::isBot()` | `CheckTracking::isBot()` | device-detector parse with `discardBotInformation()`, then bot, the `headless` token (case-insensitive) or "neither browser nor mobile app" count as bot, an empty user agent too. C requires `matomo/device-detector: ^6.5` (A and B require `^6.0` themselves; the client's verdict now depends on the customer's locked detector version, so C sets a recent floor). The device-detector cache stays per side and is passed in: A's `app/Cache/DeviceDetectorCache` (app default store), B's `src/Cache/DeviceDetectorCache` (store `file`, changeable only through its constructor or a subclass, the customer's often-`database` default overflows on the 1.7 MB regex blob). The two adapters stay separate because they target different stores and a shared one in C would need Laravel or PSR-16. A keeps its per-UA result cache, keyed on `Bot::fingerprint()` (detector version plus a hash of `Rules/Bot.php`, so any change invalidates it without a version to raise by hand) and its datacenter-IP filter; B keeps `isBot()` protected and overridable and adds its request-header check (`hasInconsistentBrowserHeaders()`). C's own `trackVisitor()` skips bot user agents (fail-open; by default C's own `Cache\FileCache` keeps the parsed rules as `var_export` files per detector version in a per-user temp directory with mode 0700, read only when directory and file belong to the process user, so PHP-FPM does not parse the YAML in every request; `bot_detection_cache` replaces it). A major update of device-detector needs a C release, a B release (B requires the detector itself for its cache adapter) and both A manifests widened together. |

**Releases:** order is always C first, then B, then A. B requires `simplestats-io/php-client: ^1.1`, so a C patch or minor reaches B's customers through their next `composer update` without a B release, and a C major needs a B release that widens the constraint. A behavior change of a shared rule that changes stored data for valid input (e.g. the hash, the page path, a header rule) counts as **major** for C, even if the code change is small, because B's customers would pick it up silently. Fixes for broken or exotic input (invalid URLs, array query values, non-ASCII case) stay minor or patch and are named in the release notes. A's self-hosted `composer.json` requires the same `^1.1` from Packagist, so `composer.lock` can only pick up a C change after it is tagged.

**Local and production setup:** `composer.saas.json` requires `simplestats-io/php-client` as `dev-main` through a path repository (symlink, like laravel-client); C's `composer.json` carries the branch alias `dev-main` → `1.x-dev`, which is what lets the symlinked checkout satisfy B's `^1.1`. Raise the alias with every major of C. B's own `composer.json` never gets a path repository (published package, its CI installs from Packagist); for local work in B use a temporary manifest via `COMPOSER=...`. On the server `scripts/deploy.sh` pulls both checkouts in `shared/packages/simplestats-io/` (laravel-client and php-client) before every deploy, so both must exist there as git clones (the script stops with a hint when one is missing).

**Deploy window of the shared checkouts:** `deploy.sh` pulls the checkouts in `shared/packages` before the new release is built, while the live release still runs with its old `vendor/` autoload, and every release's `vendor/simplestats-io/*` symlinks point at those same checkouts. A pulled B (or C) that needs a class the live release's autoload does not know fails in the live release (FPM, Octane workers, Horizon) until the new release is active. So when B starts to need something new from C, deploy A with the new C first and push B's `main` only afterwards (the next deploy then pulls B into a release whose autoload already knows C). For the same reason a rollback to a release older than the current shared checkouts can break; roll the checkouts back with it.

**Still duplicated (phase 2, keep in sync by hand, change all listed sides in the same PR):**

| Concern | A (backend) | B (laravel-client) | C (php-client) | Sync obligation |
|---------|-------------|--------------------|--------------------|-----------------|
| **Time format** (implicit contract) | `date_format:Y-m-d H:i:s P` rule + `->tz('UTC')` in `BaseStatsValidator` | `SimplestatsClient::TIME_FORMAT` + `->tz('UTC')` | same `TIME_FORMAT` | Clients emit UTC in `Y-m-d H:i:s P`; A hard-validates that literal. No comment ties them, the most fragile link. |
| **IP resolution / CIDR** | – (receives `ip` in payload) | `CheckTracking::resolveIp/normalizeIp/isPublicIp/ipInCidrRange` | `TrackingData::resolveIp/isPublicIp` | B is a superset of C (header priority `CF-Connecting-IP → True-Client-IP → X-Forwarded-For → X-Real-IP`, first public IP). The `FILTER_FLAG_NO_PRIV_RANGE \| FILTER_FLAG_NO_RES_RANGE` idiom also recurs in A. |
| **Payload key contract** | `HasStatsTrackingValidation` + `Stats*Validator` | `SimplestatsClient::trackVisitor/trackUser/…` | client payloads | Field names (`visitor_hash`, `track_source`, `page_entry`, …) are an unversioned wire contract across the API boundary. |
| **Page view batch** (`POST /stats-views`) | `StatsViewRequest` + `StatsViewItemsSanitizer` | `src/Services/PageViewBuffer.php` + `src/Jobs/SendPageViews.php` | – | `{batch_id, views: [{h, t, n, p}], meta.mode}`. **`t` is a second time format: Unix seconds (UTC, minute bucket)**, not `Y-m-d H:i:s P`. `batch_id` is generated once when the batch is sealed and reused on every retry; A keeps the markers 72 h, so B's retry ladder must stay below that (about 22 h today). Response `pause` (seconds) makes B stop sending. |
| **Skip hints** (`skip` in the `/stats-visitor` response) | `StatsVisitorController` + `ReferrerSpamService::matchedDomain()` / `SKIP_TTL` | `src/Services/SkipRules.php` (+ `SendApiRequest::succeeded()`, `CheckTracking::isSkippedReferer()`) | – | `{"skip": [{type, value, ttl}]}`. For `referer` A sends the matched list domain (lowercase), B checks its referer host and all parent domains against it. B ignores unknown `type`s (only `referer` today), caps the ttl at 7 days and stores in the `file` store, so the hint only helps where web and queue share a filesystem (not on multi-server or Vapor setups; fail-open, it just saves nothing there). A skipped visitor is marked in the tracking storage without an anchor, so it stays untracked without page views. New types need only A, but a type B should act on needs a B release. |
| **tracking_codes config** | `config/simplestats-client.php` (app's own dogfood copy) | `config/simplestats-client.php` (package default) | `Rules\TrackingCodes::DEFAULTS` | See also "Keep Client Config in Sync (Three Places)". |

**Known current drifts (fix opportunistically, don't let them grow):**
- **tracking_codes `source`:** the app copy still lists `['utm_source', 'ref', 'referer', 'referrer']`; the package (correct current design) is `['utm_source', 'ref']` (URL `?referer=` params are intentionally no longer tracked). The app dogfood copy is stale.

**(D) client for Laravel Rust** (`packages/simplestats-io/laravel-rust-client`, repo `simplestats-io/laravel-rust-client`, crate `simplestats-laravel-rust-client`, lib `simplestats`, MIT): the client for apps on Laravel's Rust framework (`laravel-rust` 0.1.x, beta). Rust cannot depend on C, so D **ports** C's rules to `src/rules/` (visitor hash, host, page path, page view, tracking codes, subscription interval, bot) with C's fixed test vectors. A change of a rule in C must be mirrored in D in the same release cycle, and the fixed visitor hash test must pass on both sides. D mirrors B's behaviour; intended deviations (no login event in the framework, so session logins are detected by middleware; page views buffered in the web process and flushed per minute via `ticks()`; UTC days; trusted proxies required for `X-Forwarded-For`; Matomo-like bot detection only behind the opt-in feature `bot-detection` because `ua-detector` is LGPL-3.0, default is a built-in heuristic) are listed in its README and `ARCHITECTURE.md`. A payload or wire change in A/B must be checked against D too. Test apps: `~/Code/simplestats-rust-inertia` (port 8180) and `~/Code/simplestats-rust-jinja` (port 8181), both include D via a `packages/` symlink and a Cargo path dependency. D is released independently (crates.io), order C, then B and D, then A.

**(E) client for Laravel Go** (`packages/simplestats-io/laravel-go-client`, repo `simplestats-io/laravel-go-client`, module `github.com/simplestats-io/laravel-go-client`, package `simplestats`, MIT): the client for apps on Laravel's Go framework (`go.laravel.com` 0.1.x, beta). Go cannot depend on C either, so E **ports** C's rules to `internal/rules` with C's fixed test vectors, under the same obligation as D: a rule change in C is mirrored in D and E in the same release cycle, and the fixed visitor hash test passes on every side. E mirrors B and D; intended deviations (no login event in the framework, so session logins are detected by middleware; routes behind the auth middleware are excluded from page views via the route's middleware list; page views buffered in the server process and flushed per minute by a tick and on shutdown; UTC days; trusted proxies via `m.Proxies`; bot detection is a built-in heuristic plus the `simplestats.DetectBots` hook; options are passed to `simplestats.New(...)` instead of a config file) are listed in its README and `ARCHITECTURE.md`. A payload or wire change in A/B must be checked against E too. Test apps: `~/Code/simplestats-go-inertia` and `~/Code/simplestats-go-views` (Herd: `http://simplestats-go-inertia.test`, `http://simplestats-go-views.test`), both include E via a `packages/` symlink plus a `replace` in `go.mod`. E is released via git tags only (the Go module proxy serves them, no registry upload): tags are immutable once the proxy has read them, a bad version is withdrawn with a `retract` directive in a new release, and a breaking change needs a new major import path (`/v2`). Release order C, then B, D and E, then A.

## Page Views

Since laravel-client v6 the client reports every qualified page view (including the visitor's first one, the visitor event is no view) as one small queue job; a long-running worker buffers them in RAM and sends one batch per minute. Page views are **on by default** in the client (always off on `sync`/`deferred`/`background` queues; the only option is `page_views.enabled`, everything else is opinionated and hard-coded) and **do not count as events** against the plan quota.

Backend design (keep these properties when touching it):

- **Storage:** `stats_visitor_views` (one row per visitor-day: total `views`, `last_viewed_at`) and `stats_visitor_pages` (visitor x page) plus the team-scoped lookup `stats_pages`. Both carry copies of `team_id`/`project_id`/`time` from `stats_visitors` (written via `INSERT ... SELECT`, never from PHP) so queries can range-scan and hash join them. No click order, no per-click timestamps.
- **Ingest** (`StatsViewIngestService`): query builder only, never Eloquent (a `StatsVisitor` update would fire the observer and wipe the cache). The batch marker (`stats_view_batches`) and the upserts share one transaction, so a retry is either fully counted or not at all. Hashes not yet known go to `stats_views_pending` and are retried after 2, 15 and 90 minutes (`ResolvePendingStatsViews`), then dropped. Hard cap 500 views per visitor-day.
- **Cache:** `pd_view`, `pd_viewer`, `pd_bounce` are additive and belong to exactly one bucket (the visitor's arrival), so `StatsIncrementService::handleViews()` increments them in closed buckets too instead of invalidating. It runs **after** the commit (no long-held row locks). A retry that finds the marker without `cache_applied_at` drops the visitors' buckets instead. A cached row without `pd_view` counts as a miss in `getAggregatedData()` (lazy refill, no flush on deploy). `app:refresh-page-view-aggregations` drops yesterday's buckets nightly to heal the lazy-fill/increment race.
- **Visibility:** no usage bit. `Project::hasRecentPageViews()` / `Team::hasRecentPageViews()` (views in the last 30 days via `page_views_seen_at`) gate the views join in the grouped builders, the dashboard prop `pageViews` and the MCP keys. `page_views_since` tells "not tracked yet" from 0.
- **Top Pages** (`StatsTopPagesSqlBuilder`, `StatsService::TOP_PAGES_TYPE`) is deliberately **not** in `StatsService::$statsTypes` (that list feeds API, MCP, reports and ingest lookups); it is whitelisted explicitly where offered (dashboard, Query API grouped, MCP breakdown).
- Ratios (`vpv`, `bounce_rate`) always divide by viewers, never by visitors.

## Google Search Console Keywords

Projects can connect Google Search Console (`docs/google-search-console.md`) to get a **Keywords** tab in the Tracking card. Keep these properties when touching it:

- **One connection per project** (`gsc_connections`, unique `project_id`): OAuth tokens (`encrypted` casts) of the Google account that connected it, the linked `site_url` and `reconnect_required_at`. Only the user who connected Google may pick the property (`GscConnectionRequest`): their account may read properties of other clients that another editor of the project must not import. Connecting goes through `GscConnectionController` (Socialite GoogleProvider with the scope `webmasters.readonly`, fixed callback `/search-console/callback`, the project uuid travels in the session). The feature is only shown when `services.google_search_console.*` (`GSC_GOOGLE_CLIENT_ID`/`SECRET`, falling back to `GOOGLE_*`) are set (`GscConnection::isAvailable()`), so self-hosters need their own Google OAuth client. It is built via Socialite `buildProvider` (not the login's `google` driver) so it can get its own Google client if needed. The SaaS reuses the verified Google Cloud project of "Login with Google" (`GSC_GOOGLE_*` unset); Google classifies `webmasters.readonly` as non-sensitive, so no app verification is needed (setup checklist in `notes/gsc-google-verification.md`). The redirect URI registered at Google is `/search-console/callback`, never under `/oauth/` (Socialstream's `oauth/{provider}/callback`).
- **Storage:** `stats_keyword_totals` (project, GSC day, keyword) holds what the Keywords tab shows, fetched **without** the page dimension: Google counts one impression per shown page, so summing per-page rows inflates impressions and worsens the position for searches that show several of the site's pages (brand searches). `stats_keyword_daily` (project, GSC day, keyword, page: clicks, impressions, average position) is only for the entry page filter and the revenue estimate with the team-scoped lookups `stats_track_keywords` and `stats_pages` (the page-view lookup, never `stats_page_entries`, so GSC urls do not show up as entry pages). Page urls are reduced to the path and run through `PagePathHelper::normalize()` so they match entry pages by name. `date` is Google's day (Pacific Time), not the team timezone.
- **Sync** (`GscSyncService`, `SyncGscDataJob`, daily `app:sync-gsc-data`): every run re-fetches the last `RESYNC_DAYS` days, because Google revises them, and **replaces** the window (delete + insert in one transaction) instead of upserting. Linking a property queues a 16 month backfill as independent weekly window jobs (no chain: one failing window must not cancel the rest), newest first, on the `low` queue (the `default` queue's `retry_after` of 90s is shorter than a large window). A window only writes while its connection still exists (row lock), so a disconnect during a sync leaves no rows behind. A 401/403 or `invalid_grant` sets `reconnect_required_at` and stops syncing until the user reconnects, never retry endlessly.
- **Query** (`StatsKeywordsSqlBuilder`, `StatsService::KEYWORDS_TYPE`): deliberately **not** in `StatsService::$statsTypes` (like Top Pages), whitelisted on the dashboard and in the MCP breakdown only. GSC rows have no visitors, so only project, date range and the entry page filter (matched by path) apply. Position is weighted by impressions. `est_net` is an **estimate** (page revenue times `clicks(keyword, page) / GREATEST(clicks(page), visitors(page))`) and must always be labeled as one in UI, docs and AI answers.

## KPIs Provided

The dashboard displays these key performance indicators:

| KPI | Description |
|-----|-------------|
| VISITORS | Unique visitors |
| REG | New registrations |
| CR | Conversion rate (visitors to registrations) |
| NET/GROSS | Revenue metrics |
| ARPU | Average Revenue Per User |
| ARPV | Average Revenue Per Visitor |
| ARPPU | Average Revenue Per Paying User |
| DAU/WAU/MAU | Active users (daily/weekly/monthly) |
| DAPU/WAPU/MAPU | Active paying users |
| REG2PU | Registration to paying user conversion |
| VIEWS / VPV / BOUNCE | Page views, views per visitor, bounce rate (only for projects with page views) |

## Multi-Tenancy

### Team Structure

- Teams can have multiple projects
- Each project has its own API token
- Team members have roles: Administrator, Editor, Viewer
- Stats can be viewed per-project or aggregated at team level

### Project Access (Members Limited to Selected Projects)

An administrator can limit an Editor or Viewer to selected projects (typically a client of an agency team). The owner and Administrators are never limited.

- **Storage:** `team_user.project_ids` (and `team_invitations.project_ids`, copied on accept): jsonb, `NULL` = all projects, an array of internal project ids = limited. `UserBase::accessibleProjectIds($team)` is the single source of truth (null = unrestricted, memoized per team on the user instance); `AppHelper::accessibleProjectIds()` resolves it for the authenticated user and current team. API/MCP auth is a `Project`, so it resolves to null there.
- **Eloquent:** `HasProjectAccessScope` (global scope `project_access`) filters `Project` (by `id`) and the project-owned models (`BaseStat`, `Campaign`, `DataImport`, custom event/property names and values, by `project_id`). Any new model with a `project_id` that is read in the web app needs it too. **Never** put it on `StatsAggregation`: invalidation must keep deleting the team-wide `project_id IS NULL` rows when a limited editor touches a project.
- **Raw SQL:** `StatsFilterConditionsBuilder` intersects `projectCondition` with the accessible ids (`IN (...)` for "all", `AND FALSE` for a foreign project). Raw stats queries that bypass the builder (e.g. `AdSpendService::cohortRevenueByUtm()`) must apply `AppHelper::accessibleProjectIds()` themselves.
- **Cache:** a limited member's "all" is never stored (`storeAggregatedData()` returns early) and gets its own `makeHash()`. Otherwise `StatsIncrementService` would keep incrementing those `project_id IS NULL` rows with every project's stats. The dashboard therefore shows limited members per-project views only (no "All" entry, `loadTeamStats()` / `StatsFilterRequest`).
- **Notifications:** report and alert recipients are the `user_notifications` rows, so `CreateUserNotification` skips projects the user cannot access, and `SyncTeamMemberNotifications` (on `TeamMemberUpdated`) adds/removes rows when access changes. Deleting a project prunes its id from all selections (`ProjectObserver::deleted`).
- **Policies:** limited members cannot create projects, and `ProjectPolicy` / `CampaignPolicy` / `AdSpendPolicy` check `canAccessProject()`. The team page only shows a limited member themselves (no other members, no invitations).
- Member management (`TeamMemberController`, `TeamMemberAccessRequest`, `UpdateTeamMember`) and invitation accept (`TeamInvitationController`, overriding the Jetstream route) resolve projects within the managed team via `withoutGlobalScopes()`, because it is not necessarily the admin's current team.

### Campaigns for All Projects

A campaign belongs to one project (`campaigns.project_id`) or, with `project_id = NULL`, to all projects of its team (`Campaign::spansAllProjects()`), e.g. one `utm_campaign=bf` running on shop1 and shop2. `utm_campaign` dimensions (`stats_track_campaigns`) are team-wide and link to at most one campaign.

- **Counting:** a project campaign only counts its own project (`stats.project_id = campaign project` in `StatsFilterConditionsBuilder`, per-project keys in `AdSpendService::cohortRevenueByUtm()`), a campaign for all projects sums every project. Both are intersected with `accessibleProjectIds()`.
- **Visibility:** only members without project restriction create, see or change campaigns for all projects (`CampaignPolicy`, `CampaignRequest`). `HasProjectAccessScope` drops NULL project ids for limited members, so they never see them. They are only listed in the all-projects view of the Campaigns page, and the dashboard campaign summary is skipped for them on a single project, because their spend cannot be split per project.
- **Uniqueness:** `(project_id, name)` for project campaigns plus the partial unique index `(team_id, name) WHERE project_id IS NULL`. Unique rules must scope by `team_id` too (`CampaignUpdateRequest::uniqueName()`), a NULL `project_id` alone matches other teams.
- The web form sends `CampaignRequest::ALL_PROJECTS` (`'all'`) for this scope, the MCP tools take `project_id` 0 or none. An unknown uuid resolves to 0 and fails validation, it never becomes a team campaign.

### The Team Owner Can Be Soft-Deleted (`billingOwner` vs `owner`)

`app:check-inactive-users` **soft-deletes** inactive owners, and `app:purge-pending-deleted-users` only hard-deletes them (cascading into teams, projects and stats) **two months later**. Throughout that grace window the team, its projects and its API tokens keep working normally, but `Team::owner()` is a plain `belongsTo(User::class)` and `User` uses `SoftDeletes`, so **`$team->owner` is `null` while the account is fully alive**. Never assume a live team has a non-null `owner`.

This is not a theoretical edge case: it took down every API request of an affected team for the entire grace window, because the `api` rate limiter resolved the plan through `$project->team->owner->sparkPlan()` (SIMPLESTATS-7F).

Rules:

- **Plan / limit / option lookups use `Team::billingOwner`**, never `owner`. It is the same relation `->withTrashed()`, so it keeps resolving during the grace window and a restored account never loses its plan. Being a real relation (not a helper method), it is memoized and eager-loadable.
- **Anything that touches the owner outside the web session must be null-safe anyway** and degrade instead of throwing. The API rate limiter falls back to `RouteServiceProvider::API_RATE_LIMIT_DEFAULT`; a scheduled command skips the row (see the `empty($team->owner)` guards in `ResetEventsCounter`, `UnifyTrackReferer`, ...). A 500 in a rate limiter or a queued job is always worse than a degraded value.
- The **web session path** is covered separately by the `EnsureValidTeamOwner` middleware, which switches the user to a team that still has an owner. That is why `ProjectPolicy` / `DataImportPolicy` / `HandleInertiaRequests` may use `currentTeam->owner` directly. Do not copy that pattern into API, console or queue code.
- The same dangling-reference class affects **any row pointing at a user**, not just teams (e.g. `UserNotification::user` in `SendProjectReports`). When a relation targets `User`, ask whether a soft-deleted user must still resolve.

### Deleting an Owner Deletes Their Whole Team

Deleting a user is never scoped to that user: `DeleteUser::deleteTeams()` runs `Team::purge()` on every team they own, which detaches all members and deletes the team, taking its projects and stats with it. Only the owner is ever warned by `CheckInactiveUsers`, so an owner who left the company would silently take a team down that colleagues use daily.

`CheckInactiveUsers::inactiveCandidates()` therefore excludes owners whose team still has a member that logged in within `INACTIVE_AFTER_DAYS`. Keep that guard in place, and apply the same reasoning to anything else that deletes a user.

Only users purged after inactivity (`app:purge-pending-deleted-users`, `archiveOnForceDelete()`) are archived in `deleted_models`, and only `UserBase::ARCHIVED_ATTRIBUTES` (name, email, created_at) as the address list for announcements to former users. Users who asked for their deletion (profile, admin "Delete permanently") are erased without archive. The archive is pruned after `deleted-models.prune_after_days` and cannot restore a user (teams and stats are gone), recovery works through `app:dump-user-recovery` from a backup.

A soft-deleted user is blocked from logging back in (`FortifyServiceProvider`), and the password broker cannot find them either. They are told so explicitly, but **only once they have proven ownership with the correct password** — the generic "credentials do not match" would otherwise read as a forgotten password and lose a still restorable account, while an unconditional message would be an account enumeration oracle. Keep both halves of that condition when touching the login closure.

Ongoing traffic is deliberately **not** part of that check. Paying customers are already excluded by the active-subscription clause, so what is left is free accounts, and a free account that ignores both warning mails is exactly the abandoned installation the cleanup is meant to remove, no matter how much data its client package still sends. Do not reintroduce an `events_count_monthly` based exemption here.

### Team Switching Redirect

`CurrentTeamController::update()` handles the redirect after a team switch. URLs with team-scoped ids must not redirect back to the same path, because the id belongs to the old team. Current rules (ids are public uuids, legacy numeric segments are matched too):

- `/teams/{uuid}...` redirects to `/teams/{newTeamUuid}...`
- `/setup/...` redirects to `RouteServiceProvider::HOME`
- `/{entity}/{uuid-or-numeric-id}...` (default) strips the id segment and redirects to `/{entity}`; non-id segments like `/dashboard/metric/{kpi}` stay untouched
- All other paths redirect back unchanged (safe, since `HasTeamScope` re-filters automatically)

### Multi-Currency

- Each team selects a default currency
- Foreign currency transactions are auto-converted using daily exchange rates

### Team Context Resolution

The app uses `AppHelper::getTeamId()` as the single source of truth for resolving the current team ID. It checks two sources in order:

1. `Context::get('team_id')` (set by `SetTeamContext` middleware via `AppHelper::setTeamContextFromAuth()`)
2. `auth()->user()?->team_id ?? auth()->user()?->current_team_id` (fallback for CLI/job contexts)

This matters because the app runs in two different contexts:

- **HTTP requests**: The `SetTeamContext` middleware sets `Context::add('team_id', ...)` from the authenticated user. Both Context and auth are available.
- **CLI / Queued jobs**: No middleware runs. Code that needs auth must call `auth()->setUser(...)` manually. Context is only available if explicitly set.

#### Team Isolation Is Mandatory

Every query on team-owned data must be filtered by `team_id`, no matter how it is built. A missing filter leaks one customer's data to another, which is the worst bug this app can have.

- **Eloquent:** every model with a `team_id` column uses `HasTeamScope` (stats models get it via `BaseStat`). Add it to any new team-owned model. Never bypass it with `withoutGlobalScope('team')` / `withoutGlobalScopes()` in web, API or MCP code unless the team is resolved and checked explicitly instead (see the Jetstream member routes under "Project Access").
- **Query builder / raw SQL** (stats SQL builders, `DB::table()`, ingest services): the global scope does not apply, so add `where('team_id', AppHelper::getTeamId())` (or the team of the authenticated project) yourself. Prefer a composite index that leads with `team_id`.
- **Exception: console commands and maintenance jobs** that deliberately work across all teams (cleanup, nightly aggregation refresh, migrations). There `AppHelper::getTeamId()` is null and the scope is skipped on purpose. As soon as such a command acts on behalf of one team or user (reports, alerts, imports), set the team context as described below.
- Tests for new endpoints or queries should include a foreign team's row and assert it is not returned.

#### Rules for Team Context

- **Reading team ID**: Always use `AppHelper::getTeamId()`. Never call `Context::get('team_id')` directly.
- **In jobs/commands that need team-scoped data**: Call `auth()->setUser($user)` before any team-scoped operations. This enables both `AppHelper::getTeamId()` (via auth fallback) and `AppHelper::ensureTeamTimezone()` (which requires `auth()->user()->team->timezone`).
- **When the target team differs from the user's `current_team_id`**: Always set `Context::add('team_id', $targetTeamId)` BEFORE `auth()->setUser($user)`. Relying on the auth fallback (`current_team_id`) is unsafe whenever a user belongs to multiple teams: the user may have switched their selected team in the frontend, so `current_team_id` is not guaranteed to match the team owning the data being processed (e.g. an invited collaborator on someone else's team). Required in: scheduled reports, queued data imports, alert notifications, and anywhere a user is acting on data of a team they did not create. Without this, `HasTeamScope` filters by the wrong `team_id` and queries silently return empty results. Reference fixes: `SendProjectReport::handle()` (via `AppHelper::actingForTeam()`), `ProcessDataImportJob::handle()`.
- **`HasTeamScope` trait**: Uses `AppHelper::getTeamId()` for global scopes and saving hooks. When team ID is null, the scope is skipped (no filtering).
- **`AppHelper::ensureTeamTimezone()`**: Relies on `auth()->user()->team->timezone`. Only called when a team is resolved, so auth must be set beforehand.

#### Team Timezone (`ensureTeamTimezone`)

Dashboards aggregate in the team's local timezone, so `AppHelper::ensureTeamTimezone()` switches the timezone **globally** for the running process (`Config::set('app.timezone', ...)` plus `date_default_timezone_set(...)`). It is triggered from `HasTeamScope` (global scope and saving hooks), which means touching almost any team-scoped model can flip the default timezone mid-request, and in queue workers the switched timezone persists into everything that runs afterwards.

Consequences when working with datetimes:

- `now()` and parsing of timezone-naive datetime strings are context-dependent. Never assume the default timezone is UTC.
- The stats `time` columns are stored timezone-naive. When a stored time must be compared or written independently of team context (e.g. the out-of-order guard in `HasCustomProperties::recordCustomProperties()`), store and compare explicitly in UTC: write via `$time->utc()->format('Y-m-d H:i:s')`, read via `CarbonImmutable::parse($value, 'UTC')`.
- Do **not** add Eloquent `datetime` casts to these naive time columns. The cast re-parses the stored string in the *currently active* default timezone, so the same row reads as a different instant depending on which team context ran last (this caused an exactly-one-timezone-offset bug in the custom properties time guard).
- Incoming API `time` values are normalised to UTC by `BaseStatsValidator::prepareForValidation()` before they reach jobs.

#### Key files

- `App\Helpers\AppHelper` - `getTeamId()`, `setTeamContextFromAuth()`, `ensureTeamTimezone()`
- `App\Http\Middleware\SetTeamContext` - HTTP middleware that sets Context from auth
- `App\Concerns\HasTeamScope` - Eloquent trait for automatic team scoping

## Queue Configuration

The client package uses Laravel's defer helper (Laravel 11+) or queues:

```php
'queue' => env('SIMPLESTATS_QUEUE', 'default'),
```

Jobs include automatic retry logic for fault tolerance.

## Outgoing Mails Are Queued With Retries

Every mail of the app goes through the queue and is retried (`App\Concerns\RetriesDelivery`: 3 tries, backoff 60s/300s). A mail sent inside a web request or a command loop is lost on an SMTP error, and in a loop it also aborts every mail after it. `tests/ArchTest.php` enforces this:

- **Mailables and notifications that need no team context** implement `ShouldQueue` and use `RetriesDelivery`. Send them with `->queue()` / `notify()`; a `ShouldQueue` mailable is queued even by `->send()`, so tests assert with `Mail::assertQueued()`.
- **Mails that render team-scoped data** (project alerts, project reports, lifecycle mails) are not queued themselves. An id-only job sends them: `SendProjectAlert`, `SendProjectReport`, `SendLifecycleMail`. `SerializesModels` would restore team-scoped models (and run their team scope) in the worker before any job code runs, with no team context or the stale auth of the worker's previous job; stats models with their `(id, project_id)` key cannot be restored at all. The job loads its models itself (`withoutGlobalScopes()` / `withoutGlobalScope('team')` for the lookup) and sets the team context. The arch test allows these notifications only inside their job (`toOnlyBeUsedIn`) and lists them in `->ignoring()`. `AnnouncementMail` is the same kind of exception: `SendAnnouncementToUser` is the queued, retried unit.
- **A job that sets the team context must not leave it behind.** Laravel restores `Context` per job from the dispatch-time payload, but auth and the timezone switched by `ensureTeamTimezone()` stay in the worker. Wrap the work in `AppHelper::actingForTeam($teamId, $actor, fn () => ...)`, which restores both. `SendProjectAlert` is the exception: it stays on the `ingest` queue, whose jobs all set their own context.
- **Act as the project, not the recipient,** when a mail renders a project's stats (`actingForTeam($project->team_id, $project, ...)`). A member's `current_team_id` may belong to another team, and `ensureTeamTimezone()` and `CacheHelper` resolve through `auth()->user()->team`.
- **Never send twice from the scheduler:** lifecycle mails claim their `lifecycle_mails` row before queueing (the claim is released when the push itself fails). Reports are `ShouldBeUnique` per `user_notifications` row, re-check frequency, tracking settings, project access and the already sent period in the job (a backlog can outlast the hourly scheduler), and write `sent_at` only after the mail left, so a report that failed for good goes out with the next hourly run of the same period. A retry after SMTP accepted the mail can still repeat it (at-least-once). Reports have `$timeout = 80`, below the 90s `retry_after` of the redis connection.
- Framework mails are queued too: the password reset mail via `UserBase::sendPasswordResetNotification()` (`ResetPasswordNotification`), the verification mail via `QueuedVerifyEmailJob`.
- Mails queued from a job that already set `Context` team_id (the data import mails in `ProcessDataImportJob`) carry that context in their payload, which is why their `SerializesModels` restore of the team-scoped `DataImport` works.

## Security Considerations

- API tokens must be kept secret
- IPs and User-Agents are processed but **never stored**
- Visitor hashes are anonymized (daily salt rotation)
- GDPR-compliant by design

### Passkeys (Fortify + `laravel/passkeys`)

Passkeys use Fortify's built-in feature (`Features::passkeys()`), backed by `laravel/passkeys` (a Fortify dependency, 0.x) and the `@laravel/passkeys` npm client. Chosen over `spatie/laravel-passkeys` because it ships the Fortify routes, throttling and password confirmation via passkey. Three app-side deviations from the package defaults, keep them:

- **Hex user handle:** `UserBase::getPasskeyUserHandle()` returns a hex HMAC instead of the package's raw binary one, because iOS Safari corrupts binary handles (laravel/passkeys-server#41). The handle is stored with every passkey: **never change it**, or all registered passkeys stop working.
- **404 binding:** the vendor `destroy` controller type-hints the package model (numeric id, 403 for foreign rows), so `RouteServiceProvider` binds `{passkey}` explicitly by uuid, scoped to the authenticated user. `App\Models\Passkey` adds `HasPublicUuid` and hides `id`/`credential`.
- **Soft-deleted users:** passkey logins bypass `Fortify::authenticateUsing()`, so `Passkeys::authorizeLoginUsing()` in `FortifyServiceProvider` repeats the soft-delete block (a verified passkey proves ownership, so the deactivation notice is shown). `Passkey::user()` is `withTrashed()` for that reason.

The table comes from our own migration (no vendor publish, no `down()`). Passkey management is only shown to users with a password (`socialstream.hasPassword`), because it sits behind `password.confirm`.

### MCP Server Authentication (Passport OAuth Only)

`/mcp` only accepts OAuth access tokens (`RejectProjectApiTokens` + `auth:api` + `AuthenticateMcpCaller`). Project API tokens (Sanctum, `id|secret`) were accepted until MCP server 2.0 and now get a 401 with a hint to reconnect via OAuth; they stay the credential of the Ingest and Query APIs only.

- **OAuth access token** (Passport via `Mcp::oauthRoutes()`): acts as the user in their **current team** with their role and project access (`SetTeamContext`, `HasTeamScope`, `accessibleProjectIds()` apply as in the web app). Requires the `mcp:use` scope, a verified email and a current team. Writes additionally need `mcp:write` (`App\Enums\McpScope`); clients register themselves with a self-chosen name, so `mcp:write` is an explicit opt-in on the consent page (`Pages/OAuth/Authorize.vue`, "Also allow changes"); without it `App\Http\Controllers\OAuth\ApproveAuthorizationController` drops the write scope. Keep read-only as the default.

Rules and gotchas:

- `User` uses **Passport's** `HasApiTokens` (Sanctum's and Passport's trait cannot coexist). Users therefore have no Sanctum tokens; only `Project` does (`HasApiPlainTokens`). Jetstream's API feature stays off.
- The tools resolve the caller via `ResolvesMcpUser` (the OAuth user, or the session user of the in-app "Ask AI" chat, which shares the stats tools). User-level tools hide themselves via `shouldRegister()` without a user; writing tools also hide for read-only connections and call `ensureWriteAccess()`. New writing tools must do both. `Mcp::local` runs without a user, so team-scoped tools refuse it.
- `McpRegistrar` (bound over `Laravel\Mcp\Server\Registrar`) and `RegisterClientController` advertise both scopes, otherwise clients only ever request `mcp:use`.
- Passport routes live under `mcp/oauth` (`config/passport.php`), because Socialstream's `oauth/{provider}` swallows `oauth/authorize`. Device code grant is disabled.
- The RSA key pair is created on first use (`OAuthKeyService`, hooked before `AuthorizationServer`/`ResourceServer` resolve) in `storage/`, so self-hosters never run `passport:keys`. `PASSPORT_PRIVATE_KEY`/`PASSPORT_PUBLIC_KEY` take precedence (multi-server without shared storage).
- Never return existing project tokens through MCP; `create-project` returns the new token once, like the UI flash. Never offer admin invites, role changes or member removal through MCP (prompt-injection risk).
- **Ask AI chat writes only after a click.** The chat reads attacker-controllable data (referrers, utm values, page paths, custom properties), so `StatsAssistant` wraps every writing tool (`AiPendingActionService::WRITE_TOOLS`) in `App\Ai\Tools\ConfirmableMcpTool`: a model call only stores a pending action (cache, 15 min, bound to user, team and conversation, single use via an atomic `Cache::add` claim) and returns "awaiting confirmation". The SSE stream emits it as a `pending_action` event, the panel shows a Confirm / Cancel card (`AiChatActionCard.vue`), and `AiPendingActionController` runs the real tool on confirm, so role, project access and plan limits are checked at execution time by the tool itself. The outcome is appended to the conversation as an assistant message; a new project's API token goes only to the card, never into the conversation or to the AI provider. Viewers get no writing tools in the chat. A new writing tool must be added to `WRITE_TOOLS` (plus a title in `TITLES`), never directly to `StatsAssistant::tools()`. The MCP (OAuth) path is unchanged: there the client confirms, plus the `mcp:write` opt-in.

### Public UUIDs Instead of Internal IDs

Auto-increment ids are **internal only**. Anything a user can see (URLs, query-string filters, Inertia props / JSON payloads) uses a public uuid instead: customers read numeric ids as a security problem and they leak business intel (row counts, growth, enumeration).

**The design is deliberately hybrid, do NOT swap primary keys to uuid/ULID.** Bigint PKs and all FKs stay internal: `team_id`/`project_id` lead nearly every composite index on the huge stats tables, so 16-byte keys would permanently bloat every index, and ordered uuids (v7/ULID) would leak creation timestamps while random v4 PKs would wreck insert locality. The public key is a separate `uuid` column (native Postgres type, NOT NULL, unique) generated as **random v4** by `App\Concerns\HasPublicUuid`.

Checklist for making a model user-facing:

1. Migration: add `uuid` (nullable → backfill `gen_random_uuid()` → not null + unique).
2. `use HasPublicUuid;` on the model (uuid becomes the route key; non-uuid URL values 404 automatically).
3. `$hidden = ['id', ...internal FK columns]`.
4. Frontend: pass model objects to `route()` (Ziggy resolves the uuid via the `@routes` bindings). Column selects (`->get(['id', 'name'])`) and hand-built row arrays must include `uuid` wherever the frontend needs a reference.
5. Request bodies referencing the model send the uuid; map it back in the FormRequest's `prepareForValidation()` via `AppHelper::resolvePublicId()` (accepts legacy numeric values as-is).

Boundary rule: everything behind the request boundary (validation rules, DTOs, `StatsService` aggregation cache / `filter_hash`) keeps working on internal ids. `StatsService::formatFilters()` converts ids back to uuids toward the frontend; `teamStats.projects` is keyed by uuid (the "All" pseudo entry at key `0`). User-settings keys written per project (`selectedGroupTypes`, `propertyLifetime`) are uuid-keyed.

Gotchas:

- Bulk inserts (`Model::insert()`, `DB::table()->insert()`) skip model events, so the uuid must be set manually (see `CampaignSeeder::monthlySpendRows`).
- `$hidden` applies to `toArray()` serialization even for explicitly selected columns. Hand-built arrays and attribute access bypass it — that is how the AI/MCP tools keep their numeric `project_id` contract.
- Jetstream's vendor controllers `findOrFail()` the raw `{team}` parameter, which cannot resolve a uuid route key (`findOrFail($model)` is no workaround, its Arrayable cast breaks). All `{team}` routes are therefore overridden in `routes/web.php` with app controllers (`TeamController`, `TeamMemberController`) mirroring the vendor actions.
- The curated `auth.user` payload lives in `App\Http\Middleware\ShareInertiaData` (container-bound over the vendor class). Never share full user/team models to Inertia; whitelist fields.

Deliberate exceptions where numeric ids stay: the stats dimension filters (`track_referer`, `location_country`, ...), the `id` inside `linkedTrackCampaigns` (feeds the numeric `track_campaign` dimension link), AI tool responses, `preset=custom_<id>`, and the Filament admin (`/admin/users/{record}` resolves by primary key, admin-only). Users themselves are uuid-routed too (the `{user}` param of the Jetstream member routes binds `App\Models\User` by uuid).

Legacy compatibility: the `RedirectLegacyIdUrls` middleware 301-redirects old numeric GET urls (`/projects/5`) to the uuid url, team-scoped so foreign ids still 404. Numeric filter/body values keep working through `resolvePublicId()`.

## Coding Conventions

### Eloquent Over the Query Builder

- Use Eloquent models wherever possible, also in migrations, commands and jobs (e.g. `StatsAggregation::where(...)->delete()` instead of `DB::table('stats_aggregations')`). Model updates fire observers, so side effects like the notification settings sync in `ProjectObserver::updated()` are not silently skipped.
- Exceptions: the stats SQL builders and raw aggregation queries, and hot ingest paths that must not fire model events on purpose (e.g. `StatsViewIngestService`). Name the reason in a short comment when you deliberately use `DB::table()` elsewhere.

### Helpers

- Prefer Laravel helpers (`Str::`, `Arr::`, `collect()`, etc.) over native PHP functions where a Laravel equivalent exists.

### No Magic Strings for App Identity

- Never hardcode "SimpleStats" or similar brand names. Use `config('app.name')` instead so values stay consistent across environments and rebranding is painless.

### Branding Is Not Configurable

The name and logo are trademarks (`resources/markdown/trademark.md`), modelled on Plausible CE: self-hosters cannot change them through env, only by changing the source code (which the trademark guidelines restrict for distributed or publicly hosted forks).

- `config('app.name')` and `config('app.branding.*')` are hardcoded strings in `config/app.php`, never `env()`. The frontend counterpart `VITE_APP_NAME` is set via `define` in `vite.config.js`. Keep both in sync.
- Self-hosted report and alert mails include `emails.partials.self-hosted-funding` (cloud funding note with a link to the SaaS, hidden when `APP_TYPE=saas`). New user-facing notification mails should include it too.

### Enums for Fixed Value Sets

- When a feature has a fixed set of types/states (e.g., feedback types, import types, notification frequencies), define a PHP `enum` in `app/Enums/` backed by `string`.
- Use `LaracraftTech\LaravelUsefulAdditions\Traits\UsefulEnums` trait.
- Add a `title(): string` method for display labels and a `static toOptions(): array` method returning `[['id' => ..., 'name' => ...], ...]` for frontend select inputs.
- Use `Rule::enum(MyEnum::class)` (via `Illuminate\Validation\Rule`) in FormRequest validation instead of `new Enum()` or `Rule::in([...])`. This provides a fluent API with `->only()` and `->except()`.
- See `app/Enums/UserNotificationFrequency.php` as a reference implementation.

### UI Copy: Link the Docs Instead of Explaining Setup

- Empty states and hints in the app stay short and generic (e.g. "No page views received yet."). Do not spell out technical requirements in the UI (package versions, queue drivers, config keys); link the matching docs page instead (e.g. `/docs/how-to-track-page-views.html`). The UI is also read by team members who cannot act on setup details, and docs stay correct when requirements change.

### Confirmation Dialogs

- Never use the browser's native `confirm()` dialog. Always use the `ConfirmationModal` component (`@/Components/ConfirmationModal.vue`) for delete or destructive action confirmations.

### Tooltips

- For hover tooltips always use the `v-tooltip` directive (floating-vue, registered globally in `resources/js/app.js`). Never use the native HTML `title` attribute for tooltips.
- Static text: `v-tooltip="'Label'"` (note the inner quotes, the directive takes a JS expression). Dynamic value: `v-tooltip="expr"`. With HTML/placement: `v-tooltip.left="{ content, html: true }"` (see `StatsFilter.vue` / `Components/InfoTooltip.vue`).
- The directive works on plain elements and on components (it attaches to the component's root element, e.g. `SecondaryButton`).
- **`v-tooltip` is not a full replacement for `title`'s accessibility role.** A tooltip is a *visual* hint only: floating-vue does not give the element an accessible name (it only adds a transient `aria-describedby` while open). The native `title` weakly did, so blindly swapping `title` → `v-tooltip` on an icon-only control silently removes its name for screen readers.
  - Element already has a **visible text** label (accessible name present) → `v-tooltip` alone is fine. No `aria-label`, no `title`.
  - **Icon-only** control (button/link whose content is only an SVG icon) → add `aria-label="…"` for accessibility, plus `v-tooltip` for the visual hint when a hover hint is wanted. Think of `aria-label` as the real replacement for `title`'s name role, and `v-tooltip` as the separate visual layer.
- **Never set `title` and `v-tooltip` on the same element** — the browser shows the native tooltip on top of the floating one (double tooltip).
- **Explanatory tooltips (full sentences) always use the shared InfoTooltip look:** a width-capped body (`max-w-64`) with an optional green title line. Never bind a long plain string directly to `v-tooltip`; without the width cap a multi-sentence tooltip spans the whole screen. Plain short labels (a few words, e.g. `v-tooltip="'Manage ad spend'"`) stay as plain strings. Two ways to get the look:
  - Standalone info icon next to a label: use `Components/InfoTooltip.vue` (`:title` green heading, `:text` body, optional `:html`), see the table headers in `Pages/Campaigns/Index.vue`.
  - Tooltip attached to an existing element (e.g. a sortable column header): build the content with `infoTooltipContent({title, text})` from `resources/js/Helpers/TooltipHelpers.js` and bind `v-tooltip="{content, html: true}"`, see the retention column headers in `StatsGroupTable.vue`. `InfoTooltip.vue` uses the same helper, so both anchors render identically.
- Before adding a tooltip at all, ask whether it earns its place: skip it when the icon is a universal convention (trash = delete, refresh = reload) or the meaning is otherwise obvious. Prefer a visible label or a dropdown header over a permanent hover-only hint where it fits.
- `title` may still be used where it is not a tooltip: genuine accessibility/semantic attributes (e.g. an `<iframe title>`), `title` props of custom components, and the `<Head :title>` page title.

### Icons

- Always use **Bootstrap Icons** (the `bootstrap-icons` package), imported as SVG components via `vite-svg-loader`. Import the icon SVG with the `?component` query and render it like any Vue component: `import ChartPieIcon from 'bootstrap-icons/icons/pie-chart.svg?component';` then `<ChartPieIcon class="size-6" />`. Never hand-write an inline `<svg>` path for a UI icon, and do not build custom/own icon SVGs when a Bootstrap Icon fits.
- Browse available icons at https://icons.getbootstrap.com or under `node_modules/bootstrap-icons/icons/*.svg`; the file name (kebab-case, e.g. `pie-chart`, `check-circle-fill`) is the import path. Many icons ship both an outline and a `-fill` variant: use the plain name for outline/standard UI and the `-fill` variant for filled/solid accents. Match whatever sibling components already use.
- Sizing and color work via Tailwind utilities exactly as before (`size-6`, `h-5 w-5`, `text-indigo-500`), because the SVGs carry `fill="currentColor"` and a `viewBox`. No `font-size` workaround is needed.
- For dynamic icons, store the imported component references in a map/array and render with `<component :is="...">` (e.g. `const roleIcons = { admin: KeyIcon, editor: PencilIcon };`), the same pattern as before.
- Exceptions that stay as custom SVG: the brand/app mark (`ApplicationIcon` / `ApplicationMark`), the Laravel logo (`CustomIcons/LaravelIcon`), the social-provider logos (`SocialstreamIcons/*`), loading spinners, and genuinely bespoke illustrations (e.g. decorative gradients) that have no Bootstrap Icon equivalent.

### Carbon / Dates

- Always use `CarbonImmutable` instead of mutable `Carbon`. The app registers `Date::use(CarbonImmutable::class)` globally, so `now()` and `Date::parse()` already return immutable instances. When importing Carbon directly, use `use Carbon\CarbonImmutable;` instead of `use Carbon\Carbon;`. Mutable Carbon causes subtle bugs when objects are passed to methods that call mutating operations like `startOfWeek()`, `endOfDay()`, etc.

### Translations (i18n)

- Only public (non-authenticated) pages are translated: Landing Page, Imprint, Auth pages. These use `$t()` in Vue templates and keys in `lang/{locale}.json`.
- In-app pages (behind auth) are English-only. Do not wrap in-app strings with `$t()` or add them to language files.
- Translations are managed via `php artisan app:translate` which uses DeepL. See `app/Console/Commands/TranslateLanguageFiles.php`.

### Config Files Must Be Serializable

- Never put closures (or object instances) into files under `config/`. Production deploys run `php artisan config:cache` (via `optimize`), which serializes the whole config with `var_export()`. Closures fail with `Call to undefined method Closure::__set_state()` and break the deployment, while it works fine locally where the config is not cached.
- When a config value needs callable behavior (e.g. Sentry's `before_send`), reference a static method as an array callable instead: `'before_send' => [\App\Sentry\BeforeSend::class, 'handle']`. An array of strings is serializable and Sentry accepts it via `is_callable()`. See `App\Sentry\BeforeSend`.
- After changing config that holds dynamic values, verify with `php artisan config:cache` (then `php artisan config:clear`) before considering the change done.

### Imports

- Always use `use` imports at the top of the file instead of inline fully-qualified class names (e.g., `use App\Models\User;` instead of `\App\Models\User::query()`).

### Comments

- Only write comments that add real value. A comment must explain a non-obvious **why**, a gotcha, or critical context that the code itself cannot convey.
- Never write comments that merely restate what the code does (e.g. `// loop over users` above a `foreach`). Delete them on sight, including in code you are editing.
- Do not add PHPDoc blocks just to describe a method/property whose name and signature already say everything. Skip boilerplate `@param`/`@return` that only repeats the type hints. PHPDoc is still expected where it carries extra information (array shapes, generics, thrown exceptions).
- When in doubt, leave the comment out. The bar is "would a competent reader be confused or surprised without it?"

### Controllers & Business Logic

- Controllers should be thin. Keep business logic out of controllers and move it into dedicated service classes (e.g., `App\Services\TrackingService`).
- Controllers should only handle HTTP concerns: receiving the request, delegating to a service, and returning a response.
- **Controllers must not contain private helper methods.** A private method on a controller is a sign that business logic leaked in. Controller methods should be public route actions only. Extract the helper into a service (for domain/query logic) or a `DataProvider` (for response assembly, see `App\Http\DataProviders\StatsIndexDataProvider`). Same rule for non-action `protected` helpers.
- **Controllers stay RESTful and resourceful.** Keep all actions for one entity in that entity's own controller and prefer the standard resource actions (`index`, `create`, `store`, `show`, `edit`, `update`, `destroy`). Non-standard actions are allowed when they don't fit a resource verb (e.g. `CampaignController::linkTrackCampaign`), but they must live in the entity's own controller, never bolted onto an unrelated one. Do **not** spread an entity's actions across multiple controllers (e.g. `index`/`show` on `StatsController` while `store` lives on `CampaignController`). Keeping them together is also what lets `authorizeResource()` map every action to the entity's policy automatically.

## Development Guidelines

### Git Workflow

- Do NOT stage changes automatically after making edits
- Do NOT ask if commits should be created - the user will commit when ready
- Only commit when explicitly requested by the user

### Independent Review After Every Feature

Once a feature or fix is done (tests green, before handing it over for the commit), an independent review runs on all uncommitted changes. Applies in Claude Code; other tools do the steps they can. Skip step 1 if the `laravel-simplifier` agent is not available.

1. Let the `laravel-simplifier` agent simplify the changed PHP code, only the files in the diff.
2. Start a separate sub-agent with fresh context (Agent tool) that runs `/code-review` on the diff. It does not know the conversation so far and therefore reviews without bias. Give it the diff and the goal of the change, not your own conclusions.
3. For changes to auth, permissions/project access, billing (Spark/Paddle), the public API/ingest or data imports, additionally run `/security-review` in the same sub-agent.
4. Fix real findings, then run `composer check` and the affected tests again. Name findings that stay on purpose with a short reason.
5. Summarize the result in one or two sentences, then hand over for the commit.

The `laravel-best-practices` skill is the yardstick for these steps, not a separate pass.

### Local Browser Login

- On the local login page (`https://simplestats.test/login`) email and password are prefilled with the seeded test user. Just click "Sign in", do not type into the fields (that appends to the prefilled values).

### When Working on the Main App

- Prioritize query performance for high-volume data
- Test with large datasets
- Consider database partitioning for time-series data
- Ensure API responses are fast (async processing via queues)

### When Working on the Client Package

- Maintain backwards compatibility with Laravel 11-13 (the package's `composer.json` constraint)
- Keep package lightweight (minimal dependencies)
- Never block customer requests - use defer/queues
- Graceful degradation when API is unreachable

## Testing

- Use factories for creating test data
- Test with realistic data volumes
- Verify queue job handling
- Test API rate limiting behavior
- Ensure tracking works across Laravel versions

## Lifecycle Mails

Automated mails to team owners (onboarding reminders, feedback questions, re-engagement) run through one system, `app:send-lifecycle-mails` (daily, SaaS only, `--pretend` lists what is due without sending):

- Each mail is a class under `app/Notifications/Lifecycle/` extending `LifecycleNotification`: `key()` (stored, renaming it sends the mail again), `audience()` (query on `Team` for who is due now) and `compose()`. Register it in `LifecycleMailService::MAILS`.
- Every mail goes **once per team**, recorded in `lifecycle_mails` (unique `team_id` + `mail`). The row is claimed first, then `SendLifecycleMail` is queued with retries; the claim stays when the job fails for good (a lost mail beats one resent every day). Owners need a verified email, soft-deleted owners and owners who opted out (`users.lifecycle_mails_opted_out_at`, signed link + `List-Unsubscribe` one-click) are skipped.
- An audience without an upper age limit also reaches existing accounts on the first run (intended for `no_data_feedback`). Run `--pretend` against a production clone before deploying a new mail.
- `isPersonal()` mails (questions that invite a reply) are signed by the founder with Reply-To to them (`config('mail.founder')`, hardcoded since they only go out on the SaaS). Instructions and reminders stay non-personal.
- Transactional mails (welcome, deletion warnings, invitations, billing, reports, alerts) stay outside this system and ignore the opt-out. This includes `UserInactiveNotification` of `app:check-inactive-users`: an opted-out owner must still be warned before the account is deleted. The login-based re-engagement mails (`inactive_case_study` 7 days, `inactive_help` 14 days, `win_back` 30 days without login, paying owners excluded) therefore end at 44 days, before the deletion warning at 50.
- The re-engagement mails skip owners whose owned teams still have a member who logged in recently (same reasoning as `CheckInactiveUsers`), and `inactive_case_study` only goes to owners whose teams received data.
- **Two separate tracks, do not mix them:** a missing login alone does not mean an owner left, many owners only read reports and alerts while their app keeps sending data. *Re-engagement* (`inactive_help`, `win_back`) therefore needs no login **and** no data in the last 14 days. *Upgrade* is triggered by usage, never by logins: `upgrade_offer` goes once per owner when a free team hits its monthly event limit (from then on its data is rejected). Both discount mails skip owners with a granted top plan (`PLAN_AUTO_MAX_USERS`, read at runtime).
- `win_back` and `upgrade_offer` offer the Paddle discount code from `LIFECYCLE_WIN_BACK_DISCOUNT_CODE` (`config('mail.win_back_discount')`). It is env based because the repo is public and a committed code could be redeemed by anyone. The code must exist in Paddle (enabled for checkout, limited to the monthly prices); without a code both mails are skipped.
- **Check the project alerts before adding an event-driven mail.** Registration and payment alerts (`ProjectAlertRegistrationNotification`, `ProjectAlertPaymentNotification`, project alert settings in `user_notifications`) already mail every tracked registration and payment, and the payment alert is on by default for projects tracking payments. A lifecycle mail for such an event (e.g. "first payment") would reach the owner a day later with the same data. Extend the alert instead: the first payment and the first registration of a project get their own subject, the origin (`DescribesStatsOrigin`) and a short attribution paragraph. "First" is claimed atomically via `projects.first_payment_tracked_at` / `first_registration_tracked_at` (`Project::claimFirstTracked()`), not derived from the stats rows: parallel ingest jobs and refunds (deleted payments) would otherwise send it twice or never. Visitors have no per-event alert on purpose, so there is no "first visitor" mail.
- **Alerts are sent by the queued `SendProjectAlert` job** (one per recipient, with retries), never inside the ingest job: a failing mail would fail the ingest job, and its retry no longer sees the row as new, so the alert would be lost. The job holds ids only and sets the team context itself, because restoring a stats model in the worker runs its team scope with a missing or stale context (and the `(id, project_id)` key cannot be restored by `SerializesModels`).
- **Measuring:** each mail declares a `goal()` (`LifecycleMailGoal`: login, data or subscription), evaluated from existing data relative to `sent_at`, so no tracking pixel is needed. Opens are deliberately not tracked (Apple Mail preloads images, and a pixel needs consent). The action button and links built with `trackedUrl()` go through the signed `lifecycle-mails.click` route, which stores the first non-bot click in `clicked_at` (clicks in the first two minutes after sending are ignored, link scanners often use browser user agents); the opt-out link carries the mail's uuid and stores `unsubscribed_at`. The Filament page "Lifecycle Mails" shows the rates per mail.

## Announcements

Announcement drafts live in `notes/announcements/*.md` and are sent via the Filament Announcements page (`App\Mail\AnnouncementMail`). The mail already opens with "Hey {name}," (`resources/views/emails/announcement.blade.php`) and the title is sent as the mail subject. Therefore:

- No `#` heading at the top of the body: it would duplicate the subject and read awkwardly right after the greeting. Put the subject into an HTML comment on the first line instead (`<!-- Subject: ... -->`).
- The first sentence must continue naturally after "Hey {name}," (e.g. "good news: you can now ..."). `##` section headings further down are fine.
- Large announcements (several features, or long enough to need `##` sections) open with a TL;DR right after the greeting: "here is the TL;DR:" followed by 3 to 5 bullets of one line each (bold lead-in, then the benefit), before any details. Many readers stop after it, so every bullet must stand on its own. Small one-topic announcements skip it.

## Blog

- Blog posts are managed as markdown files with YAML front matter in `resources/markdown/blog/`, using the `jcfrane/laravel-md-blog` package.
- Posts are version-controlled in Git and require no database. The `MdBlog` facade provides querying (all, find, latest, whereTag, etc.).
- Author information is stored as `author_id` in the front matter `meta` field and resolved to a User model in the controller.

## Common Tasks

### Adding New KPIs

1. Define the calculation logic
2. Add to aggregation queries
3. Update dashboard components
4. Document in introduction.md

### Modifying API Endpoints

1. Consider backwards compatibility
2. Version new endpoints if breaking changes
3. Update `docs/ingest-api.md` (and `docs/query-api.md` for read endpoints)
4. Update client package if needed

### Client Package Updates

1. Test across all supported Laravel versions
2. Update composer.json version constraints
3. Write the release notes (`gh release create --notes-file`), never a `CHANGELOG.md` entry
4. Tag release on GitHub

**Never move or force-push a published tag** in any package repo. Packagist treats published stable versions as immutable: once it has read a tag, a changed reference is blocked and the version keeps pointing at the old commit. Fix forward with a new version instead.

### Releasing the Statamic Addon

The Statamic addon (`packages/simplestats-io/statamic-addon`) is the one package with a build step: its Control Panel assets (`resources/dist`) are gitignored on `main` and must be part of the tagged commit, otherwise customers install a version without JS/CSS. **Never release it with `gh release create`** (that tags plain `main`, without the dist). Release it through its `release.yml` workflow:

1. `gh workflow run release.yml -R simplestats-io/statamic-addon -f version=vX.Y.Z`: builds the assets, commits them on a detached commit, pushes the tag **once** on that commit and creates a **draft** release with generated notes.
2. Review the draft, then publish it yourself: `gh release edit vX.Y.Z -R simplestats-io/statamic-addon --notes-file notes.md --draft=false`. Publishing by hand matters: a release created by the workflow's `GITHUB_TOKEN` does not trigger `update-changelog.yml`, a release published with your own token does.

Why: the old `build-dist-on-tag.yml` built the dist after the tag push and then force-moved the tag onto the dist commit. Packagist had already read the original tag, so v1.2.0 was published without assets and the moved tag was rejected (fixed with v1.2.1, v1.2.0 deleted on Packagist). laravel-client and filament-plugin have no build step and are released normally.

### Modifying Subscription Plans

When changing plan features or limits in `config/spark.php`:

1. Update the plan configuration in `config/spark.php`
2. Update `docs/plans-and-limits.md` to reflect the changes
3. Update this guidelines file if rate limits change
