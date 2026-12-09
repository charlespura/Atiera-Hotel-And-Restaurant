# ATIERA Hotel & Restaurant

The Laravel 13 migration is underway on the laravel-13 branch. The current application lives in legacy/ and remains available through the Laravel public entry point while pages move in phases.

## Run the migration branch with Docker

In the separate laravel-13 checkout, copy .env.example to .env and set these values for a preview alongside main.

    APP_URL=http://localhost:8090
    HR3_HTTP_PORT=8090
    HR3_DB_PORT=3311
    HR3_PMA_PORT=8082

Run the preview with its own Compose project and MariaDB volume.

    docker compose -p atiera-laravel13 up --build -d

Open http://localhost:8090. The container creates an APP_KEY when needed. Keep the same HR_DATA_KEY when using a copy of an existing database so the encrypted fields are readable.

For an in-place upgrade, the default Compose project name reuses the existing MariaDB volume. Back up the database before applying the Laravel migrations. Container startup leaves those migrations for a separate deployment step.

Rebuild the Docker image after frontend source changes; Node 22 builds the Vite assets as part of the image.

## Commands

Run each PHP and Composer command inside the app container:

    docker compose -p atiera-laravel13 exec app php artisan route:list
    docker compose -p atiera-laravel13 --profile test run --rm --no-deps tests

The app image uses PHP 8.3, MariaDB 10.11, Inertia 3, and React.

## Migration layout

- legacy/ contains the original application, database schema, SQL migrations, assets, and tests.
- app/, routes/, resources/, and database/migrations/ contain Laravel code.
- public/legacy.php passes unconverted requests to the existing PHP router.
- Laravel13.md is the migration plan and checkpoint list.

## Legacy database upgrades

Docker applies every SQL migration in filename order when it initializes an empty MariaDB volume. For an existing database, use the SQL files in legacy/database/migrations and keep the imported migrations as recorded.

The notification upgrades are 20261201_notification_role_alerts.sql, 20261202_hr3_notifications_in_php.sql, 20261203_leave_notifications_in_php.sql, 20261204_claim_notifications_in_php.sql, and 20261205_timesheet_attendance_notifications_in_php.sql. The workforce and attendance correction upgrades include 20261218_hr3_workforce_flow.sql and 20270101_attendance_corrections_one_table.sql.
