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

### Open Source Repo: Self-Hosted Is the Default Build

The repo is public. Its default build is the self-hosted one, the SaaS is the special case:

- `composer.json` / `composer.lock`: **self-hosted** (default, what contributors and self-hosters install with a plain `composer install`).
- `composer.saas.json` / `composer.saas.lock`: **SaaS** (adds Spark, Filament, og-image, blog/landing/translation tooling, path repos for the client packages). Locally always run Composer through `scripts/composer-saas.sh` (wraps `COMPOSER=composer.saas.json composer ...`, defaults to `install`); a plain `composer install` would swap the local `vendor/` to the self-hosted build. `scripts/deploy.sh` sets the same env var.
- `APP_TYPE` defaults to self-hosted; only `APP_TYPE=saas` enables SaaS code paths.
- External contributions require the signed CLA (`CLA.md`, `.github/workflows/cla.yml`). It is what allows combining contributed AGPL code with proprietary Spark in the SaaS. Never merge an external PR without a signed CLA.
- Issues in the public `simplestats-io/app` repo are visible to everyone (GitHub has no private issues in public repos), so they are reserved for external bug reports and feature requests. Internal ideas, roadmap items and maintainer-only tasks live as issues in the **private repo `simplestats-io/internal`**. Never put customer names, domains, dashboard screenshots or other internal details into public issues, PRs or commit messages. Internal notes stay in `notes/` (gitignored).
- **`notes/` is its own git repository**, a checkout of the private `simplestats-io/internal` repo nested inside the app working tree (not a submodule, so the private URL never appears in the public repo). Commit and push notes from inside `notes/` (`git -C notes ...`), never from the app repo, and only after the maintainer's go-ahead like any other commit. On a fresh clone of the app, restore it with `git clone git@github.com:simplestats-io/internal.git notes`.

### Internal Guidelines (Maintainers Only)

Rules that only concern the SaaS or the company live in the private repo, not in `.ai/`: `notes/ai/guidelines.md`. Maintainers with a `notes/` checkout get them through this import:

@notes/ai/guidelines.md

Without `notes/` (contributors, self-hosters) the import is skipped; everything needed to work on the code is in `.ai/`.

**Where a new rule goes:** `.ai/` is public and read by self-hosters and contributors. Anything that is useless to them or reveals something about the company goes into `notes/ai/guidelines.md` instead (committed inside `notes/`): server names, sizing and settings of the SaaS, measurements on production data (row counts, index sizes, timings or sizes of real teams), customer names and domains, Sentry ids and incident details, account setup at third parties (Forge, Paddle, Google Cloud), internal workflows (Kanban board, announcements, marketing) and paths on a maintainer's machine. Code conventions stay in `.ai/` even for SaaS-only code (Spark guards, lifecycle mails, Filament), because contributors touch that code too; write "measured on large production teams" there and keep the numbers internal. When unsure, ask the maintainer.

### CI and Code Quality

GitHub Actions run on every push to `main` and every PR: `tests.yml` (Pest incl. the `Arch` suite, PostgreSQL service) and `static-analysis.yml` (Pint, Larastan, Rector dry-run). Locally the same checks are `composer check` and `composer test`; `composer lint` / `composer refactor` apply the fixes.

- **`composer test` runs Pest in parallel** (`pest --parallel --compact`, one `simplestats_test_N` database per process). Use it (or `vendor/bin/pest --parallel --compact`) for the full suite instead of `php artisan test`, which runs serially. Single files or filters may run serially.
- **Tests never make real HTTP requests:** `tests/TestCase.php` calls `Http::preventStrayRequests()` and stubs the always-present calls: the app's own client tracking (it tracks itself via `simplestats-client.api_url`), Paddle `customers` (Spark creates a customer on every user insert; `Cashier::fake()` alone fakes no HTTP) and `pricing-preview`. Inertia SSR is off in `phpunit.xml.dist`. A test that needs another external API must `Http::fake()` it.
- **CI installs the self-hosted build (`composer.json`)**, never the SaaS one: no Spark credentials needed and fork PRs work. Every test that needs saas-only packages or code paths must call `$this->skipUnlessSaas()` (in `beforeEach` for whole files). Locally (`APP_TYPE=saas`) these tests still run.
- **Larastan** runs on level 6 with `phpstan-baseline.neon`. The baseline must be generated on the self-hosted build (otherwise its "class not found" entries are missing and CI fails): a temporary checkout with a plain `composer install`, then `composer types:generate-baseline`. Files that declare classes on top of saas-only packages are listed under `excludePaths.analyse` in `phpstan.neon`. `tests/` is not analysed until Pest 5 makes `pestphp/pest-plugin-phpstan` available.
- **Rector** runs with prepared sets plus rector-laravel. `CarbonToDateFacadeRector` and `IssetOnPropertyObjectToPropertyExistsRector` are skipped on purpose (semantic changes). Run Rector before Pint; Rector sometimes needs a second pass.
- **Arch tests** (`tests/ArchTest.php`) encode project conventions (no private controller helpers, no mutable Carbon, enums/concerns/requests shapes, Pest php/security presets). Existing violations are listed via `->ignoring()`; do not add new ones.
- **Dependabot** only updates GitHub Actions and npm. Composer updates stay manual because both manifests must be bumped together. Dependabot security updates still open Composer PRs (they ignore `dependabot.yml`), but those only touch `composer.lock`: treat them as an alarm, never merge them alone, and bump the package in both locks locally (`composer update <pkg> -W` and `scripts/composer-saas.sh update <pkg> -W`). A `startup_failure` of the CLA check must not be ignored, on any PR: GitHub blocks `pull_request_target` in public repos by default, so `cla.yml` only runs because of the Actions policy "CLA Assistant" (Settings > Actions > Policies, allows `pull_request_target` and `issue_comment` for that file). The failed run does not show up in the PR's checks, so an unsigned PR looks green. Dependabot alerts only cover `composer.lock`, never `composer.saas.lock` (production), so `security-audit.yml` runs `composer audit --locked` on both locks weekly (no install, no Spark credentials needed). Locally: `composer audit --locked` and `COMPOSER=composer.saas.json composer audit --locked`.
### Path-Scoped Rules and the Release Skill

