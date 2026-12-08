# Shared interface and themes

The application keeps its existing module URLs and database code. Shared presentation files now have dedicated locations. See [project architecture](architecture.md) for request handlers, dependencies and runtime storage:

```text
app/
  Http/Controllers/         Root URL handlers, including login and legacy redirects
  Middleware/              Existing active-account checks
  Support/                 Navigation, page responses, authentication, JSON and sync helpers
bootstrap/
  paths.php                Root/storage paths and writable PDF cache selection
  app.php                  Protected-page session and inactivity checks
config/
  assets.php               Ordered manifest of shared browser assets
  database/                Main and employee connection configuration
  keyboard-shortcuts.php   Shortcut definitions
resources/
  css/tailwind.css         Tailwind source, defaults and finite dynamic classes
  views/
    auth/                  Login and verification markup
    components/            Chatbot, connection status and fullscreen control
    layouts/               Sidebar wrapper, navigation and account header
    partials/              Asset loader, search, accessibility and other shared UI
assets/
  css/
    tailwind.css           Generated Tailwind stylesheet
    theme.css             Palette, status colors and utility adapters
    app.css               Cards, forms, tables and module tabs
    auth.css              Sign-in and verification dialogs
    components.css        Actions, icon fields, table and modal surfaces
    sidebar.css           Sidebar, native page spacing and mobile navigation
  vendor/
    jquery/               jQuery 3.7.1, loaded once for every page
    datatables/           DataTables 2.3.8 (js + css), loaded once for every page
  js/
    theme.js              Saved theme and cross-tab synchronization
    page-runtime.js       Disposable page script scopes and resource cleanup
    ui.js                 Module tabs, Configure dropdowns and chart colors
    components.js         Dynamic actions, table controls and modal focus
    datatables.js         jQuery DataTables on every list table (see "Data tables")
    table-export.js       PDF / Excel buttons above report tables
    sidebar.js            Collapse, mobile menu, keyboard controls and idle timer
    navigation.js         Persistent shell, content swaps, history and native fallback
    employee-sync.js      Sync countdown, progress and errors
storage/
  cache/mpdf/             Generated PDF cache; ignored runtime files
  reports/                Temporary export files; ignored runtime files
tests/                    Theme, navigation, authentication and component checks
```

Feature folders such as `employee/`, `shift/`, `claims/`, `leave/`, and `timesheet/` render complete PHP pages at their existing URLs. They include `resources/views/layouts/sidebar.php`; eligible workspace navigation fetches the next response and replaces the content beside the persistent sidebar. Each page owns its forms, query parameters and scripts. No iframe or `embed` parameter is used. The former `css/`, `js/`, and `src/` asset locations have been consolidated into `public/assets/` and `resources/`; Apache redirects their known legacy asset URLs.

Every staff page uses the same layout. `hr_head('Title')` in the `<head>` and `hr_shell_open('Module | Page', 'tab-key')` … `hr_shell_close()` in the body (`app/Support/system/hr.php`) print the sidebar, the page heading (`#main-content-title`), the account header, the module tabs from `hr_module_tabs_config()` and flash messages, inside `<main class="hr-page">`. Page content uses the shared classes: `hr-card`/`hr-card-title` panels, `hr-stat` tiles, `hr-input`/`hr-label` fields, `hr-alert-*` messages, `hr-badge-*` status pills, `ui-button-*` buttons, `ui-action-*` row actions, `ui-table` inside `ui-table-scroll`, and `ui-modal`/`ui-modal-panel` dialogs. Avoid per-page Tailwind colours, borders and padding for these elements, and avoid putting cards inside a whole-page card. The Claims pages behind the money password keep their own header row for the verification controls, but use `hr-page` and the same classes.

Protected module documents require `bootstrap/app.php` before running request handlers or sending HTML. It starts the session, enforces authenticated access and inactivity expiry, and runs the existing account-active check once. The sidebar includes the same idempotent bootstrap as a fallback; access checks do not depend on rendering navigation.

Root `app-shell.php` preserves saved bookmarks with a temporary HTTP 302 redirect to a native page. `app/Support/system/navigation.php` resolves only existing, explicitly listed UI documents and rejects external URLs, traversal, non-PHP files, and API or mutation-only endpoints. It preserves filters and anchors, removes obsolete `embed` parameters, and uses the dashboard for invalid destinations. Bare filenames resolve only when they identify one listed document. Legacy POST requests receive HTTP 405 rather than losing their submitted body during a redirect. The hosting prefix supports both `/AtieraHotelAndRestaurant` under XAMPP and serving the project as the document root.

