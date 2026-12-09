<?php

return [
    'legacy_bridge' => (bool) env('LEGACY_BRIDGE', true),
    'data_key' => env('HR_DATA_KEY'),
    'audit_retention_days' => (int) env('AUDIT_RETENTION_DAYS', 365),
];
