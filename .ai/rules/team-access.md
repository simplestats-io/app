---
paths:
  - 'app/Models/Team*.php'
  - 'app/Models/User*.php'
  - 'app/Models/Campaign*.php'
  - 'app/Policies/**'
  - 'app/Concerns/HasProjectAccessScope.php'
  - 'app/Http/Controllers/Team*.php'
  - 'app/Http/Controllers/CurrentTeamController.php'
  - 'app/Http/Controllers/CampaignController.php'
  - 'app/Http/Requests/Campaign*.php'
  - 'app/Http/Requests/TeamMember*.php'
  - 'app/Actions/**'
  - 'app/Console/Commands/*Inactive*.php'
  - 'app/Console/Commands/*DeletedUsers*.php'
  - 'app/Services/AdSpendService.php'
  - 'app/Http/Middleware/EnsureValidTeamOwner.php'
---

# Team Members, Project Access and Owners

## Project Access (Members Limited to Selected Projects)

An administrator can limit an Editor or Viewer to selected projects (typically a client of an agency team). The owner and Administrators are never limited.

- **Storage:** `team_user.project_ids` (and `team_invitations.project_ids`, copied on accept): jsonb, `NULL` = all projects, an array of internal project ids = limited. `UserBase::accessibleProjectIds($team)` is the single source of truth (null = unrestricted, memoized per team on the user instance); `AppHelper::accessibleProjectIds()` resolves it for the authenticated user and current team. API/MCP auth is a `Project`, so it resolves to null there.
- **Eloquent:** `HasProjectAccessScope` (global scope `project_access`) filters `Project` (by `id`) and the project-owned models (`BaseStat`, `Campaign`, `DataImport`, custom event/property names and values, by `project_id`). Any new model with a `project_id` that is read in the web app needs it too. **Never** put it on `StatsAggregation`: invalidation must keep deleting the team-wide `project_id IS NULL` rows when a limited editor touches a project.
- **Raw SQL:** `StatsFilterConditionsBuilder` intersects `projectCondition` with the accessible ids (`IN (...)` for "all", `AND FALSE` for a foreign project). Raw stats queries that bypass the builder (e.g. `AdSpendService::cohortRevenueByUtm()`) must apply `AppHelper::accessibleProjectIds()` themselves.
- **Cache:** a limited member's "all" is never stored (`storeAggregatedData()` returns early) and gets its own `makeHash()`. Otherwise `StatsIncrementService` would keep incrementing those `project_id IS NULL` rows with every project's stats. The dashboard therefore shows limited members per-project views only (no "All" entry, `loadTeamStats()` / `StatsFilterRequest`).
- **Notifications:** report and alert recipients are the `user_notifications` rows, so `CreateUserNotification` skips projects the user cannot access, and `SyncTeamMemberNotifications` (on `TeamMemberUpdated`) adds/removes rows when access changes. Deleting a project prunes its id from all selections (`ProjectObserver::deleted`).
- **Policies:** limited members cannot create projects, and `ProjectPolicy` / `CampaignPolicy` / `AdSpendPolicy` check `canAccessProject()`. The team page only shows a limited member themselves (no other members, no invitations).
- Member management (`TeamMemberController`, `TeamMemberAccessRequest`, `UpdateTeamMember`) and invitation accept (`TeamInvitationController`, overriding the Jetstream route) resolve projects within the managed team via `withoutGlobalScopes()`, because it is not necessarily the admin's current team.

## Campaigns for All Projects

A campaign belongs to one project (`campaigns.project_id`) or, with `project_id = NULL`, to all projects of its team (`Campaign::spansAllProjects()`), e.g. one `utm_campaign=bf` running on shop1 and shop2. `utm_campaign` dimensions (`stats_track_campaigns`) are team-wide and link to at most one campaign.

- **Counting:** a project campaign only counts its own project (`stats.project_id = campaign project` in `StatsFilterConditionsBuilder`, per-project keys in `AdSpendService::cohortRevenueByUtm()`), a campaign for all projects sums every project. Both are intersected with `accessibleProjectIds()`.
- **Visibility:** only members without project restriction create, see or change campaigns for all projects (`CampaignPolicy`, `CampaignRequest`). `HasProjectAccessScope` drops NULL project ids for limited members, so they never see them. They are only listed in the all-projects view of the Campaigns page, and the dashboard campaign summary is skipped for them on a single project, because their spend cannot be split per project.
- **Uniqueness:** `(project_id, name)` for project campaigns plus the partial unique index `(team_id, name) WHERE project_id IS NULL`. Unique rules must scope by `team_id` too (`CampaignUpdateRequest::uniqueName()`), a NULL `project_id` alone matches other teams.
- The web form sends `CampaignRequest::ALL_PROJECTS` (`'all'`) for this scope, the MCP tools take `project_id` 0 or none. An unknown uuid resolves to 0 and fails validation, it never becomes a team campaign.

