# UIux.md: make laravel-13 look like main

Branch: written for `laravel-13` (Laravel 13 + Inertia + React), which has since been merged into `main`; `main` is
now the only working branch. "Main" below means main's design from before the merge, and the branch checkout and
worktree steps in section 5 no longer apply: work on `main`.
Goal: the screens look like main's old design. The Laravel controllers, routes, permissions and React page logic
underneath stay as they are.

---

## 1. Why this is needed (the merge question)

A merge takes the files from `laravel-13`. On `laravel-13` the old PHP views (`resources/views/layouts/sidebar.php`,
`hr_shell_open()`, `hr_head()`) are gone. The React pages use the Laravel starter-kit look: grey shadcn colours,
Instrument Sans font, a flat sidebar list and breadcrumbs.

So if `laravel-13` went into main today, main would get the starter-kit look and lose its design.
To keep main's design, rebuild that design **inside the React code on laravel-13 first**. This guide shows how.

## 2. The idea in one paragraph

Main's design is a few CSS files plus the HTML class names that main's PHP printed (`hr-card`, `ui-button`,
`ui-table`, `app-sidebar`...). **These CSS files are already in laravel-13**, byte for byte the same as main:

| File in `public/assets/css/` | What it styles | Same as main? |
|---|---|---|
| `theme.css` | colours for light and dark, status colours | yes |
| `sidebar.css` | sidebar, collapse, search, phone top bar and bottom bar | yes |
| `app.css` | page title, cards, forms, tab row (`module-nav`) | yes |
| `components.css` | buttons, row actions, inputs, tables, pop-ups | yes |
| `hr-modules.css` | `hr-card`, `hr-stat`, `hr-badge-*`, `hr-alert-*`, `hr-pills`... | yes |

So the work is:

1. Load those CSS files on the React pages.
2. Make the **shared** React components print main's class names and main's HTML.
3. Then touch up only the pages that draw their own layout.

Because most pages use the shared components, steps 1–3 change most pages at once.

## 3. What I found while checking (read before starting)

| Finding | Why it matters |
|---|---|
| `.env` has **no `APP_NAME` line**, so `config/app.php` falls back to `'Laravel'`. | That is why the sidebar shows "Laravel". Add `APP_NAME` and `VITE_APP_NAME` (step 0). |
| Main's colour names clash with shadcn's. Main's `--muted` is **grey text**; shadcn's `--muted` is a **grey background**. Same clash for `--accent` and `--border`. | If both load, one breaks the other. Remove shadcn's colour values and point Tailwind at main's names (step 1). |
| Dark mode is stored differently. Main: `localStorage.theme` + `data-theme="dark"` on `<html>`. laravel-13: `localStorage.appearance` + an `appearance` cookie + a `.dark` class. | Main's `theme.css` only reacts to `data-theme`. Step 1 makes React write both. |
| Main uses the system font (`ui-sans-serif, -apple-system, "Segoe UI"`). laravel-13 loads Instrument Sans with `@fonts` in `resources/views/app.blade.php`. | Switch the font (step 1). |
| Main's `app.css` has page-wide rules: `body { font-size: 14px }` and `body:not(.auth-page) main { padding: ... }`. | Fine once the React shell prints main's HTML (`<main class="hr-page">`). Until then they can add extra padding. |
| Main's tab list `hr_module_tabs_config()` has **62 modules**, not 34. | Port all 62 (step 2). |
| 166 React pages. Only **10** use the shared `<Page>` wrapper; **139** print their own `<h1>` and wrapper `div`. | The shell will print the title, so every page needs its own `<h1>` removed (step 4, quick per page). |
| 51 pages use the shared `DataTable`; 73 pages write a raw `<table>`. | Restyling `DataTable` fixes 51 at once; the raw tables get `ui-table` by hand. |
| Playwright is not installed. | Needed only for the screenshots in section 10 (optional dev install). |

## 4. Rules for the whole job

