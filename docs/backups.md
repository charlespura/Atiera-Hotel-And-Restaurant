# Database backups

Every night an encrypted copy of `atiera_db` is saved, and that copy is immediately restored into a test database to prove it works. Code: [app/Support/system/backup.php](../app/Support/system/backup.php).

## What is saved

| | |
| --- | --- |
| Contents | Every table with all its rows, the view and the triggers, read in one consistent snapshot (the site keeps working during the backup) |
| Format | SQL, gzip-compressed, encrypted with AES-256-GCM (it holds employee, payroll and guest data) |
| Where | `storage/backups/daily/` (newest **14** kept) and `storage/backups/weekly/` (first copy of each week, newest **8** kept). Git ignores the folder and the web server blocks it. |
| Key | `BACKUP_KEY` in `.env`, or `HR_DATA_KEY` when `BACKUP_KEY` is empty |
| Status | `storage/backups/status.json`, shown on **Settings → System status** and **Settings → Monitoring & Maintenance** |

The backup is written by PHP through mysqli, so it also works on shared hosting where `mysqldump` or `exec()` is blocked, and the database password never appears in a command line.

Tampering is detected. A changed byte, a missing or swapped part, a cut-off file and a wrong key are all refused with a clear message ([tests/backup.test.cjs](../tests/backup.test.cjs)).

## Set it up

1. Create a key and put it in `.env` (or skip this step to use `HR_DATA_KEY`):

   ```bash
   php tools/backup-restore.php key
   ```

   **Keep a copy of the key off the server** (a password manager). Without it no backup can be read.

2. Schedule the daily job at a quiet hour:

   ```bash
   # XAMPP (crontab -e)
   0 2 * * * /Applications/XAMPP/bin/php /Applications/XAMPP/xamppfiles/htdocs/AtieraHotelAndRestaurant/tools/cron/backup-database.php
   # cPanel → Cron Jobs
   0 2 * * * /usr/local/bin/php /home/<account>/<project>/tools/cron/backup-database.php
   ```

   The job exits with code 1 when the backup or the restore test fails, so cron can email you.

3. On shared hosting, create one extra **empty** database for the restore test in the hosting panel, give the database user all privileges on it, and put its name in `BACKUP_TEST_DB_NAME`. On XAMPP it is created automatically (`atiera_db_restore_test`) and dropped again after each test. The live database can never be used as the test database.

4. Copies on the same server do not survive the server itself. From time to time, click **Download newest** on Monitoring & Maintenance and keep the file somewhere else. It stays encrypted.

## Restore test

After each backup the job loads the new copy into the test database and checks three things: every table is back with the same number of rows, the view works, and the triggers exist. Then it empties the test database. The result shows on the status pages and turns them to *Needs attention* when:

- the last backup failed,
- the newest copy is more than 36 hours old,
- the last restore test failed, or
- no restore test has passed in 8 days.

Administrators can also click **Back up now** or **Test restore** on Monitoring & Maintenance. All three buttons are recorded in the audit trail.

## Restore for real

```bash
php tools/backup-restore.php list                                   # every copy, newest first
php tools/backup-restore.php restore daily/atiera_db-2026-11-29_020000.sql.gz.enc atiera_copy
php tools/backup-restore.php restore weekly/atiera_db-2026-11-23_020000.sql.gz.enc atiera_db --overwrite
php tools/backup-restore.php decrypt <file> plain.sql                # plain SQL for phpMyAdmin; delete it afterwards
```

- **Into a new database:** create it first (empty), then restore into it.
- **Into the live database:** you must add `--overwrite`. Before anything is replaced, a fresh backup of the current data is made, so the restore itself can be undone.
- **A downloaded copy:** give its path instead of a name. The `.env` key must be the one used when it was made.

CI does the same on every push: it builds a new database, backs it up and restores it ([.github/workflows/ci.yml](../.github/workflows/ci.yml)).
