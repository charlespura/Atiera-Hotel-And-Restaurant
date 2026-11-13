# Public-folder deployment

The server should expose `public/` as its document root. The rest of the project is private PHP source, configuration, dependencies, build tooling, or runtime storage. PHP can include files outside the document root; the browser cannot request them from that host.

## Folder layout

```text
app/                 Shared PHP controllers, services, middleware and helpers
bootstrap/           Paths and protected-page initialization
config/              Private configuration and database connections
  database/          Main, employee and legacy superadmin connections
  legacy/hr3/        Existing SSO connection helpers
public/              The web root
  index.php          Login adapter
  api/               Existing web integration endpoints
  mobileAppApi/      Existing mobile endpoints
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

Other existing admin, attendance, integration and help folders also moved under `public/`. Their names and URL paths remain the same. The old `NeedTOadd.md` guide is now `docs/improvement-guide.md`.

## XAMPP virtual host

1. Install dependencies from the project root:

   ```sh
   composer install
   composer install --working-dir=lib/shift
   npm ci
   npm run build:css
   npm test
   ```

2. Adapt [apache-vhost.conf](apache-vhost.conf) to your project directory and hostname. Include it in your Apache virtual-host configuration and ensure `mod_rewrite` and PHP are enabled. If using `atierahr3.local`, add `127.0.0.1 atierahr3.local` to your machine's hosts file. These machine-level files are not changed by this repository update.
3. Check Apache configuration using XAMPP's `httpd -t`, then restart Apache. Open `http://atierahr3.local/`. Existing URLs look like `/user/profile.php`; the URL does not contain `public/`.
4. Keep `.env`, service-account JSON files and private connection configuration in their existing project-root locations. Give PHP write access to `storage/` and the existing upload directories it uses.

The example denies the private project directory and grants access only to `public/`. On shared hosting, point the domain's document root at the deployed project's `public/` directory and deploy the private directories alongside it. Copying only `public/` will omit required application code.

## Existing localhost URL

If XAMPP still serves its normal `htdocs` directory, `http://localhost/AtieraHr3/` continues to work through the repository `.htaccess`. It rewrites requests into `public/`, protects private paths, and preserves request methods and query strings. Apache must allow `.htaccess` overrides for that installation. The preferred production setup is a document root pointed directly at `public/`.

The `public/.htaccess` rules disable directory listings, reject hidden files and private paths, block executable extensions in existing media directories, and preserve old CSS and QR-code URLs. PHP's built-in server does not apply these rules; use Apache when checking deployment access controls.

## Paths, jobs and uploads

- `hr3_path('config/database/main.php')` resolves a private project file.
- `hr3_public_path('assets/css/app.css')` resolves a browser file on disk.
- `hr3_storage_path('reports/report.csv')` resolves a private runtime artifact.
- `hr3_url('user/profile.php')` creates a browser URL using the installation's current prefix.
- `hr3_navigation_base_path($_SERVER, HR3_ROOT)` resolves the current installation's URL prefix, including subfolder and alias installations.

These filesystem helpers do not create browser URLs. Existing relative links, form targets, API paths and stored attachment paths remain relative to the same web root as before. Shared CSS, JavaScript, chatbot navigation and demo media use the new filesystem paths.

Update any external scheduled email command to `php /path/to/AtieraHr3/tools/cron/email_notifications.php`. The former web path `settings/cron_email_notifications.php` is no longer exposed. The legacy shift exporter's Composer files and installed vendor tree moved together to `lib/shift/`; dependency versions are unchanged.

`public/` means web-accessible, not logged-in-only. Protected PHP pages still enforce their existing session and role checks. Images and existing uploads retain their previous direct-download behavior. This migration does not add authentication to uploaded documents; confidential attachments require private storage and an authorized download handler.

## Verify an Apache deployment

Run the offline tests and PHP lint first. To check a local Apache instance without opening application databases or contacting integrations:

```sh
HR3_HTTP_BASE_URL=http://atierahr3.local node --test tests/public-root.test.cjs
```

For the existing XAMPP layout:

```sh
HR3_HTTP_BASE_URL=http://localhost/AtieraHr3 node --test tests/public-root.test.cjs
```

The HTTP checks verify public assets and legacy asset paths, guest GET/POST redirects, bookmark query strings, rejection of POSTs to the legacy shell, missing pages, private configuration/source/dependency paths, and blocked executable upload paths. They do not submit authenticated business actions. Full logged-in database, mobile-client and external-service workflows still need a configured application environment.