- Work on `main` (`laravel-13` has been merged into it). `git pull` first.
- Do not change controllers, routes, Inertia props or permissions. This is a look-only job.
- Change the **inside** of shared components and keep their props, so pages keep compiling.
- One commit per step; in step 4, one commit per department. Push only what passes CI.
- Run prettier only on **new** `.tsx` files (a whole-file reformat of old pages was reverted once).
- Pages that main never had (for example the migration preview) also get main's style.
- Tables: keep the React tables, give them main's look. **No jQuery DataTables.**
- Write a short note for each step in `Laravel13.md`.

---

## 5. Step 0: set up

1. Pull the branch:

   ```sh
   git checkout laravel-13
   git pull --ff-only
   ```

2. Fix the name. In `.env` add (`.env.example` already has both lines):

   ```env
   APP_NAME="ATIERA Hotel & Restaurant"
   VITE_APP_NAME="ATIERA Hotel & Restaurant"
   ```

   Then `php artisan config:clear` and restart `npm run dev`.

3. Open main next to laravel-13 so you can compare. A git worktree gives a second folder with main in it,
   without switching your branch:

   ```sh
   git worktree add ../AtieraMain main
   cd ../AtieraMain
   composer install
   cp ../AtieraHotelAndRestaurant/.env .env   # then fix any value that differs on main
   ```

   Main then opens at `http://localhost/AtieraMain/` through XAMPP. Both use the same `atiera_db` database.
   (Remove it later with `git worktree remove ../AtieraMain`.)

4. Take "before" screenshots of the pages in section 10, in both apps.

---

## 6. Step 1: colours, font and dark mode

**Files:** `resources/css/app.css`, `resources/views/app.blade.php`, `resources/js/hooks/use-appearance.tsx`,
`app/Http/Middleware/HandleAppearance.php`.

### 1a. Load main's CSS on React pages

In `resources/views/app.blade.php`, after `@vite(...)`, link main's files with the same helper the sign-in page uses
(it adds a version number so the browser picks up changes):

```blade
<link rel="stylesheet" href="{{ \App\Support\Asset::v('assets/css/theme.css') }}">
<link rel="stylesheet" href="{{ \App\Support\Asset::v('assets/css/app.css') }}">
<link rel="stylesheet" href="{{ \App\Support\Asset::v('assets/css/components.css') }}">
<link rel="stylesheet" href="{{ \App\Support\Asset::v('assets/css/sidebar.css') }}">
<link rel="stylesheet" href="{{ \App\Support\Asset::v('assets/css/hr-modules.css') }}">
```

Why link them instead of copying: there stays **one copy** of main's design. The Blade pages (Live Office, chatbot,
booking site, kiosk) already read the same files.

These files are not inside a Tailwind layer, so they win over Tailwind classes. That is what we want: main's look wins.

### 1b. Use main's colour names in Tailwind

In `resources/css/app.css`:

1. **Delete** the `:root { ... }` and `.dark { ... }` blocks with the `oklch(...)` values. `theme.css` now gives
   the colours.
2. **Rewrite** the colour lines in `@theme` so every Tailwind/shadcn colour points at main's names:

```css
@theme {
    --font-sans: ui-sans-serif, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;

    --radius-lg: 12px;
    --radius-md: 8px;
    --radius-sm: 6px;

    --color-background: var(--app-bg);
    --color-foreground: var(--text);
    --color-card: var(--surface);
    --color-card-foreground: var(--text);
    --color-popover: var(--surface);
    --color-popover-foreground: var(--text);

    /* main's .ui-button-primary: the same dark blue with white text in both themes */
    --color-primary: #244b85;
    --color-primary-foreground: #fff;

    --color-secondary: var(--surface-muted);
    --color-secondary-foreground: var(--text);
    --color-muted: var(--surface-muted);
    --color-muted-foreground: var(--muted);
    --color-accent: var(--accent-soft);
    --color-accent-foreground: var(--accent);
    --color-destructive: var(--danger-text);
    --color-destructive-foreground: var(--danger-text);

    --color-border: var(--border);
    --color-input: var(--border);
    --color-ring: var(--accent);

    --color-sidebar: var(--surface);
    --color-sidebar-foreground: var(--text);
    --color-sidebar-primary: var(--accent);
    --color-sidebar-primary-foreground: #fff;
    --color-sidebar-accent: var(--accent-soft);
    --color-sidebar-accent-foreground: var(--accent);
    --color-sidebar-border: var(--border);
    --color-sidebar-ring: var(--accent);

    /* charts: main's status colours */
    --color-chart-1: var(--accent);
    --color-chart-2: var(--success-text);
    --color-chart-3: var(--warning-text);
    --color-chart-4: var(--purple-text);
    --color-chart-5: var(--danger-text);
}
```

