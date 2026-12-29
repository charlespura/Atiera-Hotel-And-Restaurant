# Setting up ATIERA Hotel & Restaurant

This is the one guide for installing ATIERA, on a laptop with XAMPP, with Docker, or on a server. Follow the parts in
order. Each part ends with a way to check it worked.

1. [What you need](#1-what-you-need)
2. [Get the code and build it](#2-get-the-code-and-build-it)
3. [Settings (.env)](#3-settings-env)
4. [The database](#4-the-database)
5. [Open the app](#5-open-the-app)
6. [Keep the two background jobs running](#6-keep-the-two-background-jobs-running)
7. [Email](#7-email)
8. [Optional parts](#8-optional-parts)
9. [Before real staff use it](#9-before-real-staff-use-it)
10. [Updating an install](#10-updating-an-install)
11. [Docker instead of XAMPP](#11-docker-instead-of-xampp)

## 1. What you need

- XAMPP with PHP 8.3 and MariaDB 10.11 or newer (any server with Apache, PHP 8.3 and MariaDB works the same way).
  PHP needs the mysqli, pdo_mysql, mbstring, gd, zip, intl, bcmath, openssl and sodium extensions.
- Composer 2 and Node.js 22 (npm comes with it).
- Git.
- Python 3, only for the face recognition clock-in ([part 8](#8-optional-parts)).

On a Mac, XAMPP's PHP is `/Applications/XAMPP/xamppfiles/bin/php` and its MariaDB client is
`/Applications/XAMPP/xamppfiles/bin/mysql`. On Windows they are `C:\xampp\php\php.exe` and `C:\xampp\mysql\bin\mysql.exe`.
Where this guide says `php` or `mysql`, use those paths if the plain command is not found.

## 2. Get the code and build it

Put the project in XAMPP's `htdocs` folder (or anywhere Apache can read), then build it from the project folder:

```sh
git clone https://github.com/charlespura/Atiera-Hotel-And-Restaurant.git AtieraHotelAndRestaurant
cd AtieraHotelAndRestaurant
composer install
npm ci
npm run build
```

On a server, use `composer install --no-dev --optimize-autoloader` instead.

Check: `php artisan --version` prints Laravel 13, and `public/build/manifest.json` exists.

## 3. Settings (.env)

Copy the example and create the app key:

```sh
cp .env.example .env
php artisan key:generate
```

Then open `.env` and set at least these:

| Setting                                     | What to put                                                                                                                            |
| ------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| `APP_URL`                                   | The address people open, for example `http://localhost/AtieraHotelAndRestaurant` or `https://erp.yourhotel.com`. Email buttons use it. |
| `DB_HOST`, `DB_PORT`                        | `127.0.0.1` and XAMPP's MariaDB port (3306 by default; 3307 if you changed it).                                                        |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | `atiera_db` and a MariaDB account that can use it.                                                                                     |
| `QUEUE_CONNECTION`                          | `database` (already set in the example).                                                                                               |

`APP_TIMEZONE` defaults to Asia/Manila. Next, create the key that encrypts sensitive HR fields (government IDs, bank
numbers, 2FA secrets). It adds `HR_DATA_KEY` to `.env`:

```sh
php artisan atiera:encrypt-sensitive-data --init
```

Keep a copy of `.env` somewhere safe and off the server. Without the same `HR_DATA_KEY`, the encrypted fields of a
database copy cannot be read. Never commit `.env`; Git already ignores it.

Check: `php artisan about` shows your environment, URL and database name.

## 4. The database

Create an empty database named `atiera_db` with the `utf8mb4` character set (phpMyAdmin → Databases, or
`mysql -h 127.0.0.1 -P 3307 -u root -e "CREATE DATABASE atiera_db CHARACTER SET utf8mb4"`). Then load three things, in this order.

**a. The schema snapshot:** `database/schema/atiera_db.sql`.

**b. Every SQL migration in `database/migrations/`, in filename order.** The files are dated, so alphabetical order is
the right order. Each one is safe to run again. On a Mac or Linux:

```sh
mysql -h 127.0.0.1 -P 3307 -u root atiera_db < database/schema/atiera_db.sql
for f in database/migrations/*.sql; do echo "$f"; mysql -h 127.0.0.1 -P 3307 -u root atiera_db < "$f" || break; done
```

On Windows, in PowerShell from the project folder:

```powershell
cmd /c "C:\xampp\mysql\bin\mysql.exe -h 127.0.0.1 -P 3307 -u root atiera_db < database\schema\atiera_db.sql"
Get-ChildItem database\migrations\*.sql | Sort-Object Name | ForEach-Object { $_.Name; cmd /c "C:\xampp\mysql\bin\mysql.exe -h 127.0.0.1 -P 3307 -u root atiera_db < `"$($_.FullName)`"" }
```

Use your own port, and add `-p` after `-u root` if your MariaDB account has a password. One of these files,
`20270109_queue_jobs.sql`, creates the tables the email queue needs, and `20270111_privacy_consents.sql` the one for privacy
answers (without it nobody is asked, and face clock-in recognizes nobody). `20270112_guest_loyalty.sql` adds the loyalty
program; without it the front desk, the POS and the guest account page show an error. The front desk and the POS also need
`20270113_senior_pwd_discount.sql` and `20270114_room_moves.sql`, and every page that writes to the ledger needs
`20270115_month_closing.sql`. Printing a bill or receipt at the POS needs `20270116_bill_prints.sql`, and printing
a hotel bill at the front desk needs `20270117_stay_bill_prints.sql`. The front desk also needs
`20270118_payment_slips_and_bill_emails.sql`, for the payment slips and the bill emailed at check-out.

**c. Laravel's own migrations:** `php artisan migrate`.

**Demo data (optional, for trying the system):** load each file in `database/seeds/` whose name does not end in
`_remove.sql`. It adds demo staff accounts in every department; [docs/full-hr-testing-guide.md](full-hr-testing-guide.md#2-demo-accounts)
lists them. `php artisan demo:operations` adds two months of sample hotel, restaurant and payroll activity on top.
Each seed has a matching `_remove.sql` file, and `php artisan demo:operations --remove` takes the sample activity
out again. Remove all demo data before real staff use the system ([part 9](#9-before-real-staff-use-it)).

Check: the database has at least 170 tables, and `php artisan migrate:status` shows every migration as ran.

## 5. Open the app

**Quick look:** `php artisan serve`, then open http://127.0.0.1:8000. This skips Apache's protection rules, so use it
only on your own computer.

**XAMPP's Apache:** with the project in `htdocs/AtieraHotelAndRestaurant`, open
http://localhost/AtieraHotelAndRestaurant/. The project's `.htaccess` sends every request into `public/`. Apache must
allow `.htaccess` overrides and have `mod_rewrite` on.

**A server or your own hostname:** point the site's document root at the project's `public/` folder. The example in
[docs/apache-vhost.conf](apache-vhost.conf) does this for `atierahr3.local`; [docs/public-root.md](public-root.md)
explains the folder layout. Give the web server's user write access to `storage/` and `bootstrap/cache/`.

Check: the sign-in page loads with its styles, and you can sign in (with a demo account if you loaded the demo data).

## 6. Keep the two background jobs running

Two Laravel processes must run next to the web server. Without them, notification emails, backups, reminders and
approval escalation do not happen.

| Job          | What it does                                                                                                                                                                 | Command                                                      |
| ------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------ |
| Queue worker | Sends each notification email, the final bill of a guest who checked out, the other emails to guests, applicants and new hires, account links and check-up referrals, within seconds.                             | `php artisan queue:work`                                     |
| Scheduler    | Runs the timed jobs in `routes/console.php`: daily backups, reminders, approval escalation, the helpdesk SLA check, and a catch-up email run for anything the worker missed. | `php artisan schedule:work` (local) or a cron entry (server) |

**On your own computer (XAMPP):** run `php artisan dev` in the project folder and leave it open while you use the app. It
starts the web server, the front end, the queue worker and the scheduler together. Without it, open two terminals, one
with `php artisan queue:work` and one with `php artisan schedule:work`.

**On a Linux server:** add one cron entry for the web server's user (`crontab -e`, or Cron Jobs in cPanel), with that
server's PHP path and project folder:

```cron
* * * * * cd /var/www/AtieraHotelAndRestaurant && php artisan schedule:run >> /dev/null 2>&1
```

Run the queue worker under Supervisor so it restarts by itself. A Supervisor program for it,
in `/etc/supervisor/conf.d/atiera-queue.conf`:

```ini
[program:atiera-queue]
command=php /var/www/AtieraHotelAndRestaurant/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=www-data
autostart=true
autorestart=true
stopwaitsecs=60
stdout_logfile=/var/www/AtieraHotelAndRestaurant/storage/logs/queue.log
```

Then `sudo supervisorctl reread && sudo supervisorctl update`. systemd works the same way if you prefer it. After each
update of the code, run `php artisan queue:restart` so the worker loads the new code.

Check: Settings → System status shows each scheduled job's last run. "Not run yet" or "Late" means the scheduler is
not running.

## 7. Email

Every email goes through Laravel Mail. Put your mail provider's settings in `.env`:

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=your-sending-account@example.com
MAIL_PASSWORD=the-app-password-from-your-provider
MAIL_FROM_ADDRESS=your-sending-account@example.com
```

With Gmail, use an app password, not the account's own password, and keep the sending limits in `.env`
(`NOTIFICATION_EMAIL_PER_MINUTE` and the per-recipient limit) under Gmail's limit of about 500 emails a day.

Check: `php artisan mail:test you@example.com` delivers a test email. Then do something that notifies someone, for
example file a leave request, and the approver gets the email within seconds while the queue worker runs.
[docs/hr3-notifications.md](hr3-notifications.md#email) lists who gets which email.

## 8. Optional parts

| Part                          | What to set                                                                                                         | Guide                                             |
| ----------------------------- | ------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------- |
| reCAPTCHA on the sign-in page | `RECAPTCHA_SITE_KEY`, `RECAPTCHA_SECRET_KEY`. Required in production, or every sign-in fails.                       | [docs/login-security.md](login-security.md)       |
| Encrypted backups             | `BACKUP_KEY` (`php artisan backup:tool key` prints one). Keep a copy off the server.                                | [docs/backups.md](backups.md)                     |
| Face recognition clock-in     | `FACE_SERVICE_TOKEN`, then `python/face_service/install-autostart.sh` once. Turn it on in Settings → System Health. | [docs/architecture.md](architecture.md)           |
| AI chatbot                    | `GROQ_API_CHATBOT`.                                                                                                 | [docs/chatbot.md](chatbot.md)                     |
| Discord sign-in and notices   | `DISCORD_CLIENT_ID`, `DISCORD_CLIENT_SECRET`, `DISCORD_REDIRECT_URI`, `DISCORD_BOT_TOKEN`.                          | [docs/hr3-notifications.md](hr3-notifications.md) |
| Sign-in help details          | `ATIERA_SIGN_IN_SUPPORT_EMAIL`, `_PHONE`, `_HOURS`.                                                                 | `.env.example`                                    |

## 9. Before real staff use it

- In `.env`: `APP_ENV=production`, `APP_DEBUG=false`, and an `https://` `APP_URL`.
- Use new values for every key and password in `.env`. Never reuse a value that was ever in this repository or its
  history; see [docs/archive/security-audit.md](archive/security-audit.md#phase-0-stop-the-damage-do-this-first).
- Remove the demo data (the `_remove.sql` seeds and `php artisan demo:operations --remove`). The demo accounts share
  one published password.
- Change the password of the built-in `admin` account, or turn it off once real admins exist.
- Set reCAPTCHA keys and a `BACKUP_KEY`, and run `php artisan backup:run` once to prove a backup restores.
- Confirm the cron entry and the queue worker run (Settings → System status).
- Cache the settings for speed: `php artisan config:cache && php artisan route:cache && php artisan view:cache`.
  Run these again after every change to `.env`.

## 10. Updating an install

Back up the database first (`php artisan backup:run`). Then, in the project folder:

```sh
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
```

Load any new files in `database/migrations/` (the same loop as in part 4 runs them all again safely), then run
`php artisan migrate`, `php artisan queue:restart`, and the cache commands from part 9 if you use them.

**An install from before `legacy/` was removed** may still have files under `legacy/` that Git does not track (.env,
uploads, backups, private staff files). Run `php artisan atiera:move-legacy-files` to see what would move, then
`php artisan atiera:move-legacy-files --apply`. It copies each file, checks it, removes the old copy, and never
overwrites. Copy any settings you still need from `legacy/.env` into the root `.env`, then delete `legacy/` and any old
`tools/` cron entries. If the face service starts by itself on your Mac, run
`python/face_service/install-autostart.sh` again once.

## 11. Docker instead of XAMPP

Docker runs the app, MariaDB and phpMyAdmin together, and loads the schema and every SQL migration the first time it
starts with an empty database. In the project folder:

```sh
cp .env.example .env
docker compose up --build -d
```

Open http://localhost:8080 (phpMyAdmin is on http://localhost:8081). To change the ports, set `APP_URL`,
`HR3_HTTP_PORT`, `HR3_DB_PORT` and `HR3_PMA_PORT` in `.env`. The container creates an `APP_KEY` when needed. Run
Laravel's migrations and other commands inside the app container, for example
`docker compose exec app php artisan migrate`. Rebuild the image after front-end changes.

The `queue` container is the queue worker, so emails go out by themselves. The scheduler from part 6 still needs one cron
entry on the host:

```cron
* * * * * cd /path/to/AtieraHotelAndRestaurant && docker compose exec -T app php artisan schedule:run >> /dev/null 2>&1
```

After an update of the code, rebuild with `docker compose up --build -d`; that restarts the worker too.

## Tests

The PHP tests run on MariaDB, so start it first (XAMPP or Docker). They use the server and login in `.env`, but their own
databases, `atiera_feature` and `atiera_feature_test_<n>`. They never read or change `atiera_db`.

```sh
php artisan test --parallel --testsuite=Feature   # everything
php artisan test tests/Feature/Hr3/Claims         # one folder
```

To also check the SQL the app ran against the installed schema, load `database/schema/` and every migration in a database
named `atiera_db_test`, then:

```sh
mkdir -p /tmp/atiera-sql
ATIERA_SQL_LOG=/tmp/atiera-sql php artisan test --parallel --testsuite=Feature
ATIERA_SQL_LOG=/tmp/atiera-sql ATIERA_MARIADB_TEST=1 php artisan test tests/Database/RecordedSqlTest.php
```
