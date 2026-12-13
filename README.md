# ATIERA Hotel & Restaurant

The laravel-13 branch is the whole system as one Laravel 13 app (PHP 8.3, Inertia 3 and React) on the same atiera_db database as main. Every page has moved and the old PHP app (legacy/) is gone; old page addresses redirect to their new pages. It is ready for review and has not been merged into main.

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

## Layout

- app/, routes/, resources/ hold the Laravel code, one folder per department ([docs/folder-map.md](docs/folder-map.md), [docs/architecture.md](docs/architecture.md)).
- database/ holds the schema snapshot, the dated SQL migrations, Laravel migrations and the demo seeds.
- public/ is the web root; python/face_service is the clock-in face service.
- Laravel13.md is the record of the move, page by page.

## Moving an existing install off legacy/

An older checkout of this branch may still have files under legacy/ that Git does not track (.env, uploads, backups, private staff files). Pulling leaves them there; Git ignores the folder. Run `php artisan atiera:move-legacy-files` to see what would move, then `php artisan atiera:move-legacy-files --apply` (it copies, checks each file, removes the old copy and never overwrites). Copy any settings you still need from legacy/.env into the root .env, then delete legacy/. If the face service starts by itself on your Mac, run python/face_service/install-autostart.sh again once.

Scheduled jobs are one cron entry now: `* * * * * php /path/to/artisan schedule:run`. Remove the old tools/cron entries.

## Database upgrades

Docker applies every SQL migration in filename order when it initializes an empty MariaDB volume. For an existing database, use the SQL files in database/migrations and keep the imported migrations as recorded.

The notification upgrades are 20261201_notification_role_alerts.sql, 20261202_hr3_notifications_in_php.sql, 20261203_leave_notifications_in_php.sql, 20261204_claim_notifications_in_php.sql, and 20261205_timesheet_attendance_notifications_in_php.sql. The workforce and attendance correction upgrades include 20261218_hr3_workforce_flow.sql and 20270101_attendance_corrections_one_table.sql.
