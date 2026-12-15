# Public-folder deployment

The server should expose `public/` as its document root. The rest of the project is private PHP source, configuration, dependencies, build tooling, or runtime storage. PHP can include files outside the document root; the browser cannot request them from that host.

## Folder layout

```text
app/                 Shared PHP controllers, services, middleware and helpers
bootstrap/           Paths and protected-page initialization
config/              Private configuration and database connections
  database/          Main and employee database connections
public/              The web root
  index.php          Login adapter
  api/               Existing web integration endpoints
  employee/          Employee pages and handlers
  user/              Account pages and handlers
  claims/, leave/    Claims and leave pages and handlers
  shift/, timesheet/ Scheduling and timesheet pages and handlers
  config/            Three heartbeat adapters only
  assets/            CSS, JavaScript, browser libraries and demo media
  picture/, uploads/ Existing images and uploads
resources/           PHP views, CSS source and chatbot knowledge
storage/             Private caches, generated reports and backups
lib/                 Bundled Google Authenticator and legacy shift dependencies
vendor/              Root Composer dependencies
node_modules/        Frontend build dependencies
tools/               CLI tools and cron jobs
tests/, docs/        Tests and project documentation
```

Other existing admin, attendance, integration and help folders also moved under `public/`. Their names and URL paths remain the same. The old `NeedTOadd.md` guide became `docs/improvement-guide.md`, which is now archived at `docs/archive/improvement-guide.md`.

## XAMPP virtual host

1. Install dependencies from the project root:

   ```sh
   composer install
   npm ci
   npm run build
   php artisan test --exclude-testsuite=MariaDB
   ```

2. Adapt [apache-vhost.conf](apache-vhost.conf) to your project directory and hostname. Include it in your Apache virtual-host configuration and ensure `mod_rewrite` and PHP are enabled. If using `atierahr3.local`, add `127.0.0.1 atierahr3.local` to your machine's hosts file. These machine-level files are not changed by this repository update.
3. Check Apache configuration using XAMPP's `httpd -t`, then restart Apache. Open `http://atierahr3.local/`. Existing URLs look like `/shared/user/profile.php`; the URL does not contain `public/`.
4. Keep `.env`, service-account JSON files and private connection configuration in their existing project-root locations. Give PHP write access to `storage/` and the existing upload directories it uses.

The example denies the private project directory and grants access only to `public/`. On shared hosting, point the domain's document root at the deployed project's `public/` directory and deploy the private directories alongside it. Copying only `public/` will omit required application code.

## Existing localhost URL

If XAMPP still serves its normal `htdocs` directory, `http://localhost/AtieraHotelAndRestaurant/` continues to work through the repository `.htaccess`. It rewrites requests into `public/`, protects private paths, and preserves request methods and query strings. Apache must allow `.htaccess` overrides for that installation. The preferred production setup is a document root pointed directly at `public/`.

The `public/.htaccess` rules disable directory listings, reject hidden files and private paths, block executable extensions in existing media directories, and preserve old CSS and QR-code URLs. PHP's built-in server does not apply these rules; use Apache when checking deployment access controls.

## Paths, jobs and uploads

- `app_path('app/System/db.php')` resolves a private project file.
- `app_public_path('assets/css/app.css')` resolves a browser file on disk.
- `app_storage_path('reports/report.csv')` resolves a private runtime artifact.
- `app_url('shared/user/profile.php')` creates a browser URL using the installation's current prefix.
- `app_navigation_base_path($_SERVER, APP_ROOT)` resolves the current installation's URL prefix, including subfolder and alias installations.

These filesystem helpers do not create browser URLs. Existing relative links, form targets, API paths and stored attachment paths remain relative to the same web root as before. Shared CSS, JavaScript, chatbot navigation and demo media use the new filesystem paths.

Update any external scheduled email command to `php /path/to/AtieraHotelAndRestaurant/artisan notifications:email`. The former web path `shared/settings/cron_email_notifications.php` is no longer exposed. The shift exporter now uses the project's own Composer install (the second copy in `lib/shift/` was removed on 2026-12-05).

`public/` means web-accessible, not logged-in-only. Protected PHP pages still enforce their existing session and role checks. Images and existing uploads retain their previous direct-download behavior. This migration does not add authentication to uploaded documents; confidential attachments require private storage and an authorized download handler.

## Verify an Apache deployment

Run the test suite first. Then check the Apache rules by hand against the local instance, without signing in:

```sh
curl -sI http://atierahr3.local/ | head -1                                  # 200 or a redirect to the sign-in page
curl -sI "http://atierahr3.local/hr3/leave/assign-leave.php?x=1" | grep -i location   # old address keeps its ?query
curl -sI http://atierahr3.local/.env | head -1                              # 403 or 404, never the file
curl -sI http://atierahr3.local/hr3/claims/uploads/test.php | head -1       # never runs a script in an upload folder
```

For the existing XAMPP layout, use `http://localhost/AtieraHotelAndRestaurant` as the address. Full logged-in
database, mobile-client and external-service workflows still need a configured application environment.
