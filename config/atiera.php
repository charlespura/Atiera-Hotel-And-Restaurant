<?php

return [
    'data_key' => env('HR_DATA_KEY'),
    'audit_retention_days' => (int) env('AUDIT_RETENTION_DAYS', 365),
    'sign_in_support' => [
        'email' => env('ATIERA_SIGN_IN_SUPPORT_EMAIL'),
        'phone' => env('ATIERA_SIGN_IN_SUPPORT_PHONE'),
        'hours' => env('ATIERA_SIGN_IN_SUPPORT_HOURS'),
    ],
    // Backups, reports, chatbot data, the scheduled jobs' status file (logs/) and private files (private/hr).
    // Was legacy/storage; `php artisan atiera:move-legacy-files` moves what an older install still has there.
    'data_root' => env('ATIERA_DATA_ROOT', storage_path()),
    // ATIERAbot evaluation dataset (php artisan chatbot:eval, chatbot:review-cases).
    'chatbot_eval_path' => resource_path('chatbot/eval'),
    // Backups: BACKUP_KEY ("base64:" + 32 bytes), else HR_DATA_KEY; the restore test fills and empties this database.
    'backup_key' => env('BACKUP_KEY'),
    'backup_test_database' => env('BACKUP_TEST_DB_NAME'),
];