3. Change the dark variant so Tailwind's `dark:` classes follow main's switch:

```css
@custom-variant dark (&:where([data-theme='dark'], [data-theme='dark'] *));
```

Main's colours for reference (from `public/assets/css/theme.css`):

| Name | Light | Dark | Used for |
|---|---|---|---|
| `--app-bg` | `#f4f6fa` | `#0c1220` | page background |
| `--surface` | `#ffffff` | `#151e2f` | cards, sidebar |
| `--surface-muted` | `#eef2f7` | `#1c283b` | table header, search box |
| `--text` | `#17243b` | `#e6edf7` | text |
| `--muted` | `#5c6c82` | `#a6b4c8` | grey text |
| `--border` | `#dce3ed` | `#2a384d` | lines |
| `--accent` | `#244b85` | `#94b9f4` | links, active item |
| `--accent-soft` | `#eaf0fa` | `#223656` | active background |

### 1c. Font

- Remove `@fonts` from `resources/views/app.blade.php` (it loads Instrument Sans).
- The `--font-sans` line above gives main's system font.
- In the same file, change the inline first-paint colours to main's: `html { background-color: #f4f6fa }` and
  `html[data-theme="dark"] { background-color: #0c1220 }`.

### 1d. Dark mode uses main's setting

Main's rule (from `docs/ui-architecture.md` on main): `localStorage.theme` holds `light` or `dark`. With nothing saved,
follow the computer's setting. `<html>` gets `data-theme`, the `.dark` class and `.theme-light`/`.theme-dark`.
Other open tabs follow along.

Change `resources/js/hooks/use-appearance.tsx`:

- Read and write the key `theme` (read the old `appearance` key once and copy it over, so nobody loses their choice).
- In `applyTheme()` set all of them:

  ```ts
  const root = document.documentElement;
  root.dataset.theme = isDark ? 'dark' : 'light';
  root.classList.toggle('dark', isDark);
  root.classList.toggle('theme-dark', isDark);
  root.classList.toggle('theme-light', !isDark);
  root.style.colorScheme = isDark ? 'dark' : 'light';
  ```

- Listen to the `storage` event so other tabs change too, and fire `themeChanged` on `window` like main's `HRTheme`
  (the Blade chatbot and Live Office listen for it).
- Keep writing the cookie so the server can set the right theme on the first paint. Update the inline script in
  `app.blade.php` and `HandleAppearance.php` to set `data-theme` too.

Main has **one** theme button, in the sidebar. Put the toggle there (step 2) and keep the Appearance setting page.

**Check:** a page with only step 1 done should already have main's colours, font and dark mode, still with the old
sidebar.

**Commit:** `feat(ui): main's colours, font and dark mode on React pages`

---

## 7. Step 2: sidebar and top bar

The goal is main's exact HTML, so `sidebar.css` and `app.css` style it with no new CSS.

**Replace:** `components/app-sidebar.tsx`, `components/app-sidebar-header.tsx`, `layouts/app/app-sidebar-layout.tsx`.
**Add:** a folder `resources/js/components/shell/`:

| New file | Copies main's | Main's classes |
|---|---|---|
| `shell.tsx` | the page frame from `hr_shell_open()` | `body.app-page`, `.app-page-layout`, `.flex-1`, `<main class="hr-page">` |
| `sidebar.tsx` | `resources/views/layouts/navigation.php` | `app-sidebar`, `sidebar-brand`, `sidebar-toggle`, `sidebar-navigation`, `sidebar-section`, `sidebar-section-code`, `sidebar-link is-active` |
| `sidebar-search.tsx` | `partials/global-search.php` | `sidebar-search`, `sidebar-search-shortcut` |
| `page-header.tsx` | the heading row in `hr_shell_open()` | `hr-shell-header`, `#main-content-title` |
| `module-tabs.tsx` | `hr_module_tabs()` | `module-nav`, `module-nav-dropdown`, `module-nav-menu` (the Configure menu) |
| `mobile-bar.tsx` | phone top bar | `mobile-page-bar`, `mobile-menu-button`, `mobile-menu-overlay` |
| `bottom-nav.tsx` | phone bottom bar | `bottom-nav`, `bottom-nav-item active` |

