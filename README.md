# ATIERA Hotel & Restaurant

The Laravel 13 migration is underway on the laravel-13 branch. The current application lives in legacy/ and remains available through the Laravel public entry point while pages move in phases.

## Run with Docker

Run docker compose up --build -d

Open http://localhost:8080. The existing MariaDB volume and atiera_db schema are reused. The app does not run Laravel migrations automatically.

For a fresh environment, copy .env.example to .env and set the same HR_DATA_KEY used by the existing data. The container creates an APP_KEY when none is set. Back up the database before running any new Laravel migration.

Rebuild the Docker image after frontend source changes; Node 22 builds the Vite assets as part of the image.

## Commands

Run each PHP and Composer command inside the app container:

    docker compose exec app php artisan route:list
    docker compose --profile test run --rm --no-deps tests

The app image uses PHP 8.3, MariaDB 10.11, Inertia 3, and React.

## Migration layout

- legacy/ contains the original application, database schema, SQL migrations, assets, and tests.
- app/, routes/, resources/, and database/migrations/ contain Laravel code.
- public/legacy.php passes unconverted requests to the existing PHP router.
- Laravel13.md is the migration plan and checkpoint list.
