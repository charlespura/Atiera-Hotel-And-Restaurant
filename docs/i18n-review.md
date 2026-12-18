# English and Filipino review

Branch: `feat/i18n-en-fil`. Reference screenshots guide the language style: natural Filipino with familiar workplace and technical terms. They do not limit the review to three modules or change the app's visual design.

## Coverage

The conversion covers shared navigation, account controls, authentication and legal pages, public careers and booking pages, all department page directories, approval and dashboard summaries, fixed status labels and options, confirmation dialogs, Laravel validation and business messages, notification email framing, and export headings. The kiosk keeps its existing bilingual dictionary and uses the same saved language selection.

English is the fallback. Names, user-defined departments and types, notes, notification content entered by users, codes, submitted option values and raw report data remain as written. Technical terms such as payroll, passkey, POS and dashboard may remain English in Filipino mode.

The login language picker shares the theme and accessibility toolbar and wraps on narrow screens. Theme switching retains localized labels. An open status uses “Bukas”; the open action uses “Buksan”. Dynamic counts and sentences use placeholders rather than translating numbers or stored values. Notification mail uses the recipient's preference and restores the worker's previous locale afterward.

## Checks

`npm run i18n:check` is enforced in CI. The current static scan reports **0 unwrapped static text candidates**. Its explicit exceptions are native language names, a place name, a version prefix, technical identifiers and the literal chatbot evaluation syntax. The translation-key test checks declared PHP/React keys, Laravel message parity and named placeholders.

The audit cannot prove that every dynamic value is application-owned text. New presentation helpers and exports still require contextual review; never translate arbitrary database text to satisfy the scan.

Regression checks cover English fallback, locale persistence and allowed return URLs, stored form values, status context, recipient email locale restoration, report headings with original names/notes, and reordered invoice/PO placeholders. The complete SQLite feature suite, React tests, browser-script tests, TypeScript, PHPStan, lint and production build are used for validation. Real-database React fixture coverage is skipped when those fixtures are unavailable.

The sign-in toolbar is checked in Chrome at 1440px, 390px and 320px in light and dark modes, followed by Filipino selection and theme switching. This is a focused browser review; it is not a claim that every department page has been manually exercised with production data.

The file-migration test resolves its temporary directory to a canonical path on macOS, preserving the production checks that reject symlink escapes.
