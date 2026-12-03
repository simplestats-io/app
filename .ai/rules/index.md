# Project Rules Index

Before planning or editing, find the row whose globs match the file's path and read that rule file.

| Applies to | Rule file |
| --- | --- |
| app/Mcp/**, app/Ai/**, routes/ai.php, app/Http/Controllers/OAuth/**, app/Http/Controllers/Ai*.php, app/Providers/FortifyServiceProvider.php, app/Models/Passkey.php, app/Services/Ai/**, config/passport.php, resources/js/Pages/OAuth/**, resources/js/Components/Ai* | .ai/rules/auth-mcp.md |
| packages/simplestats-io/**, app/Http/Controllers/Api/**, app/Validators/**, app/Concerns/HasStatsTracking*.php, app/Services/StatsHitService.php, app/Services/StatsViewIngestService.php, app/Services/StatsViewItemsSanitizer.php, app/Helpers/PagePathHelper.php, app/Services/BotDetectionService.php, config/simplestats-client.php, docs/ingest-api.md, docs/installation.md, docs/query-api.md | .ai/rules/clients.md |
| composer.json, composer.lock, composer.saas.json, composer.saas.lock, scripts/composer-saas.sh | .ai/rules/composer.md |
| resources/js/**, lang/** | .ai/rules/frontend.md |
| app/Services/Gsc/**, app/**/*Gsc*.php, app/Builder/StatsKeywords*.php, docs/google-search-console.md | .ai/rules/gsc.md |
| app/Mail/**, app/Notifications/**, app/Jobs/Send*.php, resources/views/emails/**, app/Services/LifecycleMailService.php, app/Console/Commands/SendLifecycleMails.php, app/Http/Controllers/LifecycleMail*.php, app/Filament/**, notes/announcements/**, app/Concerns/RetriesDelivery.php | .ai/rules/mails.md |
| app/Models/Project.php, app/Http/Requests/ProjectRequest.php, resources/js/Components/Project/**, resources/js/Composables/useUsage*, resources/js/Composables/useFlags*, resources/js/Composables/useProjectFlags* | .ai/rules/project-flags.md |
| Dockerfile, docker-compose.yml, .env.docker.example, config/octane.php, scripts/**, app/Listeners/**, app/Console/Commands/ReloadOctane*.php, public/frankenphp-worker.php, docs/self-hosted.md | .ai/rules/runtime.md |
| app/Builder/**, app/Services/Stats*.php, app/Models/Stats*.php, database/migrations/*stats*, app/Console/Commands/*PageView*.php, app/Jobs/ResolvePendingStatsViews.php | .ai/rules/stats-sql.md |
| app/Models/Team*.php, app/Models/User*.php, app/Models/Campaign*.php, app/Policies/**, app/Concerns/HasProjectAccessScope.php, app/Http/Controllers/Team*.php, app/Http/Controllers/CurrentTeamController.php, app/Http/Controllers/CampaignController.php, app/Http/Requests/Campaign*.php, app/Http/Requests/TeamMember*.php, app/Actions/**, app/Console/Commands/*Inactive*.php, app/Console/Commands/*DeletedUsers*.php, app/Services/AdSpendService.php, app/Http/Middleware/EnsureValidTeamOwner.php | .ai/rules/team-access.md |
