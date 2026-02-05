<?php

require __DIR__ . '/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use Dotenv\Dotenv;

// Possible locations for .env (local + shared hosting)
$possiblePaths = [
    __DIR__,                    // same folder as mailer.php (localhost usually)
    dirname(__DIR__),           // one level up (your domain case)
    dirname(dirname(__DIR__)),  // two levels up (just in case)
];

$envPath = null;

foreach ($possiblePaths as $path) {
    if (file_exists($path . '/.env')) {
        $envPath = $path;
        break;
    }
}

if (!$envPath) {
    die('❌ .env file not found. Please place it in project root or public_html.');
}

$dotenv = Dotenv::createImmutable($envPath);
$dotenv->load();

$mail = new PHPMailer(true);

try {
    $mail->isSMTP();
    $mail->Host       = $_ENV['MAIL_HOST'];
    $mail->SMTPAuth   = true;
    $mail->Username   = $_ENV['MAIL_USERNAME'];
    $mail->Password   = $_ENV['MAIL_PASSWORD'];
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = $_ENV['MAIL_PORT'];

    $mail->setFrom($_ENV['MAIL_USERNAME'], $_ENV['MAIL_FROM_NAME']);
    $mail->addAddress('user5@demo.atiera.test');

    $mail->Subject = 'Test Email';
    $mail->Body    = 'PHPMailer is working with .env on localhost & domain 🎉';

    $mail->send();
    echo '✅ Email sent successfully!';
} catch (Exception $e) {
    echo "❌ Mailer Error: {$mail->ErrorInfo}";
}
