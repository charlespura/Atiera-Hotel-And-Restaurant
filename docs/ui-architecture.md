# Screen layout and themes

Staff pages are React pages rendered through Inertia inside one persistent layout, so the sidebar, header tools and
chatbot stay mounted while a person moves between pages. [architecture.md](architecture.md) covers what happens on
the server.

## The layout

| Part | Where |
|---|---|
| Page shell | `resources/js/layouts/app-layout.tsx` → `layouts/app/app-sidebar-layout.tsx` |
| Sidebar | `resources/js/components/app-sidebar.tsx`: the menu is built from the person's permissions (`auth.permissions`) |
| Header tools | `resources/js/components/header-tools.tsx`: page search, notifications bell, help, table export, full screen, the clock |
| Shared building blocks | `resources/js/components/ui/` (buttons, dialogs, selects, sheets, tooltips…) and `components/erp/` |
| Helpers | `resources/js/lib/` (`format.ts` for money and dates, `table-export.ts`, `form-post.ts`) |

`HandleInertiaRequests` shares what every page needs: the signed-in person, their permissions, flash messages (shown
as toasts by `use-flash-toast`), the unread notification count, the server clock and the export settings.

## Themes

Light, dark or system. `HandleAppearance` reads the `appearance`
cookie so the first paint already has the right theme, and `use-appearance` switches it in the browser. Tailwind's
dark variant follows that setting.

## Authentication

Staff sign-in, recovery, password setup, sign-out confirmation and sign-in alerts use Inertia pages under
`resources/js/pages/auth/` with `AuthLayout`. Full-page visits load `resources/views/auth/root.blade.php`
with the existing theme and standalone widgets. Forms submit directly to Laravel so session changes and redirects
load a fresh document.

## Blade pages

The booking site, the guest kiosk, Live Office, export downloads and the clock-in camera page are Blade views
in `resources/views/`. They load the shared stylesheets and scripts listed in `resources/data/page-assets.php` through
`partials/page-assets.blade.php`; those files are in `public/assets/` (theme, sidebar, components, jQuery and
DataTables, all shipped with the app, nothing loaded from other sites).

## Adding or changing a page

1. Add the page under `resources/js/pages/<dept>/<module>/` and wrap it in `AppLayout` with its breadcrumbs.
2. Use the components in `components/ui/` and the helpers in `lib/` before writing new ones.
3. Link to other pages with the generated route helpers (`resources/js/routes`, Wayfinder) or plain `Link` addresses.
4. Add it to the sidebar where people should find it.

## Checks

```sh
npm run build
npm run types:check
npm run check            # lint and format
npm run test:js
php artisan test --exclude-testsuite=MariaDB
```

Check new screens in both light and dark, and on a phone width, where the sidebar becomes a sheet.
