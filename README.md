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

Scheduled jobs are one cron entry now (see [Scheduled jobs](#scheduled-jobs)). Remove the old tools/cron entries.

## Scheduled jobs

Backups, emailed and Discord notifications, approval escalation, the helpdesk SLA check and the other jobs in routes/console.php only run while Laravel's scheduler runs. Every server that installs the app needs this one cron entry for the web server's user (`crontab -e`, or Cron Jobs in cPanel), with the PHP path and project folder of that server:

    * * * * * cd /var/www/Atiera-Hotel-And-Restaurant && php artisan schedule:run >> /dev/null 2>&1

Laravel checks every minute and starts only the jobs that are due. With Docker, run it from the host's cron instead:

    * * * * * cd /path/to/Atiera-Hotel-And-Restaurant && docker compose exec -T app php artisan schedule:run >> /dev/null 2>&1

For a quick local test, `php artisan schedule:work` runs the scheduler in an open terminal until you close it. Settings → System status shows each job's last run, and "Not run yet" or "Late" means the scheduler is not running. See [docs/backups.md](docs/backups.md) for the backup key and restore test.

## Notification emails

Notification emails go out within seconds through Laravel's queue. Set the mail settings in .env (`MAIL_MAILER=smtp`, host, user, password, `MAIL_FROM_ADDRESS`), check them with `php artisan mail:test you@example.com`, and set `APP_URL` to the address people open the app at, because the email's button uses it. Then:

1. Import [database/migrations/20270109_queue_jobs.sql](database/migrations/20270109_queue_jobs.sql) and set `QUEUE_CONNECTION=database` in .env.
2. Keep a worker running: `php artisan queue:work`. Locally (XAMPP), leave it open in a terminal next to the app. On a server, run the same command under Supervisor or systemd so it restarts by itself, and run `php artisan queue:restart` after each deploy.

The scheduler's every-minute `notifications:email` job stays as the backup for anything the worker missed. See [docs/hr3-notifications.md](docs/hr3-notifications.md#email) for who gets what and the sending limits.

## Database upgrades

Docker applies every SQL migration in filename order when it initializes an empty MariaDB volume. For an existing database, use the SQL files in database/migrations and keep the imported migrations as recorded.

The notification upgrades are 20261201_notification_role_alerts.sql, 20261202_hr3_notifications_in_php.sql, 20261203_leave_notifications_in_php.sql, 20261204_claim_notifications_in_php.sql, and 20261205_timesheet_attendance_notifications_in_php.sql. The workforce and attendance correction upgrades include 20261218_hr3_workforce_flow.sql and 20270101_attendance_corrections_one_table.sql.
