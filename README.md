# ATIERA Hotel & Restaurant

ATIERA is a hotel and restaurant ERP: one Laravel 13 app (PHP 8.3, Inertia 3 and React 19) on one MariaDB database,
`atiera_db`. It covers ten departments (HR1 to HR4, CORE1 hotel, CORE2 restaurant, LOG1 logistics, LOG2 fleet, FIN
and ADM) plus shared pages such as approvals, notifications and settings.

## Install it

[docs/setup.md](docs/setup.md) is the one setup guide: XAMPP, the settings in `.env`, loading the database, the
queue worker and scheduler that must keep running, email, the optional parts, a checklist before real staff use it,
updates, and Docker.

## Work on it

    composer install && npm ci          # packages
    npm run dev                         # front end with live reload (or npm run build)
    php artisan test --exclude-testsuite=MariaDB
    npx vp lint && npm run types:check  # JS/TS lint and types
    vendor/bin/phpstan analyse          # PHP types

Every push to main runs these in GitHub Actions (`.github/workflows/ci.yml`), plus a fresh database install on
MariaDB and the database tests. [CLAUDE.md](CLAUDE.md) has the coding conventions.

## Layout

- app/, routes/, resources/ hold the Laravel code, one folder per department ([docs/folder-map.md](docs/folder-map.md),
  [docs/architecture.md](docs/architecture.md)).
- database/ holds the schema snapshot, the dated SQL migrations, Laravel migrations and the demo seeds.
- public/ is the web root; python/face_service is the clock-in face service.
- docs/ explains each department and feature. docs/archive/ keeps finished plans and records, including
  [Laravel13.md](docs/archive/Laravel13.md), the page-by-page record of the move from the old PHP app.