The sidebar, mobile controls, global search and chatbot keep their existing DOM and JavaScript instances during partial navigation. Theme and collapse state remain in place, and an open chatbot conversation stays open. The page's header, forms, tables and dialogs are replaced and initialized for the destination. Back/Forward update the content and restore its scroll position; Reload still opens the current PHP URL as a new document. Fullscreen can remain active during a content swap because the document stays the same. Entering fullscreen still requires a user gesture, and native document navigation follows browser fullscreen behavior.

## Navigation lifecycle

`app/Support/system/page-response.php`, started by the protected bootstrap, prepares complete shared-shell HTML for `navigation.js`. It marks page scripts as `application/x-hr-page`, records external script URLs and marks page-specific styles. The route allowlist comes from `app_navigation_pages()` in `app/Support/system/navigation.php`; adding an API, mutation or download handler to that list is inappropriate.

`navigation.js` enhances same-origin allowlisted UI links and GET filter forms. It checks the final response before replacing `.app-page-content`, including older pages whose panels sit outside `<main>`. It updates the title, address, active links, focus and loading announcement. Standard anchors stay usable for modified clicks and opening another tab. Global search, keyboard shortcuts and notification navigation use `HRNavigation.navigate(url)` with native fallback.

POST/upload forms, mutation and download queries, external/new-tab links, logout and standalone authentication/clock pages use ordinary navigation. Use `data-native-navigation` on a link or form that needs explicit native behavior. If authentication redirects, verification gates or errors produce a response without the expected workspace content, the browser opens that destination normally. Failure recovery can bypass enhancement for one request.

Existing AJAX approvals, deletions and other actions keep their own handlers and responses; the navigation layer does not turn those requests into page visits.

`page-runtime.js` executes a page's classic scripts in document order inside one disposable scope. Existing DOM-ready callbacks and inline event handlers retain access to that scope, including handlers inserted later. Common libraries are reused across visits. Leaving the page cancels tracked requests, timers and observers, removes its listeners and temporary globals, destroys registered DataTables/Select2/chart instances and stops tracked media/resources. Page-specific styles are replaced too. The persistent shell has a separate lifetime.

Shared module controls expose `HRModuleUI.refresh()` and refresh on the document's `hr:navigation:complete` event. The event detail contains `url` and `content`. Page-specific resources requiring additional teardown should listen to `hr:page-dispose` on `window`, rather than relying only on `beforeunload`:

```js
window.addEventListener('hr:page-dispose', () => {
  customWidget.destroy();
});
```

Keep page initialization in its feature scripts and ensure it can run on each visit. Keep persistent controllers in `config/assets.php`; do not manually reload the shared assets from a page script. Documents using `<script type="module">` retain native navigation until their initialization is integrated deliberately.

## Theme behavior

`localStorage.theme` stores an explicit `light` or `dark` choice. The controller migrates the older `app-shell-theme` preference and the theme cookie, and keeps those values synchronized for older pages. With no saved choice, it follows the operating system. An explicit choice takes priority over the operating system on subsequent visits.

`html` and `body` receive `data-theme`, `.dark`, and `.theme-light`/`.theme-dark` consistently. Changes propagate to other tabs, and each new PHP document restores the saved preference. Repeated loader includes emit assets once per request. Shared asset URLs include a modification-time version, including the compiled Tailwind stylesheet. The loader emits that stylesheet first, followed by the shared theme and component adapters.

Use the shared API instead of implementing another controller:

```js
HRTheme.get();
HRTheme.set('dark');
HRTheme.toggle();
window.addEventListener('themeChanged', event => {
  console.log(event.detail.theme);
});
```

Authenticated pages use the sidebar's single theme button; do not add another to the account header or module tabs. Standalone pages can use `type="button"` and `data-theme-toggle`; an optional child with `data-theme-label` receives the next mode's label. The controller supplies the button's accessible label, title, and pressed state. Paired SVG icons use `data-theme-icon="sun"` and `data-theme-icon="moon"`.

## Adding or updating a page

Start the session and perform request handling before sending HTML. Keep `<!DOCTYPE html>` before all markup. For a protected feature page one directory below the project root, require `bootstrap/app.php` before request handling. Inside `<head>`, include the shared assets using the path appropriate to that page:

```php
<?php require __DIR__ . '/../resources/views/partials/assets.php'; ?>
```

The loader reads `config/assets.php`, which defines shared asset order, and emits each asset once with a modification-time version. It supplies the compiled Tailwind stylesheet; do not add a browser Tailwind CDN script or a second `public/assets/css/tailwind.css` link. Load page dependencies and a page-specific stylesheet afterward when needed. Shared layouts are partials; do not add another `<html>`, `<head>`, or `<body>` inside a layout fragment. Generated email and PDF strings should keep their own print/email styles and should not contain the web theme loader.

