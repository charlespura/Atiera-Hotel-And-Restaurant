# Folder map: where each kind of file goes

Every module uses the **same department and module names in every layer**. If you know the department (`hr3`) and the
module (`shift`), you know where every file of it is. [architecture.md](architecture.md) has the longer description of
each folder.

## One module, five layers

Example: HR3 → Shift → Auto-balance.

| Layer | Folder | Example | What it does |
|---|---|---|---|
| Route | `app/Http/routes.php` | `'hr3/shift/shift-auto-balance.php' => 'Hr3/Shift/ShiftAutoBalanceController.php'` | Maps the page address to its controller (no file under `public/`) |
| Controller | `app/Http/Controllers/<Dept>/<Module>/` | `Hr3/Shift/ShiftAutoBalanceController.php` | Checks the permission, reads the form, calls the service, shows the view |
| Service (class) | `app/<Dept>/<Module>/` | `app/Hr3/Shift/AutoBalanceService.php` (`Atiera\Hr3\Shift`) | The rules; no HTML |
| Helpers (functions) | `app/<Dept>/<Module>/` or `app/<Dept>/` | `app/Hr3/Shift/roster.php`, `app/Hr3/time.php` | Function rules shared by several pages |
| View | `resources/views/<dept>/<module>/` | `hr3/shift/shift-auto-balance.php` | HTML only |
| Public file (only when needed) | `public/<dept>/<module>/` | `public/hr3/shift/exportpdf.php` | Downloads, JSON endpoints, feeds, kiosk: things that are not a normal page |

## Where function helpers go

- Used by **one module** → that module's folder: `app/Hr3/Leave/leave.php`, `app/Hr4/Loans/loans.php`.
- Used by **most of one department** → the department folder: `app/Hr3/time.php`, `app/Hr4/hr4.php`, `app/Fin/fin.php`.
- Used by **every department** → `app/System/` (database, security, RBAC, navigation, audit, exports) or a
  `app/Shared/<Module>/` folder (`app/Shared/Notifications/`, `app/Shared/User/profile.php`).

## Naming

| Kind of file | Style | Example |
|---|---|---|
| Class | `PascalCase.php`, one class per file, namespace = folder | `app/Hr3/Leave/LeaveRequestService.php` → `Atiera\Hr3\Leave\LeaveRequestService` |
| Function helper, view, page address, public file | `kebab-case.php` | `roster-sql.php`, `shift-auto-balance.php` |
| Department folder in `app/` | `PascalCase` | `Hr3`, `Core1`, `Shared` |
| Department folder in `resources/views/` and page addresses | lowercase | `hr3`, `core1`, `shared` |
| Module folder in `app/` | `PascalCase` | `TimeAttendance` |
| Module folder in `resources/views/` and page addresses | `kebab-case` | `time-attendance` |

## Folders that are not a department

| Folder | What goes there |
|---|---|
| `app/System/` | The core every page uses |
| `app/Services/` | Department-less services without a namespace: `Chatbot/` (ATIERAbot), `Kiosk/`, `Mail/` |
| `app/Http/Middleware/` | Checks that run before a page (active account) |
| `app/Exceptions/` | `ValidationException` |
| `bootstrap/` | Paths, autoloader, sign-in for department pages |
| `config/` | Asset list, keyboard shortcuts, heartbeat |
| `database/` | `schema/` snapshot, `migrations/`, `seeds/` |
| `tools/` | Command-line scripts; `tools/cron/` for scheduled jobs |
| `tests/` | `unit/` (`npm test`), `php/` (offline checks), `database/`, `browser/`, plus `support/`, `fixtures/` |
| `python/face_service/` | The local face service |
| `public/` | The web root: `index.php`, `router.php`, `assets/`, the guest sites (`booking/`, `careers/`, `kiosk/`) and the non-page endpoints |

## Adding a new page

1. Add the address to `app/Http/routes.php`.
2. Write the controller in `app/Http/Controllers/<Dept>/<Module>/`.
3. Put the rules in a service class in `app/<Dept>/<Module>/`.
4. Put the HTML in `resources/views/<dept>/<module>/`.
5. Register it in the navigation (see [architecture.md](architecture.md)).
