<?php

return [
    'legacy_bridge' => (bool) env('LEGACY_BRIDGE', true),
    'data_key' => env('HR_DATA_KEY'),
    'audit_retention_days' => (int) env('AUDIT_RETENTION_DAYS', 365),
    // Data shared with the old pages while legacy/ exists: backups, the scheduled jobs' status file, private files.
    'data_root' => env('ATIERA_DATA_ROOT', base_path('legacy/storage')),
    // Backups: BACKUP_KEY ("base64:" + 32 bytes), else HR_DATA_KEY; the restore test fills and empties this database.
    'backup_key' => env('BACKUP_KEY'),
    'backup_test_database' => env('BACKUP_TEST_DB_NAME'),
];
