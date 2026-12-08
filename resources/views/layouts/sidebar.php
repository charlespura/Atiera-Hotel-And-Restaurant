<?php

// Isolate shared navigation variables from each module's controller scope.
(static function () {
    require __DIR__ . '/navigation.php';
})();

// Live Office: note which page this person has open now (one row per person, no history; app/Shared/Executive/presence.php).
require_once dirname(__DIR__, 3) . '/app/Shared/Executive/presence.php';
hr_presence_touch();