Use `--app-bg`, `--surface`, `--surface-muted`, `--text`, `--muted`, `--border`, `--accent`, and `--accent-soft` for new components. Status tokens provide matching background/text/border pairs for success, warning, danger, info, and purple accents. Use `page-panel`, `filter-panel`, and `stat-card` for the shared spacing and surfaces; `button-primary` supplies the primary action style. The native content container owns the page gutters, including on pages whose body panels follow the header's `main` element.

Add `module-nav` to a module navigation container to share tab styling and active pathname matching. Configure controls use `data-module-nav-toggle`, `aria-controls` pointing to their `.module-nav-menu`, and a `.module-nav-dropdown` wrapper. `ui.js` initializes active links, expanded state, outside-click dismissal, Escape focus restoration, and ArrowDown access, including after content swaps. Keep ordinary anchor URLs and filters; navigation enhancement is handled centrally. Employee sync status stays below the tab row so messages do not stretch its controls.

## Checks

```sh
npm run build:css
npm test
php -l index.php
php -l app/Http/Controllers/Legacy/LegacyShellController.php
php tests/navigation-offline.php
```

Rebuild `public/assets/css/tailwind.css` after adding Tailwind classes and deploy it alongside the PHP files. The installed CLI generates the utilities at build time; browsers never compile Tailwind. Its dark variant follows `data-theme`. Test both an explicit Light choice on a dark operating system and an explicit Dark choice on a light operating system.

`resources/css/tailwind.css` preserves the existing border, focus ring, small radius, blur, shadow, and flex defaults while using Tailwind 4. PHP must use complete utility names, or finite dynamic choices must be declared with `@source inline`. The calendar palette and report status badges are listed there. Use slash opacity modifiers such as `bg-black/50` instead of the removed `bg-opacity-50` utilities. See the [official upgrade guide](https://tailwindcss.com/docs/upgrade-guide) and [source detection documentation](https://tailwindcss.com/docs/detecting-classes-in-source-files).

UI verification used isolated copies of the presentation templates with sample data at desktop and mobile widths. Database-backed sign-in, reCAPTCHA, approvals, exports, and external integrations still need a check in the running local system.

See the [isolated navigation browser checks](../tests/partial-navigation-README.md) for fixture setup and repeatable desktop/mobile navigation tests.

## Employee source availability

`shared/employee/syncEmployee.php` returns JSON for success and failure. An unavailable or malformed upstream response produces HTTP 502; an expired session produces HTTP 401. The navigation shows automatic retry status and a clear message for manual sync attempts. The existing source URL and insert mapping remain in place. DNS or service availability at the HR1 host must be resolved at the source or by configuring its confirmed replacement URL.

`app/Support/employee_sync.php` validates upstream data before opening the employee database. Offline tests inject a transport and verify that an upstream failure never loads the database connection.

## Shared controls

Row actions use `ui-action ui-action-edit` or `ui-action ui-action-delete` plus `data-ui-action="edit"`/`"delete"`. Icon-only controls add `ui-action-icon` and a contextual accessible label. The shared helper supplies local pencil/trash SVGs, including for rows inserted after an AJAX response or table redraw. Keep the existing URL, form submitter, callback and permission checks. Use `ui-button-primary`, `ui-button-secondary`, and `ui-button-danger` with `ui-button` for Save, Cancel, and final Delete controls. A delete link that needs the shared confirmation can use `data-ui-confirm="Delete this record?"`; its original action runs only after confirmation.

Every single-record row Delete uses `ui-action ui-action-delete ui-action-icon`, a contextual `aria-label` and a matching `title`. The shared controller also normalizes labeled Delete controls inserted into tables later, preserving their text and child nodes for accessibility and existing handlers. Row targets are 36px on desktop and 44px on phones. Bulk controls keep their visible labels and counts with `data-ui-action-variant="label"`; confirmation buttons remain labeled `ui-button-danger` actions.

Approval rows use `ui-action-approve` and `ui-action-reject` alongside `ui-action`, with the existing native submit buttons and names. These variants share the Delete action's sizing and use matching status colors in both themes.

Icon fields use a `ui-field ui-field-has-icon` wrapper, `ui-field-icon` decoration, and `ui-input` control. A trailing password button uses `ui-field-has-action` and `ui-field-action`. These selectors support both the original `i` and Lucide's rendered `svg`, and reserve text space explicitly. Normal form grids align at the top; filter buttons can align at the bottom.

Select2's generated selection, search field, results, highlight and clear control use the shared palette in `components.css`. Keep `width: '100%'` when initializing a field that should fill its form column. Attendance pages use the shared `attendance-stat-grid`, `attendance-form-grid` and `attendance-filter-grid` layouts for consistent spacing and responsive columns.

Tables use `ui-table` and an overflow container, with `ui-actions` inside the action cell. Actions headers have sorting disabled, while normal columns keep their ordering. Schedule grids retain their cell borders and colors. Search, entry counts, pagination, and empty rows share theme colors. Focus scrolling reserves space for fixed phone navigation and the assistant button.

### Data tables

Every list table is a jQuery DataTable: search, column sorting, 10/25/50/100 per page and page numbers. jQuery and DataTables are shared assets (`config/assets.php`, `public/assets/vendor/`); a page never adds its own `<script>` for them, because a second jQuery replaces the shared one and drops the plugin. `public/assets/js/datatables.js` sets up the tables after each page (first load and every in-app page change) and releases them when the page is left.

- **Automatic.** A `<table>` with a `<thead>` and one `<tbody>` becomes a DataTable. The PHP order is kept until someone clicks a column. A "No records" row (one cell spanning the table, e.g. `hr_empty()`) becomes the empty message. Rows that page JavaScript adds, removes or replaces are copied into the DataTable.
- **Left plain automatically:** tables with group/subtotal rows (a spanning cell between data rows) or `rowspan`; data-entry grids (mostly inputs); tables inside one big `<form>` whose rows hold inputs (rows on other pages would not be submitted); tables in dialogs, nested tables, tables without a header row, and schedule grids (`data-ui-table-grid`).
- **Opt out:** `data-no-datatable` on the table or a parent. Used for financial statements, the account ledger (running balance), the BIR 1601-C lines, the POS ticket, rosters and print grids.
- **Settings per table:** DataTables' own attributes, e.g. `data-page-length="25"`, `data-order='[[2,"desc"]]'` on the table, `data-orderable="false"` on a `<th>`. Actions/Options columns are not sortable. A page may still call `$('#t').DataTable({...})` itself (drawCallback, column filters); that replaces the automatic setup.
- **Big lists are server-side:** the audit trail, user log, attendance records, journal entries, View schedules and Notification management. The table gets `data-dt-server="<?= hr_e(hr_self($query + ['dt' => 1])) ?>"` and the page answers `?dt=1` before any HTML with `hr_dt_query()` / `hr_dt_send()` (`app/Support/system/datatables.php`). The page keeps its own filters and permission checks; the request names columns by number and only the SQL listed by the page is used. `data-dt-form="#filters"` also sends that form's fields (View schedules uses it for its filter row). `hr_dt_query()` takes an optional `$prepare` callback for lookups done once per page (Notification management's names).
- Small tables hide what they do not need: one page of rows shows no page-size menu or pager, five rows or fewer no search box.

