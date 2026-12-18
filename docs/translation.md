# English and Filipino

The app supports English (`en`) and Filipino (`fil`). The interface uses natural Filipino with familiar technical terms; missing keys fall back to English. Each person picks a language in the account menu
(**Language**), or with the EN / FIL switch on the sign-in, careers, booking and kiosk pages.

## How it works

| Part | Where |
|---|---|
| The two languages | `App\Support\Locale` (`SUPPORTED = ['en', 'fil']`) |
| Saved choice | `users.locale` (`database/migrations/20270110_user_locale.sql`, default `en`); guests: session + `locale` cookie |
| Applied on every request | `App\Http\Middleware\SetLocale` (first in the web group) → `app()->setLocale()` |
| The switch | `POST /locale` (`LocaleController`), then the page loads again in the new language |
| React | `resources/js/lib/i18n.ts`: `t()`, `tc()`, `tk()`, `intlLocale()`; the language comes from `<html lang>` |
| The words | `lang/fil.json`, one file for both PHP `__()` and React `t()` |
| Laravel's own messages | `lang/fil/{auth,pagination,passwords,validation}.php` |
| Dates and money | `resources/js/lib/format.ts` (`en-PH` / `fil-PH`), `App\Support\Locale::intl()` on the server |
| Static coverage | `npm run i18n:check` (CI rejects unwrapped static UI candidates) |
| The check | `tests/Feature/Translation/TranslationKeysTest.php` (CI fails when a text has no Filipino) |

English is the key. `lang/fil.json` maps each English text to its Filipino. A text with no Filipino line shows in
English, so nothing breaks, but the test fails until the line is added.

## Writing a page

```tsx
import { t, tc } from '@/lib/i18n';

<h2>{t('Leave requests')}</h2>
<button>{t('Save')}</button>
<p>{t('Hello, :name', { name: employee.name })}</p>
<p>{tc('{0} No requests|{1} :count request|[2,*] :count requests', rows.length)}</p>
<input placeholder={t('Search name or ID')} aria-label={t('Search')} />
```

- Department pages may import `t as translate` to avoid collisions with local variables named `t`. The coverage test recognizes both names.
- Call `t()` while rendering, never at the top of a module. A list of labels at the top of a file keeps the English,
  marked with `tk('…')` so the test can find it, and the JSX calls `t(label)` when it draws it:
  `const TABS = [['open', tk('Open')], ['done', tk('Done')]];` then `{t(label)}`.
- One whole sentence per key, with `:placeholders` for the parts that change. Never glue translated pieces together
  (`t('Saved') + ' ' + name`), because Filipino puts words in a different order.
- Translate what the app wrote: headings, labels, buttons, placeholders, `title` and `aria-label`, empty states, toasts,
  confirm questions. Do **not** translate what people typed or what comes from the database (names, type names, notes,
  record numbers), codes (`HR3`, `PR-0001`), or units the law names in English (SSS, PhilHealth, Pag-IBIG, BIR, TIN).
- Status values from the database (`pending`, `approved`) stay as they are in the data. Show them through a label map
  whose English labels go through `t()`.

PHP:

```php
throw new RuleViolation(__('This claim was already approved.'));
return back()->with('success', __('Leave request :no saved.', ['no' => $no]));
```

A label list in a PHP constant is translated where it is used, with the literal inside `__()` (for example a
`match` or a method that returns the list), so the test can see each key. A Form Request's `attributes()` and
`messages()` wrap each text in `__()`.

Never use the bare words `auth`, `validation`, `passwords` or `pagination` as a key: `__()` would return Laravel's
whole message file.

## Filipino style

Write the Filipino people actually use at work in the Philippines (Taglish where that is what staff say), not deep
Tagalog. Keep common workplace and system words in English: shift, payroll, overtime, leave, cut-off, claim, timesheet,
dashboard, account, password, email, PDF, report, status, check-in, check-out, front desk, POS, ledger, budget, SSS,
PhilHealth, Pag-IBIG, BIR. Use polite, short sentences (no "po" in button labels; "po" is fine in guest-facing
messages on the booking, careers and kiosk pages).

| English | Filipino |
|---|---|
| Save | I-save |
| Cancel | Kanselahin |
| Delete | Burahin |
| Edit | I-edit |
| Add | Magdagdag |
| Search | Maghanap |
| Submit | Ipasa |
| Approve / Approved | Aprubahan / Aprubado |
| Reject / Rejected | Tanggihan / Tinanggihan |
| Pending | Nakabinbin |
| Close | Isara |
| Back | Bumalik |
| Next / Previous | Susunod / Nakaraan |
| Yes / No | Oo / Hindi |
| Date | Petsa |
| Time | Oras |
| Name | Pangalan |
| Employee | Empleyado |
| Department | Departamento |
| Request | Request (hiling in sentences) |
| Details | Detalye |
| Actions | Aksyon |
| Total | Kabuuan |
| Amount | Halaga |
| Reason | Dahilan |
| Notes | Tala |
| No records found. | Walang nakitang record. |
| Loading… | Naglo-load… |
| Sign in / Sign out | Mag-sign in / Mag-sign out |
| Settings | Settings |
| Language | Wika |

## Conversion status and review

The language preference and translators are implemented. Common static labels across department pages, public language controls, status badges and table controls now use the translator. The sign-in accessibility menu uses the same saved language; it no longer overrides the document language from local storage. Kiosk language follows the saved preference.

This is still a partial page conversion. Longer page-specific sentences, label maps, PHP business messages, generated documents, email content and legal copy need further translation and review. A passing missing-key test means every declared key has a translation; it does not prove that every visible word has been converted.

Run `npm run i18n:audit` for remaining static React text candidates, or `node tools/i18n/audit.mjs --json` for their file and line. Counts include repeated text across files and require review: brands, codes and user-owned data should remain unchanged. The audit also reports templates; it does not inspect PHP or infer every dynamic label.

Switching language reloads the page. Save form changes first. Apply `database/migrations/20270110_user_locale.sql` before relying on preferences following an account across devices.

## Context and UI checks

Use the optional third argument when the same English word has different meanings: `t('Open', undefined, 'status')` reads `status.Open`, falling back to `Open`. The status badge uses this to display “Bukas”; action buttons retain “Buksan”. Use complete phrases for switch states (`On`, `Off`, `Turn on`, `Turn off`) and ranges (`Last :count days`), rather than translating connecting words inside an English sentence.

The sign-in language picker shares the theme/accessibility toolbar. It wraps within the page at phone widths. The missing-key test now also checks path-first module-tab labels and sidebar headings containing department numbers. These were gaps in the original scanner.

Notification emails resolve the recipient’s saved language, including employee-linked accounts, then restore the worker locale. User-entered notification titles and bodies remain as written. Shared export headings and the timesheet report use the request locale; report cell data stays intact. See `docs/i18n-review.md` for review scope and verification limits.
