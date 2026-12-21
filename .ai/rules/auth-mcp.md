---
paths:
  - 'app/Mcp/**'
  - 'app/Ai/**'
  - 'routes/ai.php'
  - 'app/Http/Controllers/OAuth/**'
  - 'app/Http/Controllers/Ai*.php'
  - 'app/Providers/FortifyServiceProvider.php'
  - 'app/Models/Passkey.php'
  - 'app/Services/Ai/**'
  - 'config/passport.php'
  - 'resources/js/Pages/OAuth/**'
  - 'resources/js/Components/Ai*'
---

# Passkeys, MCP Server and Ask AI

## Passkeys (Fortify + `laravel/passkeys`)

Passkeys use Fortify's built-in feature (`Features::passkeys()`), backed by `laravel/passkeys` (a Fortify dependency, 0.x) and the `@laravel/passkeys` npm client. Chosen over `spatie/laravel-passkeys` because it ships the Fortify routes, throttling and password confirmation via passkey. Three app-side deviations from the package defaults, keep them:

- **Hex user handle:** `UserBase::getPasskeyUserHandle()` returns a hex HMAC, because iOS Safari corrupts binary handles (laravel/passkeys-server#41). The package returns the same value since 0.3, the override stays to pin it against package changes. The handle is stored with every passkey: **never change it**, or all registered passkeys stop working.
- **404 binding:** the vendor `destroy` controller type-hints the package model (numeric id, 403 for foreign rows), so `RouteServiceProvider` binds `{passkey}` explicitly by uuid, scoped to the authenticated user. `App\Models\Passkey` adds `HasPublicUuid` and hides `id`/`credential`.
- **Soft-deleted users:** passkey logins bypass `Fortify::authenticateUsing()`, so `Passkeys::authorizeLoginUsing()` in `FortifyServiceProvider` repeats the soft-delete block (a verified passkey proves ownership, so the deactivation notice is shown). `Passkey::user()` is `withTrashed()` for that reason.

The table comes from our own migration (no vendor publish, no `down()`). Passkey management is only shown to users with a password (`socialstream.hasPassword`), because it sits behind `password.confirm`.

## MCP Server Authentication (Passport OAuth Only)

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
