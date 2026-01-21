<?php
require "config.php";
if(!isset($_SESSION['super_admin'])) header("Location: login.php");
?>
<h2>Welcome, <?= $_SESSION['super_admin'] ?></h2>
<div>
    <div onclick="go('HR1')">HR1</div>
    <div onclick="go('HR2')">HR2</div>
    <div onclick="go('HR3')">HR3</div>
    <div onclick="go('HR4')">HR4</div>
      <div onclick="go('FIN1')">FIN1</div>

</div>
<a href="logout.php">Logout</a>
<script>
function go(dep){
    window.location.href = "go_department.php?dep=" + dep;
}
</script>
