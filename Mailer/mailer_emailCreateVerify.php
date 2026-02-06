<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function sendVerificationEmail($email, $username, $verification_link, $expiryHours = 24) {
    try {
        // Load .env file - try multiple locations
        $possiblePaths = [
            __DIR__ . '/..',                    // public_html
            __DIR__ . '/..',                       // parent directory of Mailer
            dirname(__DIR__, 2),                   // two levels up from Mailer
            '/Applications/XAMPP/xamppfiles/htdocs/public_html', // Full path
        ];
        
        $envPath = null;
        foreach ($possiblePaths as $path) {
            $envFile = $path . '/.env';
            error_log("Checking for .env at: " . $envFile);
            if (file_exists($envFile)) {
                $envPath = $path;
                error_log("✅ Found .env at: " . $envPath);
                break;
            }
        }
        
        if (!$envPath) {
            error_log('❌ .env file not found in any searched location');
            return false;
        }
        
        // Load the environment file
        $dotenv = Dotenv\Dotenv::createImmutable($envPath);
        $dotenv->load();
        
        // Get email configuration with fallbacks
        $mailHost = $_ENV['MAIL_HOST'] ?? getenv('MAIL_HOST');
        $mailUsername = $_ENV['MAIL_USERNAME'] ?? getenv('MAIL_USERNAME');
        $mailPassword = $_ENV['MAIL_PASSWORD'] ?? getenv('MAIL_PASSWORD');
        $mailPort = $_ENV['MAIL_PORT'] ?? getenv('MAIL_PORT') ?: 587;
        $mailFromName = $_ENV['MAIL_FROM_NAME'] ?? getenv('MAIL_FROM_NAME') ?: 'System';
        
        // Check if all required settings are present
        if (empty($mailHost) || empty($mailUsername) || empty($mailPassword)) {
            error_log("❌ Missing email configuration:");
            error_log("Host: " . ($mailHost ? 'SET' : 'MISSING'));
            error_log("Username: " . ($mailUsername ? 'SET' : 'MISSING'));
            error_log("Password: " . ($mailPassword ? 'SET' : 'MISSING'));
            return false;
        }
        
        $mail = new PHPMailer(true);
        
        $mail->isSMTP();
        $mail->Host       = $mailHost;
        $mail->SMTPAuth   = true;
        $mail->Username   = $mailUsername;
        $mail->Password   = $mailPassword;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = (int)$mailPort;
        
        $mail->setFrom($mailUsername, $mailFromName);
        $mail->addAddress($email);
        
        $mail->isHTML(true);
        $mail->Subject = 'Verify Your Email Address';
        
        $htmlBody = "
        <html>
        <head>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0; }
                .content { background: #f9f9f9; padding: 30px; border-radius: 0 0 10px 10px; }
                .button { display: inline-block; background: linear-gradient(135deg, #4CAF50 0%, #2E7D32 100%); color: white; padding: 12px 30px; text-decoration: none; border-radius: 5px; font-weight: bold; margin: 20px 0; }
                .code { font-size: 18px; background: #f1f1f1; padding: 15px; border-radius: 5px; word-break: break-all; margin: 20px 0; }
                .footer { margin-top: 30px; padding-top: 20px; border-top: 1px solid #ddd; color: #777; font-size: 12px; text-align: center; }
                .warning { color: #ff9800; font-weight: bold; }
                .success { color: #4CAF50; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>📧 Verify Your Email Address</h1>
                </div>
                <div class='content'>
                    <p>Hello <strong>" . htmlspecialchars($username) . "</strong>,</p>
                    
                    <p>Thank you for registering with us! To complete your account setup and start using our services, please verify your email address by clicking the button below:</p>
                    
                    <div style='text-align: center; margin: 30px 0;'>
                        <a href='$verification_link' class='button'>Verify Email Address</a>
                    </div>
                    
                    <p>Or copy and paste this link into your browser:</p>
                    <div class='code'>$verification_link</div>
                    
                    <p class='warning'>⚠️ This verification link will expire in $expiryHours hours</p>
                    
                    <p>Once verified, you'll be able to:</p>
                    <ul>
                        <li>Access your account dashboard</li>
                        <li>Use all system features</li>
                        <li>Receive important notifications</li>
                    </ul>
                    
                    <p>If you didn't create this account, please ignore this email.</p>
                    
                    <div class='footer'>
                        <p>This is an automated verification message from our system.</p>
                        <p>Please do not reply to this email.</p>
                    </div>
                </div>
            </div>
        </body>
        </html>
        ";
        
        $mail->Body = $htmlBody;
        
        $mail->AltBody = "Verify Your Email Address\n\nHello $username,\n\nPlease verify your email address by clicking this link:\n$verification_link\n\nThis link expires in $expiryHours hours.\n\nIf you didn't create this account, please ignore this email.";
        
        $mail->send();
        error_log("✅ Verification email sent successfully to: " . $email);
        return true;
    } catch (Exception $e) {
        error_log("❌ Mailer Error: {$mail->ErrorInfo}");
        return false;
    }
}