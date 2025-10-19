<?php
// Enable error display (for debugging only — disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

// Include your DB connection
include __DIR__ . '/../dbconnection/mainDb.php';

// ---- CONFIG ----
$client_id     = '1418948681310404670';
$client_secret = 'oVFjNWBVgMBNYTpCf53VrFyZU7QpU9Rk';
$redirect_uri  = 'https://hr3.atierahotelandrestaurant.com/shift/discord_callback.php'; // Must exactly match Discord portal
$token_url     = 'https://discord.com/api/oauth2/token';
$user_url      = 'https://discord.com/api/users/@me';

// ---- 1️⃣ Get OAuth parameters ----
$employee_id = $_GET['state'] ?? null;  // state carries your employee_id
$code        = $_GET['code'] ?? null;

if (!$employee_id || !$code) {
    die("Error: Missing employee_id or OAuth code.");
}

// ---- 2️⃣ Exchange code for access token ----
$data = [
    'client_id'     => $client_id,
    'client_secret' => $client_secret,
    'grant_type'    => 'authorization_code',
    'code'          => $code,
    'redirect_uri'  => $redirect_uri,
    'scope'         => 'identify email', // include email if needed
];

$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => $token_url,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query($data),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/x-www-form-urlencoded'
    ],
]);
$response = curl_exec($ch);
if (curl_errno($ch)) {
    die('Curl error: ' . curl_error($ch));
}
curl_close($ch);

$tokenData = json_decode($response, true);
$access_token = $tokenData['access_token'] ?? null;

if (!$access_token) {
    die("Error: Failed to get access token.<br><pre>" . htmlspecialchars($response) . "</pre>");
}

// ---- 3️⃣ Fetch Discord user info ----
$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => $user_url,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        "Authorization: Bearer $access_token"
    ],
]);
$userResponse = curl_exec($ch);
if (curl_errno($ch)) {
    die('Curl error: ' . curl_error($ch));
}
curl_close($ch);

$userData = json_decode($userResponse, true);
$discord_id     = $userData['id'] ?? null;
$username       = $userData['username'] ?? null;
$discriminator  = $userData['discriminator'] ?? null;
$email          = $userData['email'] ?? null;
$full_username  = $username && $discriminator ? "{$username}#{$discriminator}" : $username;

if (!$discord_id) {
    die("Error: Failed to get Discord user data.<br><pre>" . htmlspecialchars($userResponse) . "</pre>");
}

// ---- 4️⃣ Save to database ----
// Make sure your table employee_discord has a UNIQUE constraint on employee_id
$stmt = $conn->prepare("
    INSERT INTO employee_discord (employee_id, discord_id, username, email, updated_at)
    VALUES (?, ?, ?, ?, NOW())
    ON DUPLICATE KEY UPDATE
        discord_id = VALUES(discord_id),
        username = VALUES(username),
        email = VALUES(email),
        updated_at = NOW()
");
$stmt->bind_param("ssss", $employee_id, $discord_id, $full_username, $email);

if (!$stmt->execute()) {
    die("DB Error: " . $stmt->error);
}
$stmt->close();

// ---- 5️⃣ Success message (or redirect) ----
echo "<h3>✅ Discord linked successfully!</h3>";
echo "<p>Employee ID: $employee_id</p>";
echo "<p>Discord: $full_username</p>";
echo "<p>Email: $email</p>";

// Optional: redirect back to your app
// header("Location: /shift/success.php?employee_id=" . urlencode($employee_id));
// exit;
?>
