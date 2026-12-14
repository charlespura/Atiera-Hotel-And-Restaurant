# ATIERA Hotel & Restaurant

The main branch is the whole system as one Laravel 13 app (PHP 8.3, Inertia 3 and React 19) on the atiera_db MariaDB database. The laravel-13 branch has been merged into main, which is now the only working branch. Every page has moved, the old PHP app (legacy/) is gone, and old page addresses redirect to their new pages. Laravel13.md is the record of the move.

## Run it with Docker

In a checkout of main, copy .env.example to .env. The defaults work as they are; set any of these in .env to change the ports.

    APP_URL=http://localhost:8080
    HR3_HTTP_PORT=8080
    HR3_DB_PORT=3307
    HR3_PMA_PORT=8081

Build and start the app, MariaDB and phpMyAdmin.

    docker compose up --build -d

Open http://localhost:8080 (phpMyAdmin is on http://localhost:8081). The container creates an APP_KEY when needed. Keep the same HR_DATA_KEY when using a copy of an existing database so the encrypted fields are readable.

The Compose project is named atierahr3, so an existing install reuses its MariaDB volume. Back up the database before applying the Laravel migrations. Container startup leaves those migrations for a separate deployment step.

Rebuild the Docker image after frontend source changes; Node 22 builds the Vite assets as part of the image.

## Commands

Run each PHP and Composer command inside the app container:

    docker compose exec app php artisan route:list
    docker compose --profile test run --rm --no-deps tests

The app image uses PHP 8.3, MariaDB 10.11, Inertia 3, and React 19.

## Layout

- app/, routes/, resources/ hold the Laravel code, one folder per department ([docs/folder-map.md](docs/folder-map.md), [docs/architecture.md](docs/architecture.md)).
- database/ holds the schema snapshot, the dated SQL migrations, Laravel migrations and the demo seeds.
- public/ is the web root; python/face_service is the clock-in face service.
- Laravel13.md is the record of the move, page by page.

## Moving an existing install off legacy/

A checkout from before legacy/ was removed may still have files under legacy/ that Git does not track (.env, uploads, backups, private staff files). Pulling leaves them there; Git ignores the folder. Run `php artisan atiera:move-legacy-files` to see what would move, then `php artisan atiera:move-legacy-files --apply` (it copies, checks each file, removes the old copy and never overwrites). Copy any settings you still need from legacy/.env into the root .env, then delete legacy/. If the face service starts by itself on your Mac, run python/face_service/install-autostart.sh again once.

Scheduled jobs are one cron entry now: `* * * * * php /path/to/artisan schedule:run`. Remove the old tools/cron entries.

## Database upgrades

Docker applies every SQL migration in filename order when it initializes an empty MariaDB volume. For an existing database, use the SQL files in database/migrations and keep the imported migrations as recorded.

The notification upgrades are 20261201_notification_role_alerts.sql, 20261202_hr3_notifications_in_php.sql, 20261203_leave_notifications_in_php.sql, 20261204_claim_notifications_in_php.sql, and 20261205_timesheet_attendance_notifications_in_php.sql. The workforce and attendance correction upgrades include 20261218_hr3_workforce_flow.sql and 20270101_attendance_corrections_one_table.sql.
