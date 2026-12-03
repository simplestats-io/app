---
paths:
  - 'packages/simplestats-io/**'
  - 'app/Http/Controllers/Api/**'
  - 'app/Validators/**'
  - 'app/Concerns/HasStatsTracking*.php'
  - 'app/Services/StatsHitService.php'
  - 'app/Services/StatsViewIngestService.php'
  - 'app/Services/StatsViewItemsSanitizer.php'
  - 'app/Helpers/PagePathHelper.php'
  - 'app/Services/BotDetectionService.php'
  - 'config/simplestats-client.php'
  - 'docs/ingest-api.md'
  - 'docs/installation.md'
  - 'docs/query-api.md'
---

# Tracking Clients, Ingest API and Shared Rules

## Tracking Codes (UTM Parameters)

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
