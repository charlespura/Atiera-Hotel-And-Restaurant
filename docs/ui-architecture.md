# Screen layout and themes

Staff pages are React pages rendered through Inertia inside one persistent layout, so the sidebar, header tools and
chatbot stay mounted while a person moves between pages. [architecture.md](architecture.md) covers what happens on
the server.

## The layout

| Part | Where |
|---|---|
| Page shell | `resources/js/layouts/app-layout.tsx` → `components/shell/shell.tsx` |
| Sidebar | `resources/js/components/shell/sidebar.tsx`: the menu is built from the person's permissions (`auth.permissions`) |
| Header tools | `resources/js/components/header-tools.tsx`: page search, notifications bell, help, table export, full screen, the clock |
| Shared building blocks | `resources/js/components/ui/` (buttons, dialogs, selects, sheets, tooltips…) and `components/erp/` |
| Helpers | `resources/js/lib/` (`format.ts` for money and dates, `table-export.ts`, `form-post.ts`) |

`HandleInertiaRequests` shares what every page needs: the signed-in person, their permissions, flash messages (shown
once at the top of every staff page by `components/shell/frame-message.tsx`), the unread notification count, the server clock and the export settings.

## Themes

Light, dark or system. `HandleAppearance` reads the `appearance`
cookie so the first paint already has the right theme, and `use-appearance` switches it in the browser. Tailwind's
dark variant follows that setting.

## Authentication

Staff sign-in, recovery, password setup, sign-out confirmation and sign-in alerts use Inertia pages under
`resources/js/pages/auth/` with `AuthLayout`. Full-page visits load `resources/views/auth/root.blade.php`
with the existing theme and standalone widgets. Forms submit directly to Laravel so session changes and redirects
load a fresh document.

## Pages with their own document

Sign-in and the legal pages (`auth/*`), the guest website (`booking/*`), the kiosk, the time clock, Live Office and
the ATIERAbot panel are React too, but they do not sit inside the staff shell. Each uses a small root view in
`resources/views/` (`auth/root`, `booking/root`, `standalone/*`) and its own layout (`layouts/auth-layout.tsx`,
`layouts/guest-layout.tsx`). The kiosk is drawn by React (`pages/kiosk/guest.tsx`, `components/kiosk/`).
The time clock and Live Office render their markup once and start their camera or 3D code from `resources/js/lib/`
(`face-clock-python.js`, `live-office.js`, see [live-office.md](live-office.md)), which returns a cleanup function React calls when the page closes; ATIERAbot's
behaviour is `resources/js/lib/chatbot-controller.ts`. These pages use `App\Http\Controllers\StandalonePage`. Only the export download (`exports/ready`) is still plain Blade.
The few pages that load the shared theme scripts list them in `resources/data/page-assets.php`.

## Adding or changing a page

1. Add the page under `resources/js/pages/<dept>/<module>/` and wrap it in `AppLayout` with its breadcrumbs.
2. Use the components in `components/ui/` and the helpers in `lib/` before writing new ones.
3. Link to other pages with the generated route helpers (`resources/js/routes`, Wayfinder) or plain `Link` addresses.
4. Add it to the sidebar where people should find it.

## What every page has

| Basic | Where it comes from |
|---|---|
| Title | the page's row in `resources/data/pages.php`, or `PageTitle` |
| One main button | the page's or form's one main action uses the default `Button`; every other button, and every button repeated in a list, uses `variant="outline"` or `RowAction` |
| Result message, loading, no connection, crashed page | the shell (`frame-message`, `visit-status`, `page-boundary` in `components/shell/`); a page adds nothing |
| Empty list | `DataTable`'s `empty` text, or `EmptyState` for a list that is not a table |
| Error page (403, 404, 419, 429, 500, 503) | `App\Support\ErrorPage` and `pages/shared/error.tsx`; `abort(403, __('Why'))` shows your reason |

## One design

Use the shared pieces from `components/erp`; a page does not draw its own copy.

| Need | Use |
|---|---|
| A section of a page | `Panel` |
| Numbers at the top | `Stats` with `Stat` (give `Stat` an `href` to make the whole tile a link) |
| A list of records | `DataTable`; for a few lines without columns, `List` with `ListRow` |
| Choosing a status above a list | `FilterPills` |
| A small form | `FormModal` |
| A form of more than about five fields | `StepForm`: a few fields per step. It checks each step before the next, and opens the step the server refused |
| Where a record stands | `Steps` |
| A link | `hr-link` |
| An icon PHP names (tabs, dashboard, notifications) | `TabIcon`; add a new name to `components/shell/tab-icon.tsx` |

**Corners and gaps** are set once, at the top of `public/assets/css/components.css`: `--corner-sm`, `--corner`,
`--corner-lg`, `--corner-xl`, `--corner-pill`, `--gap-page`, `--gap-form` and `--pad-card`. A test fails when a shared
style uses a corner size of its own.

**Colours** come from `theme.css` (`--success-text`, `--danger-bg` …) or their Tailwind names (`text-success`,
`text-warning`, `text-destructive`, `text-info`). A fixed colour such as `text-green-700` cannot be read in dark mode.

**On a phone** a `DataTable` of four columns or more shows each row as a card: the first column is the card's title, the
others read "label  value", and empty values are left out. So put what names the record in the first column. Number tiles
stand two in a row.

## Button words

| Say | For | Not |
|---|---|---|
| Save | keeping what was typed, new or changed | Update, Submit, Save changes, Save room |
| Save as draft, Save and … | saving with a second effect the person must know about | |
| Send … | passing it to someone else: Send request, Send for approval | Submit |
| Add / Create | opening a form for, or making, a new record | |
| Delete | removing a record for good | |
| Cancel | closing a form without saving; "Cancel booking" when a record is cancelled | |

`tests/js/page-basics.test.cjs` fails when a button breaks the first three rows, a list repeats a main button, or a shared
style uses its own corner size.

## Checks

```sh
npm run build
npm run types:check
npm run check            # lint and format
npm run test:js
php artisan test --exclude-testsuite=MariaDB
```

Check new screens in both light and dark, and on a phone width, where the sidebar becomes a sheet.