The header tools you already have (`HeaderSearch`, `HeaderClock`, `NotificationBell`, `HelpLink`, `FullscreenButton`
in `components/header-tools.tsx`) move into `page-header.tsx` on the right side, like main's account header.

### 2a. Sidebar data comes from PHP (one list, with permissions)

Today the sidebar list is hard-coded in `app-sidebar.tsx` as one flat list. Main groups it by department with a code
in front: `Workspace`, `HR1 · Talent Acquisition`, `HR2 · Talent Development`, `HR3 · Workforce`,
`HR4 · Compensation and HCM`, `ADM · Administrative`, `CORE1 · Hotel`, `CORE2 · Restaurant`, `LOG1 · Logistics 1`,
`LOG2 · Fleet`, `FIN · Financials`, then the system section.

1. Copy `$sidebarSections` from main's `resources/views/layouts/navigation.php` into
   `app/Support/Navigation/Sidebar.php` (the `[label, link, icon, active prefixes, visible?]` rows).
   Change the `.php` links to the Laravel addresses (`/hr3/shift/assign-shift.php` → `/hr3/shift/assign-shift`).
2. Keep main's checks: `$canSee(...)` = has any of these permissions; `$canManage(...)` = department or all scope.
3. Share the filtered list with every page in `app/Http/Middleware/HandleInertiaRequests.php` as `nav`.
4. `sidebar.tsx` only draws it. Icons: use `lucide-react` with the same names main used (`calendar`, `clock`,
   `wallet`, `bed`, `utensils`...).

### 2b. Collapse, sections and phone

Copy main's behaviour from `public/assets/js/sidebar.js`, written as React state:

- Collapse button: add `sidebar-collapsed` on `<html>`, save `localStorage.sidebar_state = 'collapsed'`
  (same key as main, so the choice carries over).
- Department sections: click the heading to fold it (`is-collapsed`); the section of the open page gets `is-current`.
- Phone (below 768px): the menu button opens the sidebar (`sidebar-open`), the overlay and Escape close it, the bottom
  bar shows main's shortcuts.
- Search box at the top of the sidebar, `/` or `Ctrl+K` focuses it, results under it.

### 2c. "Module | Tab" title and tab row

Main's title is "Module | Tab" (for example `Shift & Schedule | Roster`) and under it a row of tabs for that module.

1. Copy `hr_module_tabs_config()` (all **62** modules) from main's `app/System/hr.php` into
   `config/module-tabs.php`. Each row: link, label, icon, permissions, and options (`scope`, `configure`, `unless`).
   Change `.php` links to Laravel addresses.
2. Add `app/Support/Navigation/ModuleTabs.php`: find the module whose tab matches the current address, keep only tabs
   the user may open, and build the title the way `hr_shell_open()` does (module name + " | " + active tab label).
3. Share `{ title, module, tabs }` as `moduleTabs` in `HandleInertiaRequests`.
4. `page-header.tsx` prints the title; `module-tabs.tsx` prints the tabs. Tabs with `configure: true` go in the
   "Configure" drop-down like on main.
5. A page that is not in the list keeps its own title (pass it from the page, see step 4).

### 2d. Switch the layout

`layouts/app-layout.tsx` uses the new `Shell` instead of `AppSidebarLayout`. Every page already sets
`Page.layout = (page) => <AppLayout>{page}</AppLayout>`, so all 166 pages get the new frame in this one change.
Pages printing their own `<h1>` will show the title twice until step 4. That is expected.

**Check:** sidebar, collapse, search, phone menu and bottom bar look and act like main in light, dark and phone width.

**Commit:** `feat(ui): main's sidebar, top bar and module tabs`

---

## 8. Step 3: building blocks

Change the **inside** of the shared components so they print main's classes. Keep the props.

Main's rule (from `docs/ui-architecture.md` on main): use the shared classes, no per-page Tailwind colours, borders
or padding, and no cards inside a whole-page card.

