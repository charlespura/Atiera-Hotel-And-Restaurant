# Isolated partial-navigation browser checks

These checks render the current sidebar, assistant, account header, module navigation, and representative page templates. Database results and API responses are inert fixture values. Production controllers, database connections, heartbeat writes, email, uploads, and external services do not run.

`npm test` runs the offline response-transform and page-runtime tests. The following browser checks additionally exercise actual DOM identity, page replacement, history, GET and POST forms, cancellation, dialogs, and plugin cleanup in Chrome.

1. Provide local browser-library copies in a directory: `jquery.min.js` (3.7.1), `datatables.min.js` and `datatables.css` (1.13.6), `lucide.min.js` (1.62.0), and `select2.min.js` and `select2.min.css` (4.1.0-rc.0). Those are the versions used for the checked fixture. Existing cached copies can be reused; these tests do not download scripts or add production dependencies. The portable default is PHP's `sys_get_temp_dir()/hr3-navigation-review/vendor`; the environment variables below can point elsewhere.
2. Start the fixture router from the project root:

   ```sh
   HR3_REVIEW_VENDOR_DIR=/path/to/vendor HR3_REVIEW_SELECT2_DIR=/path/to/select2 php -S 127.0.0.1:8784 tests/partial-navigation-fixture.php
   ```

3. Start Chrome with a separate temporary profile. For macOS:

   ```sh
   '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' --headless=new --disable-gpu --remote-debugging-port=9234 --user-data-dir=/tmp/hr3-partial-review-chrome --no-first-run --no-default-browser-check about:blank
   ```

4. Run both suites sequentially with a recent Node version that provides native `fetch` and `WebSocket` (verified with Node 25). Sequential runs keep Chrome's active-tab animation frames available for dialog focus checks:

   ```sh
   mkdir -p /private/tmp/hr3-partial-review
   node tests/partial-navigation-browser.mjs
   node tests/partial-navigation-pages-browser.mjs
   ```

5. Stop the temporary PHP server and Chrome after checking the results.

The default results are `/private/tmp/hr3-partial-review/results.json` and `actual-results.json`. Set `HR3_REVIEW_URL`, `HR3_REVIEW_CDP`, or `HR3_REVIEW_OUTPUT` to change the fixture URL, debugging URL, or result file.

The synthetic suite verifies exact sidebar/assistant preservation, state, relative assets and fetches, callbacks and repeated lexical declarations, global handler/timer cleanup, history and filters, native mutations and downloads, login redirects, 404s, and cancellation at desktop and mobile widths.

The actual-template suite cycles twice through employee records, user profiles, password changes, user creation, employee creation, schedule expansion and note editing, attendance employee search, and the employee dashboard at desktop and mobile widths. jQuery, DataTables, Lucide, and Select2 are real local libraries. Chart drawing and SweetAlert confirmation are inert adapters; application chart initialization/cleanup still runs. No destructive confirmation or real form mutation is executed.

## Timesheet period presentation

The separate period fixture renders the current `timesheet15day.php` document and `fetch_timesheet_details.php` presentation with sample records. Controller code, database connections, and updates are skipped. Submitted POST forms terminate at an inert JSON response so their method and exact field values can be checked safely.

Use the local vendor directory from step 1; this fixture needs `lucide.min.js`. Start the server and a separate Chrome profile:

```sh
HR3_REVIEW_VENDOR_DIR=/path/to/vendor php -S 127.0.0.1:8791 tests/timesheet-periods-fixture.php
```

```sh
'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' --headless=new --disable-gpu --remote-debugging-port=9241 --user-data-dir=/tmp/hr3-timesheet-periods-chrome --no-first-run --no-default-browser-check about:blank
```

Then run:

```sh
node tests/timesheet-periods-browser.mjs
```

The checks cover desktop/mobile light and dark themes, table/card layout, accessible table semantics, readable employee details, modal keyboard focus, loading/error/retry/cancellation, rapid period switching, Admin/Employee/empty presentations, persistent navigation, and exact native approve/reject POST payloads. Screenshots and results default to `/private/tmp/hr3-timesheet-periods-review`; override `HR3_REVIEW_URL`, `HR3_REVIEW_CDP`, or `HR3_REVIEW_OUTPUT` as needed. Stop the temporary server and Chrome afterward.
