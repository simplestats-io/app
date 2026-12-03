---
paths:
  - 'app/Mail/**'
  - 'app/Notifications/**'
  - 'app/Jobs/Send*.php'
  - 'resources/views/emails/**'
  - 'app/Services/LifecycleMailService.php'
  - 'app/Console/Commands/SendLifecycleMails.php'
  - 'app/Http/Controllers/LifecycleMail*.php'
  - 'app/Filament/**'
  - 'notes/announcements/**'
  - 'app/Concerns/RetriesDelivery.php'
---

# Mails, Lifecycle Mails and Announcements

## Outgoing Mails Are Queued With Retries

Every mail of the app goes through the queue and is retried (`App\Concerns\RetriesDelivery`: 3 tries, backoff 60s/300s). A mail sent inside a web request or a command loop is lost on an SMTP error, and in a loop it also aborts every mail after it. `tests/ArchTest.php` enforces this:

- **Mailables and notifications that need no team context** implement `ShouldQueue` and use `RetriesDelivery`. Send them with `->queue()` / `notify()`; a `ShouldQueue` mailable is queued even by `->send()`, so tests assert with `Mail::assertQueued()`.
- **Mails that render team-scoped data** (project alerts, project reports, lifecycle mails) are not queued themselves. An id-only job sends them: `SendProjectAlert`, `SendProjectReport`, `SendLifecycleMail`. `SerializesModels` would restore team-scoped models (and run their team scope) in the worker before any job code runs, with no team context or the stale auth of the worker's previous job; stats models with their `(id, project_id)` key cannot be restored at all. The job loads its models itself (`withoutGlobalScopes()` / `withoutGlobalScope('team')` for the lookup) and sets the team context. The arch test allows these notifications only inside their job (`toOnlyBeUsedIn`) and lists them in `->ignoring()`. `AnnouncementMail` is the same kind of exception: `SendAnnouncementToUser` is the queued, retried unit.
- **A job that sets the team context must not leave it behind.** Laravel restores `Context` per job from the dispatch-time payload, but auth and the timezone switched by `ensureTeamTimezone()` stay in the worker. Wrap the work in `AppHelper::actingForTeam($teamId, $actor, fn () => ...)`, which restores both. `SendProjectAlert` is the exception: it stays on the `ingest` queue, whose jobs all set their own context.
- **Act as the project, not the recipient,** when a mail renders a project's stats (`actingForTeam($project->team_id, $project, ...)`). A member's `current_team_id` may belong to another team, and `ensureTeamTimezone()` and `CacheHelper` resolve through `auth()->user()->team`.
- **Never send twice from the scheduler:** lifecycle mails claim their `lifecycle_mails` row before queueing (the claim is released when the push itself fails). Reports are `ShouldBeUnique` per `user_notifications` row, re-check frequency, tracking settings, project access and the already sent period in the job (a backlog can outlast the hourly scheduler), and write `sent_at` only after the mail left, so a report that failed for good goes out with the next hourly run of the same period. A retry after SMTP accepted the mail can still repeat it (at-least-once). Reports have `$timeout = 80`, below the 90s `retry_after` of the redis connection.
- Framework mails are queued too: the password reset mail via `UserBase::sendPasswordResetNotification()` (`ResetPasswordNotification`), the verification mail via `QueuedVerifyEmailJob`.
- Mails queued from a job that already set `Context` team_id (the data import mails in `ProcessDataImportJob`) carry that context in their payload, which is why their `SerializesModels` restore of the team-scoped `DataImport` works.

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
