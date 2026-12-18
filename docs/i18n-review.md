# English and Filipino review

Review branch: `feat/i18n-en-fil`. The screenshots were used as examples; the static audit covers all React page directories and shared components.

## Fixed

- The login language picker now shares the theme and accessibility toolbar and wraps at narrow widths.
- Switch states use `On` / `Off` rather than the date preposition `on`.
- The translator accepts context: an open status is “Bukas”, while the open action is “Buksan”. Stored statuses and their badge colours remain unchanged.
- Common labels, empty states, navigation tabs and accessibility labels have been converted across departments.
- Pagination, employee-search counts, period filters, task progress and overtime pay messages use complete phrases with placeholders.
- Dashboard greetings and quick actions use Laravel translations; displayed dashboard dates follow the selected locale.
- The missing-key checker now includes path-first module tabs and numbered department headings. A regression test covers these scanner gaps.

## Remaining

This is not a complete Filipino edition. Page-specific prose, dynamic summaries, validation/business messages, legal copy, generated documents and email templates still need review. Some remaining English terms are intentionally common workplace terms. Names, departments, user-configured types, notes and submitted values must remain intact.

Passing the missing-key test only proves coverage of declared translation keys. It does not prove complete conversion of all visible text. The static audit lists candidates, including repeated occurrences and templates; each requires contextual review. Do not merge as a completed localization feature while these gaps remain.

## Static audit snapshot

Run `npm run i18n:audit` to regenerate these counts, or `node tools/i18n/audit.mjs --json` for file and line details.

```text
Unwrapped static text candidates (includes repeated text across files):
adm: 85
auth: 49
booking: 224
careers: 80
core1: 287
core2: 171
fin: 184
hr1: 258
hr2: 223
hr3: 685
hr4: 514
kiosk: 1
log1: 229
log2: 95
migration-preview.tsx: 2
shared: 943
shared components and helpers: 80
technology.tsx: 2
Total: 4112. Use --json for file, line and text.
Review is still required for PHP messages, dynamic label maps, templates and user-owned content.
```

## Verification

The sign-in controls were checked in Chrome at 1440px, 390px and 320px, in light and dark mode, including Filipino selection. Build, TypeScript, changed-file lint, PHPStan, targeted Laravel tests and React tests are run for this batch. Real-props React rendering requires the database fixtures used in CI and remains skipped without them.

An earlier full Laravel suite run passed 611 of 612 tests; `ToolCommandsTest::test_claims_only_moves_shared_receipts_and_archives_unreferenced_files` failed. That file-migration code is unchanged in this batch; the full-suite failure remains unresolved and is not counted as a passing check.
