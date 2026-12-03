---
name: release
description: "SimpleStats releases and deploys. Use when deploying the SaaS, tagging or publishing a GitHub release of the app or a client package (laravel-client, php-client, Statamic addon, Rust or Go client), writing release notes, touching CHANGELOG.md, picking the version bump, or after a deploy that adds public pages."
---

# Releases and Deploys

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


#### Client Package Updates

1. Test across all supported Laravel versions
2. Update composer.json version constraints
3. Write the release notes (`gh release create --notes-file`), never a `CHANGELOG.md` entry
4. Tag release on GitHub

**Never move or force-push a published tag** in any package repo. Packagist treats published stable versions as immutable: once it has read a tag, a changed reference is blocked and the version keeps pointing at the old commit. Fix forward with a new version instead.


#### Releasing the Statamic Addon

The Statamic addon (`packages/simplestats-io/statamic-addon`) is the one package with a build step: its Control Panel assets (`resources/dist`) are gitignored on `main` and must be part of the tagged commit, otherwise customers install a version without JS/CSS. **Never release it with `gh release create`** (that tags plain `main`, without the dist). Release it through its `release.yml` workflow:

1. `gh workflow run release.yml -R simplestats-io/statamic-addon -f version=vX.Y.Z`: builds the assets, commits them on a detached commit, pushes the tag **once** on that commit and creates a **draft** release with generated notes.
2. Review the draft, then publish it yourself: `gh release edit vX.Y.Z -R simplestats-io/statamic-addon --notes-file notes.md --draft=false`. Publishing by hand matters: a release created by the workflow's `GITHUB_TOKEN` does not trigger `update-changelog.yml`, a release published with your own token does.

Why: the old `build-dist-on-tag.yml` built the dist after the tag push and then force-moved the tag onto the dist commit. Packagist had already read the original tag, so v1.2.0 was published without assets and the moved tag was rejected (fixed with v1.2.1, v1.2.0 deleted on Packagist). laravel-client and filament-plugin have no build step and are released normally.
