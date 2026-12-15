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

## Pages with their own document

Sign-in and the legal pages (`auth/*`), the guest website (`booking/*`), the kiosk, the time clock, Live Office and
the ATIERAbot panel are React too, but they do not sit inside the staff shell. Each uses a small root view in
`resources/views/` (`auth/root`, `booking/root`, `standalone/*`) and its own layout (`layouts/auth-layout.tsx`,
`layouts/guest-layout.tsx`). The kiosk is drawn by React (`pages/kiosk/guest.tsx`, `components/kiosk/`).
The time clock and Live Office render their markup once and start their camera or 3D code from `resources/js/lib/`
(`face-clock-python.js`, `live-office.js`), which returns a cleanup function React calls when the page closes; ATIERAbot's
behaviour is `resources/js/lib/chatbot-controller.ts`. These pages use `App\Http\Controllers\StandalonePage`. Only the export download (`exports/ready`) is still plain Blade.
The few pages that load the shared theme scripts list them in `resources/data/page-assets.php`.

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