## The Team Owner Can Be Soft-Deleted (`billingOwner` vs `owner`)

`app:check-inactive-users` **soft-deletes** inactive owners, and `app:purge-pending-deleted-users` only hard-deletes them (cascading into teams, projects and stats) **two months later**. Throughout that grace window the team, its projects and its API tokens keep working normally, but `Team::owner()` is a plain `belongsTo(User::class)` and `User` uses `SoftDeletes`, so **`$team->owner` is `null` while the account is fully alive**. Never assume a live team has a non-null `owner`.

This is not a theoretical edge case: it took down every API request of an affected team for the entire grace window, because the `api` rate limiter resolved the plan through `$project->team->owner->sparkPlan()` (SIMPLESTATS-7F).

Rules:

- **Plan / limit / option lookups use `Team::billingOwner`**, never `owner`. It is the same relation `->withTrashed()`, so it keeps resolving during the grace window and a restored account never loses its plan. Being a real relation (not a helper method), it is memoized and eager-loadable.
- **Anything that touches the owner outside the web session must be null-safe anyway** and degrade instead of throwing. The API rate limiter falls back to `RouteServiceProvider::API_RATE_LIMIT_DEFAULT`; a scheduled command skips the row (see the `empty($team->owner)` guards in `ResetEventsCounter`, `UnifyTrackReferer`, ...). A 500 in a rate limiter or a queued job is always worse than a degraded value.
- The **web session path** is covered separately by the `EnsureValidTeamOwner` middleware, which switches the user to a team that still has an owner. That is why `ProjectPolicy` / `DataImportPolicy` / `HandleInertiaRequests` may use `currentTeam->owner` directly. Do not copy that pattern into API, console or queue code.
- The same dangling-reference class affects **any row pointing at a user**, not just teams (e.g. `UserNotification::user` in `SendProjectReports`). When a relation targets `User`, ask whether a soft-deleted user must still resolve.

## Deleting an Owner Deletes Their Whole Team

Deleting a user is never scoped to that user: `DeleteUser::deleteTeams()` runs `Team::purge()` on every team they own, which detaches all members and deletes the team, taking its projects and stats with it. Only the owner is ever warned by `CheckInactiveUsers`, so an owner who left the company would silently take a team down that colleagues use daily.

`CheckInactiveUsers::inactiveCandidates()` therefore excludes owners whose team still has a member that logged in within `INACTIVE_AFTER_DAYS`. Keep that guard in place, and apply the same reasoning to anything else that deletes a user.

Only users purged after inactivity (`app:purge-pending-deleted-users`, `archiveOnForceDelete()`) are archived in `deleted_models`, and only `UserBase::ARCHIVED_ATTRIBUTES` (name, email, created_at) as the address list for announcements to former users. Users who asked for their deletion (profile, admin "Delete permanently") are erased without archive. The archive is pruned after `deleted-models.prune_after_days` and cannot restore a user (teams and stats are gone), recovery works through `app:dump-user-recovery` from a backup.

A soft-deleted user is blocked from logging back in (`FortifyServiceProvider`), and the password broker cannot find them either. They are told so explicitly, but **only once they have proven ownership with the correct password** — the generic "credentials do not match" would otherwise read as a forgotten password and lose a still restorable account, while an unconditional message would be an account enumeration oracle. Keep both halves of that condition when touching the login closure.

Ongoing traffic is deliberately **not** part of that check. Paying customers are already excluded by the active-subscription clause, so what is left is free accounts, and a free account that ignores both warning mails is exactly the abandoned installation the cleanup is meant to remove, no matter how much data its client package still sends. Do not reintroduce an `events_count_monthly` based exemption here.

## Team Switching Redirect

`CurrentTeamController::update()` handles the redirect after a team switch. URLs with team-scoped ids must not redirect back to the same path, because the id belongs to the old team. Current rules (ids are public uuids, legacy numeric segments are matched too):

- `/teams/{uuid}...` redirects to `/teams/{newTeamUuid}...`
- `/setup/...` redirects to `RouteServiceProvider::HOME`
- `/{entity}/{uuid-or-numeric-id}...` (default) strips the id segment and redirects to `/{entity}`; non-id segments like `/dashboard/metric/{kpi}` stay untouched
- All other paths redirect back unchanged (safe, since `HasTeamScope` re-filters automatically)
