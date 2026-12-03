---
paths:
  - 'composer.json'
  - 'composer.lock'
  - 'composer.saas.json'
  - 'composer.saas.lock'
  - 'scripts/composer-saas.sh'
---

# Composer Manifests

## Keep `composer.json` and `composer.saas.json` in Sync

The two manifests are maintained by hand, neither is generated from the other. Whenever one changes, decide explicitly and mirror where needed:

- **New package for a shared feature** (available self-hosted, e.g. `laravel/ai` + `laravel/mcp` for the AI assistant): add it to both files with the same version constraint.
- **New saas-only package** (e.g. Spark, Filament, og-image, blog/landing/translation tooling): add it to `composer.saas.json` only, and guard every call site behind `config('app.app_type') === 'saas'` (see `AppServiceProvider`, `app/Models/User.php`).
- **Version bumps of shared packages** (especially security fixes): bump in both files.
- **Exception `simplestats-io/php-client`:** used in both builds, but `composer.json` requires the tagged `^1.1` from Packagist while `composer.saas.json` requires `dev-main` from the path repository (see "Shared and Mirrored Surface Between Backend and Clients" in `.ai/rules/clients.md`). Its versions differ between the two locks on purpose; bump the `composer.json` constraint when A needs a newer C feature.
- **PHP requirement or `config.platform` changes**: mirror them (both are on `php: ^8.3` + platform pin `8.3.32` since `laravel/ai` requires `^8.3`). Also update the requirements lists in `README.md`, `docs/self-hosted.md`, and this file.
- After editing, regenerate the lock that does not belong to your local `vendor/` with `--no-install`, e.g. `composer update <packages> --with-all-dependencies --no-install --no-scripts` for the self-hosted lock while working on the SaaS vendor. Verify the resolved versions of shared packages match between `composer.lock` and `composer.saas.lock`.