| React component (file) | Prints now | Should print (main) |
|---|---|---|
| `Panel` (`components/erp/index.tsx`) | shadcn `Card` | `<section class="hr-card">` + `<h3 class="hr-card-title">` |
| `Stat`, `Stats` | shadcn `Card` grid | `hr-stat`, `hr-stat-label`, `hr-stat-value`, `hr-stat-note` inside `hr-grid hr-grid-4` |
| `StatusBadge` | Tailwind emerald/amber/red | `hr-badge hr-badge-success / warning / danger / info / purple / neutral` (keep the word lists) |
| `Field` | label + input | `<label class="hr-label">` + `hr-input` (`hr-field` wrapper) |
| `Select`, `selectClass` | `h-9 rounded-md border` | `hr-input` |
| `Input` (`components/ui/input.tsx`) | shadcn input | add `hr-input` / `ui-input` |
| `Button` (`components/ui/button.tsx`) | shadcn variants | `ui-button` + `ui-button-primary` (default), `ui-button-secondary` (outline), `ui-button-danger` (destructive) |
| row Edit / Delete / Approve / Reject buttons | various | `ui-action ui-action-edit / ui-action-delete / ui-action-approve / ui-action-reject`, icon-only with `ui-action-icon` + `aria-label`, inside `ui-actions` |
| `DataTable` | `rounded-lg border` table | `<div class="ui-table-scroll"><table class="ui-table">` (see 3a) |
| `Tabs` | shadcn buttons | `module-nav` links (same as the tab row) |
| `Pills` | rounded links | `hr-pills` + `hr-pill`, current one `aria-current="page"` |
| `FlashMessage`, `Notice`, `alert.tsx` | Tailwind colours | `hr-alert hr-alert-success / info / warning / danger` |
| `Details` | `dl` grid | `hr-kv` |
| `Page` | `<h1>` + `space-y-4 p-4` | no `<h1>` and no padding (the shell has them); takes an optional `title` for pages not in the tab list |
| `Dialog` (`components/ui/dialog.tsx`) | shadcn dialog | keep Radix (focus trap, Escape) but add `ui-modal` on the overlay, `ui-modal-panel` on the box, `ui-modal-header` / `ui-modal-footer` |
| `sonner.tsx` toasts | starter-kit toast | `hr-alert-*` colours |
| empty table row | grey text | `hr-empty` |

### 3a. Tables: main's look, React code

Main's tables (jQuery DataTables) had: a search box at the top right, "Show 10 / 25 / 50 / 100 entries", sorting by
clicking a column, page numbers at the bottom. Small tables hid what they did not need: one page → no page-size menu
or pager; five rows or fewer → no search box.

Build the same in React, no jQuery:

1. Add `resources/js/hooks/use-table-controls.ts`: search text, sort column and direction, page size, page number.
   It works on the rows the page already has.
2. `DataTable` gets the controls row above and the pager below, with main's markup: `ui-table-scroll`, `ui-table`,
   the Actions column `ui-table-actions-heading` (not sortable).
3. Pages that page on the server keep their own `Pager`, restyled with the same page-number look.
4. Raw `<table>` in pages (73 pages): add `className="ui-table"` and the `ui-table-scroll` wrapper in step 4.

**Check:** open 3–4 pages that use each component and compare with main.

**Commit:** `feat(ui): shared cards, buttons, inputs, tables, badges, tabs and pop-ups use main's classes`

---

## 9. Step 4: page touch-ups

After steps 1–3, most pages look right. What is left is what each page draws by hand.

### 4a. Checklist for every page

1. Remove the page's own `<h1>` and the outer `<div className="space-y-4 p-4 md:p-6">`. The shell prints the title and
   the padding. If the page is not in the tab list, pass its title instead.
2. Replace hand-made colours, borders and padding (`bg-white`, `border-gray-200`, `text-slate-600`, `rounded-xl p-6`,
   `bg-emerald-50`...) with the shared classes from step 3.
3. No card inside a whole-page card.
4. Raw tables get `ui-table` inside `ui-table-scroll`.
5. Check light, dark and phone width against the same page on main.

### 4b. Order (biggest own-layout pages first in each department)

