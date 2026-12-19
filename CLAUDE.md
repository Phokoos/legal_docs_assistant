# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Overview

A legal-documents assistant in early scaffold stage: a fresh Laravel 13 app (PHP ^8.3, Vite 8 + Tailwind 4) in `src/`, run via Docker Compose from the repo root. Only the default skeleton exists so far (one `welcome` route, default `User` model, default users/cache/jobs migrations). The database image is `pgvector/pgvector`, suggesting embeddings/vector search is planned.

## Layout

- Repo root: `docker-compose.yaml`, `docker/` (PHP-FPM and nginx config), `.docker-data/postgres` (DB volume, don't edit).
- `src/`: the Laravel app. All artisan/composer/npm commands run from `src/`.

## Environment

Docker Compose services (project name `legal-docs`): `db` (Postgres 17 + pgvector, port 5432, db `legal_docs`, user `app`), `redis`, `php` (php:8.4-fpm with `pdo_pgsql`, composer; mounts `src/` at `/var/www/html`), `nginx` (app served at http://localhost:9999).

```sh
docker compose up -d
docker compose exec php composer setup        # install, key:generate, migrate, npm install + build
docker compose exec php php artisan migrate
```

`src/.env` points DB at host `db` (so artisan must run inside the `php` container, or change `DB_HOST` to `127.0.0.1` to run on the host). Session, cache and queue all use the `database` driver (Redis is provisioned but not yet used; the `php` image has no phpredis extension), so a queue worker (`php artisan queue:listen`) is needed for queued jobs.

## Commands (from `src/`)

- Dev (server, queue, vite via `artisan dev`): `composer dev`
- Frontend: `npm run dev` / `npm run build`
- Tests: `composer test` (clears config, runs `php artisan test`)
- Single test: `php artisan test --filter=ExampleTest` or `php artisan test tests/Feature/ExampleTest.php`
- Lint/format: `vendor/bin/pint` (add `--test` to check only)

Tests use `phpunit.xml` overrides: in-memory SQLite, array cache/session, sync queue. They do not hit Postgres, so pgvector-specific features won't be exercised by the default test config.

## Notes

- Laravel Boost (dev dependency) is installed. `boost:install` generated `src/CLAUDE.md` / `src/AGENTS.md` (Laravel/PHPUnit/Pint guidelines), `src/.claude/skills/`, `src/.mcp.json` and `src/boost.json`. Read `src/CLAUDE.md` when working on the app code; don't duplicate it here.
- Skills and the Boost MCP config are copied to the repo root (`.claude/skills/`, `.mcp.json`) so they load when Claude Code starts here. The root `.mcp.json` runs `docker compose exec -T php php artisan boost:mcp` (the `php` container must be up). The originals in `src/` are kept because `boost:update` regenerates them there; re-copy `src/.claude/skills/` to the root after running it.
