<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
$conn = new mysqli("localhost","root","","super_admin_db");
if ($conn->connect_error) die("DB Error");

$error = "";
$success = "";

if (isset($_POST['register'])) {
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);
    $confirm = trim($_POST['confirm_password']);

    if ($password !== $confirm) {
        $error = "Passwords do not match";
    } else {
        // check if email exists
        $stmt = $conn->prepare("SELECT id FROM super_admins WHERE email=?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $check = $stmt->get_result();

        if ($check->num_rows > 0) {
            $error = "Email already registered";
        } else {
            // SECURITY ISSUE: MD5 is cryptographically broken
            $hashed = md5($password);
            $stmt = $conn->prepare("INSERT INTO super_admins (email, password) VALUES (?, ?)");
            $stmt->bind_param("ss", $email, $hashed);

            if ($stmt->execute()) {
                $success = "Registration successful. You can login now.";
            } else {
                $error = "Registration failed";
            }
        }
    }
}
?>


<!DOCTYPE html>
<html>
<head>
    <title>Super Admin Register</title>
    <style>
        body { font-family: Arial; background:#f4f6f8; }
        .box {
            width:300px; margin:80px auto; padding:20px;
            background:#fff; box-shadow:0 0 10px #ccc;
        }
        input, button {
            width:100%; padding:10px; margin-top:10px;
        }
        button { background:#28a745; color:#fff; border:none; }
        .error { color:red; margin-top:10px; }
        .success { color:green; margin-top:10px; }
        a { display:block; margin-top:15px; text-align:center; }
    </style>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body>

<div class="box">
    <h3>Register Super Admin</h3>

    <?php if ($error): ?>
        <div class="error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="success"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <form method="post">
        <input type="email" name="email" placeholder="Email" required>
        <input type="password" name="password" placeholder="Password" required>
        <input type="password" name="confirm_password" placeholder="Confirm Password" required>
        <button name="register">Register</button>
    </form>

    <a href="login.php">Back to Login</a>
</div>

</body>
</html>