Topic rules live in `.ai/rules/*.md` and apply to the paths in their front matter (`.ai/rules/index.md` maps globs to files, Boost regenerates it). Read the matching rule file before planning or editing such a file. Releases, deploys, tags and changelogs follow the `release` skill (`.ai/skills/release/SKILL.md`). A few of their rules apply everywhere, so they are repeated here:

- **Octane:** code runs under Octane and PHP-FPM. No request state in static properties, singletons or globals; use `scoped()` for request-dependent services; never rely on `getcwd()`, use `base_path()` / `public_path()`; an env change only takes effect after the workers restart, so mention that whenever you suggest one (`.ai/rules/runtime.md`).
- **Project access:** Editors and Viewers can be limited to selected projects. Raw stats SQL that bypasses `StatsFilterConditionsBuilder` must apply `AppHelper::accessibleProjectIds()` itself, and new models with a `project_id` read in the web app need `HasProjectAccessScope` (`.ai/rules/team-access.md`).
- **`$team->owner` can be null** on a live team (soft-deleted owner in the grace window). Plan and limit lookups use `Team::billingOwner`; API, console and queue code must be null-safe (`.ai/rules/team-access.md`).
- **Mails are always queued with retries** (`RetriesDelivery`, enforced by the arch test); mails with team-scoped data are sent by an id-only job (`.ai/rules/mails.md`).
- **Shared tracking rules live in the php-client** (`SimpleStatsIo\PhpClient\Rules`); payload or rule changes affect the laravel-client and the Rust and Go clients too (`.ai/rules/clients.md`).
- **Only the release workflow writes `CHANGELOG.md`**, in this repo and every package repo. Never add entries by hand.
- When finishing a feature, a fix with user impact, or a migration, say which version bump the next deploy needs (patch, minor or major). Never deploy or tag unless the maintainer asks.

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
5. **Page Views**: Pages opened by tracked visitors, counted per visitor-day and per page (see `.ai/rules/stats-sql.md`)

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

- **Eloquent:** every model with a `team_id` column uses `HasTeamScope` (stats models get it via `BaseStat`). Add it to any new team-owned model. Never bypass it with `withoutGlobalScope('team')` / `withoutGlobalScopes()` in web, API or MCP code unless the team is resolved and checked explicitly instead (see the Jetstream member routes under "Project Access" in `.ai/rules/team-access.md`).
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

## Security Considerations

- API tokens must be kept secret
- IPs and User-Agents are processed but **never stored**
- Visitor hashes are anonymized (daily salt rotation)
- GDPR-compliant by design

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

- `config('app.name')` is a hardcoded string in `config/app.php`, never `env()`. The frontend counterpart `VITE_APP_NAME` is set via `define` in `vite.config.js`. Keep both in sync.
- Self-hosted report and alert mails include `emails.partials.self-hosted-funding` (cloud funding note with a link to the SaaS, hidden when `APP_TYPE=saas`). New user-facing notification mails should include it too.

### Enums for Fixed Value Sets

- When a feature has a fixed set of types/states (e.g., feedback types, import types, notification frequencies), define a PHP `enum` in `app/Enums/` backed by `string`.
- Use `LaracraftTech\LaravelUsefulAdditions\Traits\UsefulEnums` trait.
- Add a `title(): string` method for display labels and a `static toOptions(): array` method returning `[['id' => ..., 'name' => ...], ...]` for frontend select inputs.
- Use `Rule::enum(MyEnum::class)` (via `Illuminate\Validation\Rule`) in FormRequest validation instead of `new Enum()` or `Rule::in([...])`. This provides a fluent API with `->only()` and `->except()`.
- See `app/Enums/UserNotificationFrequency.php` as a reference implementation.

### Carbon / Dates

- Always use `CarbonImmutable` instead of mutable `Carbon`. The app registers `Date::use(CarbonImmutable::class)` globally, so `now()` and `Date::parse()` already return immutable instances. When importing Carbon directly, use `use Carbon\CarbonImmutable;` instead of `use Carbon\Carbon;`. Mutable Carbon causes subtle bugs when objects are passed to methods that call mutating operations like `startOfWeek()`, `endOfDay()`, etc.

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

### Modifying Subscription Plans

When changing plan features or limits in `config/spark.php`:

1. Update the plan configuration in `config/spark.php`
2. Update `docs/plans-and-limits.md` to reflect the changes
3. Update this guidelines file if rate limits change