Wide timesheet rows scroll inside `.timesheet-table-viewport`; search, page size and pagination stay outside it. Date ranges and durations keep their readable width as browser zoom reduces available space.

The 15-day timesheet review uses `.timesheet-periods-*` styles and shared approval/view actions. Keep action groups inside a normal table cell; making the cell itself flex breaks row alignment. Period rows stack on phones, while employee details scroll inside the labeled dialog. Closing or changing a period cancels its pending details request; failed requests offer a retry. Approval forms retain their existing POST field names and period values.

Schedule expansion moves the live table together with its scroll container and restores its exact original position on close. The expanded schedule and note dialog render at body level so notes can open above the schedule. Keep the expanded header and Close control outside the scrolling rows. The assistant uses its own `chatbot-expanded` state for viewport sizing; avoid adding competing Tailwind size or scale utilities to its root element.

Existing custom dialog overlays use `ui-modal` and `data-ui-modal`, with a labeled `ui-modal-panel` and optional `ui-modal-header`/`ui-modal-footer`. Mark the existing cancel/close control `data-ui-modal-close`; its handler still performs cleanup such as stopping camera tracks. The shared controller traps focus, makes the background inert, dismisses ordinary dialogs with Escape or backdrop clicks, and restores opener focus. Delete confirmations initially focus Cancel. Verification dialogs use `data-ui-modal-static` to retain their explicit access flow. SweetAlert keeps its own focus behavior above page dialogs. Image and wide-table dialogs retain dedicated sizing.

The four claims password/NFC gates share the `ui-verification-*` presentation classes. Method buttons expose their selected state with `aria-pressed`; their existing handlers still own verification and NFC polling.
