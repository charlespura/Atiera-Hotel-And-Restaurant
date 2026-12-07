<?php

/** Old address of the leave page (links in older notifications and bookmarks): it opens Leave requests. */
require_once __DIR__ . '/../../bootstrap/app.php';
hr_redirect(app_url('/leave/assignLeave.php' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : '')));
