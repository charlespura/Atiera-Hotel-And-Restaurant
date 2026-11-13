<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require __DIR__ . "/../../config/database/superadmin.php";


$error = "";

if(isset($_POST['login'])){
    $email = $_POST['email'];
    $password = md5($_POST['password']);

    $stmt = $conn->prepare("SELECT id FROM super_admins WHERE email=? AND password=?");
    $stmt->bind_param("ss", $email, $password);
    $stmt->execute();
    $res = $stmt->get_result();

    if($res->num_rows === 1){
        $_SESSION['super_admin'] = $email;

        // Update last_login now that login is successful
        $stmt2 = $conn->prepare("UPDATE super_admins SET last_login = NOW() WHERE email=?");
        $stmt2->bind_param("s", $email);
        $stmt2->execute();

        header("Location: dashboard.php");
        exit;
    } else {
        $error = "Invalid email or password";
    }
}
?>

<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html>
<head>
    <title>Super Admin Login</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body>
<h2>Super Admin Login</h2>
<form method="post">
<input type="email" name="email" placeholder="Email" required>
<input type="password" name="password" placeholder="Password" required>
<button name="login">Login</button>
</form>
<?php if($error) echo "<p style='color:red'>$error</p>"; ?>
</body>
</html>
