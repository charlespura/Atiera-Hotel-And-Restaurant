<?php
require __DIR__ . "/../../config/legacy/hr3/config.php";
if(!isset($_SESSION['hr_user'])) die("Unauthorized");
?>
<h2>HR3 Dashboard</h2>
<p>Logged in as: <?= $_SESSION['hr_user']['email'] ?></p>
