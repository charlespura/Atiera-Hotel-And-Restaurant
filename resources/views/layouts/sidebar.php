<?php
// Isolate shared navigation variables from each module's controller scope.
(static function () {
    require __DIR__ . '/navigation.php';
})();