One commit per department, for example `style(core1): pages use main's design`.

| Department | Biggest pages to look at first |
|---|---|
| HR3 | `hr3/timesheet/dashboard.tsx` (2430 lines), `hr3/shift/req-shift.tsx`, `hr3/shift/holiday.tsx` |
| CORE1 | `core1/hotel/lost-found.tsx` (1201), `core1/hotel/frontdesk.tsx`, `core1/hotel/reservations.tsx` |
| HR4 | `hr4/diagnostics/requests.tsx` (1041), `hr4/separation/requests.tsx` |
| CORE2 | `core2/restaurant/pos.tsx`, `core2/restaurant/banquets.tsx` |
| Shared / System | `shared/user/create-user.tsx`, `shared/user/profile.tsx`, `shared/executive/dashboard.tsx` |
| HR1, HR2, LOG1, LOG2, FIN, ADM | the rest, department by department |

The original plan counted about 76 of 166 pages with their own layout. Use this to list them before each department
(pages with hand-made colours or no shared components):

```sh
grep -rlE 'bg-white|border-gray-|text-slate-|bg-(emerald|amber|red|sky)-50' resources/js/pages
```

Main's version of each page is in `resources/views/<dept>/...php` (and `hr3/`, `shared/` folders) on main:
`git show main:resources/views/core1/hotel/lost-found.php`.

Special pages: the 4 Claims pages behind the money password keep their own header row on main (verification controls)
but use `hr-page` and the shared classes; the verification box uses `ui-verification-*`.

---

## 10. How to check each step

### Screenshots, side by side

The same pages in main and laravel-13, three ways each: light, dark, phone width (390 px).

Pages to use every time: Dashboard, one list page (HR1 Applicant pipeline), one form page (HR3 Assign shift),
one pop-up (an edit dialog), plus the big pages of the department you just did.

Playwright (dev only, optional) can take them after one sign-in:

```sh
npm i -D playwright && npx playwright install chromium
npx playwright open --save-storage=main.json http://localhost/AtieraMain/      # sign in, close the window
npx playwright screenshot --load-storage=main.json --viewport-size=1440,900 http://localhost/AtieraMain/hr3/timesheet/dashboard.php main-dash.png
npx playwright screenshot --load-storage=main.json --viewport-size=390,844  http://localhost/AtieraMain/hr3/timesheet/dashboard.php main-dash-phone.png
```

Do the same for laravel-13 with its own storage file. For dark, choose Dark in the app first (the saved choice is in
the storage file), because an explicit choice wins over the computer's setting.
Keep screenshots in a scratch folder, not in the repo.

### Automatic checks (all must pass before a push)

```sh
npm run types:check
npm run check
php artisan test
npm run test:react        # CI renders every React page with its real props
```

`npm run test:react` needs the page dump from `tests/Database/ReactPagesTest.php` (the MariaDB suite with
`REACT_PAGE_DUMP` set). CI runs both. Push, wait for CI green, then start the next step.

---

## 11. Step 5: notes in Laravel13.md

Add a section `## UI: main's design on laravel-13` to `Laravel13.md`, with one short note per step: what changed,
which files, what was checked, the commit. Link to this file.

---

## 12. Summary of the order

| # | Step | Main files | Commit |
|---|---|---|---|
| 0 | Set up, `APP_NAME`, main next to laravel-13 | `.env` (not committed), `../AtieraMain` | none |
| 1 | Colours, font, dark mode | `resources/css/app.css`, `app.blade.php`, `use-appearance.tsx`, `HandleAppearance.php` | 1 |
| 2 | Sidebar, top bar, "Module \| Tab", tab row, phone bars | `components/shell/*`, `Sidebar.php`, `ModuleTabs.php`, `config/module-tabs.php`, `HandleInertiaRequests.php`, `app-layout.tsx` | 1 |
| 3 | Shared building blocks | `components/erp/index.tsx`, `components/ui/*`, `use-table-controls.ts` | 1 |
| 4 | Page touch-ups | `resources/js/pages/<dept>/*` | 1 per department |
| 5 | Notes | `Laravel13.md` | with each step |

Done means: every staff page on laravel-13 looks like main in light, dark and phone width, CI is green, and nothing
was merged into main.
