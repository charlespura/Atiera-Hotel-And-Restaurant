# Report exports (PDF, Excel, CSV)

Every export gets an ID (`EXP-YYMMDD-XXXX`) printed on the file together with "Confidential" and
the name of the person who exported it, a row in `report_exports`, and an audit trail entry.

## Protection levels (Settings › Export Protection, `/shared/user/pdf-report-password.php`)

| Level | What happens |
|---|---|
| No password | The file downloads straight away. |
| One-time password | A new random password locks this one file. The "Export ready" page shows it once, with Copy and Download buttons. |
| One-time password + confirm identity | As above, and the person first re-enters their own login password (valid 10 minutes, 5 tries per 15 minutes). |

- PDF files are locked with the PDF password. Excel and CSV files cannot hold an opening password,
  so they come inside a ZIP locked with AES-256. Open it with 7-Zip or WinRAR (Windows), or
  The Unarchiver or Keka (Mac). The built-in Windows and Mac ZIP tools cannot open AES ZIP files.
- The password is stored encrypted with `HR_DATA_KEY`. Admins can look it up in "Recent exports"
  on the settings page; every lookup is in the audit trail.
- Locked files stay in `storage/private/exports` for 24 hours (download link only for their creator),
  then they are deleted. The register rows are kept.
- Only Admin and Super Admin can change levels. Defaults: payroll, salaries and the audit trail ask
  to confirm identity; personal data uses a one-time password; schedules and catalogues have none.
- The old fixed passwords in `report_passwords` are no longer used (the table is kept).

## PDF / Excel buttons above tables

Pages listed in `hr_export_reports()` (`app/Support/system/export.php`) show **Export: PDF | Excel** above
each report table (`public/assets/js/table-export.js`). The button sends the rows the person can see
with the current search and filters; for DataTables that is every matching row, not just the visible
page (for server-side DataTables the rows are fetched again from the table's `?dt=1` answer, up to 10,000). `public/include/export-table.php` checks the form token and that the page is listed, then
builds the file.

- Add a page: add its path to a report's list in `hr_export_reports()`.
- Leave a table out: `data-no-export` on the `<table>`. Leave a column out: `data-export-ignore` on its `<th>`.
- Columns named Actions/Options and columns that are empty in every row are left out automatically,
  as are tables in pop-ups and tables that are mostly form fields.

## Report pages with their own layout

The Timesheet, Attendance, Shift and Audit trail reports keep their own layouts:

```php
require_once APP_ROOT . '/app/Support/system/export.php';
$hrExport = hr_export_begin('timesheet_report', 'pdf', 'Timesheet report'); // may ask to confirm identity
hr_export_protect_mpdf($mpdf, $hrExport);   // before WriteHTML(): watermark + password
$mpdf->WriteHTML($html);
hr_export_finish_mpdf($mpdf, $hrExport, 'Timesheet_Report.pdf', ['rows' => $count]);
```

For Excel/CSV: write the file to `hr_export_temp_file()` and call `hr_export_finish_file()`.
For a plain table: `hr_export_table($hrExport, $title, $columns, $rows, ['filters' => [...]])`.

## Setup

Import `database/migrations/20261124_export_protection.sql`. The web server needs write access to
`storage/private/exports` and `storage/cache/mpdf`.
