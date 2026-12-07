<?php

require_once __DIR__ . '/../../bootstrap/app.php';
header('Location: ' . app_url('/timeCheck/setOfficeLocation.php'), true, 302);
exit;
