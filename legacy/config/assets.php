<?php

/** Ordered browser assets, relative to the public application root. */
return [
    'assets/css/tailwind.css',
    'assets/css/theme.css',
    'assets/css/app.css',
    'assets/css/sidebar.css',
    'assets/vendor/datatables/css/dataTables-2.3.8.min.css',
    'assets/css/components.css',
    'assets/js/theme.js',
    'assets/js/csrf.js',
    // jQuery and DataTables load before the page (not deferred): older pages call $() inline.
    'assets/vendor/jquery/jquery-3.7.1.min.js',
    'assets/vendor/datatables/js/dataTables-2.3.8.min.js',
    'assets/js/page-runtime.js',
    'assets/js/ui.js',
    'assets/js/sidebar.js',
    'assets/js/components.js',
    'assets/js/datatables.js',
    'assets/js/table-export.js',
    'assets/js/navigation.js',
    'assets/js/step-up.js',
    'assets/js/manager-override.js',
];
