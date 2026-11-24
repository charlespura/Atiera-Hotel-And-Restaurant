<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';
require hr3_path('vendor/autoload.php');

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function sendDeviceVerificationCode($email, $verificationCode, $deviceName = "New Device", $expiryMinutes = 10) {
    try {
        // Debug: Show current directory
        error_log("Current directory: " . __DIR__);
        
        // Load .env file - try multiple locations
        $possiblePaths = [
            HR3_ROOT,                              // project root
            dirname(HR3_ROOT),                      // shared-host parent directory
            '/Applications/XAMPP/xamppfiles/htdocs/AtieraHotelAndRestaurant', // Full path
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
        
        // Debug: Check if environment variables are loaded
        error_log("MAIL_HOST: " . ($_ENV['MAIL_HOST'] ?? 'NOT SET'));
        error_log("MAIL_USERNAME: " . ($_ENV['MAIL_USERNAME'] ?? 'NOT SET'));
        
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
        $mail->Subject = 'Device Verification Code';
        
        $htmlBody = "
        <html>
        <head>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0; }
                .content { background: #f9f9f9; padding: 30px; border-radius: 0 0 10px 10px; }
                .code { font-size: 32px; font-weight: bold; letter-spacing: 10px; color: #667eea; text-align: center; margin: 30px 0; padding: 20px; background: white; border-radius: 8px; border: 2px dashed #667eea; }
                .device-info { background: #fff; padding: 15px; border-left: 4px solid #4CAF50; margin: 20px 0; }
                .footer { margin-top: 30px; padding-top: 20px; border-top: 1px solid #ddd; color: #777; font-size: 12px; text-align: center; }
                .warning { color: #ff9800; font-weight: bold; }
                .success { color: #4CAF50; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>🔐 Device Verification Required</h1>
                </div>
                <div class='content'>
                    <p>Hello,</p>
                    <p>A new sign-in attempt was detected from:</p>
                    
                    <div class='device-info'>
                        <strong>Device:</strong> $deviceName<br>
                        <strong>Time:</strong> " . date('Y-m-d H:i:s') . "<br>
                        <strong>Location:</strong> " . ($_SERVER['REMOTE_ADDR'] ?? 'Unknown') . "
                    </div>
                    
                    <p>To verify this device and allow access for <strong class='success'>10 days</strong>, please use the verification code below:</p>
                    
                    <div class='code'>$verificationCode</div>
                    
                    <p class='warning'>⚠️ This code will expire in $expiryMinutes minutes</p>
                    
                    <p>Once verified, this device will be trusted for 10 days and won't require verification on future logins.</p>
                    
                    <p>If you didn't attempt to sign in from this device, please:</p>
                    <ol>
                        <li>Ignore this email</li>
                        <li>Change your password immediately</li>
                        <li>Contact support if needed</li>
                    </ol>
                    
                    <div class='footer'>
                        <p>This is an automated security message from the system.</p>
                        <p>Please do not reply to this email.</p>
                    </div>
                </div>
            </div>
        </body>
        </html>
        ";
        
        $mail->Body = $htmlBody;
        
        $mail->AltBody = "Device Verification Code: $verificationCode\n\nDevice: $deviceName\nTime: " . date('Y-m-d H:i:s') . "\nIP: " . ($_SERVER['REMOTE_ADDR'] ?? 'Unknown') . "\n\nEnter this code to verify your device. This device will be trusted for 10 days. Code expires in $expiryMinutes minutes.";
        
        $mail->send();
        error_log("✅ Email sent successfully to: " . $email);
        return true;
    } catch (Exception $e) {
        error_log("❌ Mailer Error: {$mail->ErrorInfo}");
        return false;
    }
}

function sendLoginSuccessNotification($email, $deviceName, $ipAddress) {
    try {
        // Load .env from the same location
        $possiblePaths = [
            HR3_ROOT,
            dirname(HR3_ROOT),
            '/Applications/XAMPP/xamppfiles/htdocs/AtieraHotelAndRestaurant',
        ];
        
        $envPath = null;
        foreach ($possiblePaths as $path) {
            if (file_exists($path . '/.env')) {
                $envPath = $path;
                break;
            }
        }
        
        if (!$envPath) {
            error_log('❌ .env file not found for success notification');
            return false;
        }
        
        $dotenv = Dotenv\Dotenv::createImmutable($envPath);
        $dotenv->safeLoad(); // Use safeLoad to avoid exceptions if .env is missing
        
        // Get email configuration
        $mailHost = $_ENV['MAIL_HOST'] ?? getenv('MAIL_HOST');
        $mailUsername = $_ENV['MAIL_USERNAME'] ?? getenv('MAIL_USERNAME');
        $mailPassword = $_ENV['MAIL_PASSWORD'] ?? getenv('MAIL_PASSWORD');
        $mailPort = $_ENV['MAIL_PORT'] ?? getenv('MAIL_PORT') ?: 587;
        $mailFromName = $_ENV['MAIL_FROM_NAME'] ?? getenv('MAIL_FROM_NAME') ?: 'System';
        
        if (empty($mailHost) || empty($mailUsername) || empty($mailPassword)) {
            error_log("❌ Missing email configuration for success notification");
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
        $mail->Subject = 'Login Successful - New Device Authorized';
        
        $htmlBody = "
        <html>
        <head>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: linear-gradient(135deg, #4CAF50 0%, #2E7D32 100%); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0; }
                .content { background: #f9f9f9; padding: 30px; border-radius: 0 0 10px 10px; }
                .info-box { background: #fff; padding: 15px; border-left: 4px solid #4CAF50; margin: 20px 0; }
                .success { color: #4CAF50; font-weight: bold; }
                .warning { color: #ff9800; }
                .footer { margin-top: 30px; padding-top: 20px; border-top: 1px solid #ddd; color: #777; font-size: 12px; text-align: center; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>✅ Login Successful</h1>
                </div>
                <div class='content'>
                    <p>Hello,</p>
                    <p>Your account was successfully accessed from a new device that has been verified and authorized.</p>
                    
                    <div class='info-box'>
                        <strong>Device:</strong> $deviceName<br>
                        <strong>Time:</strong> " . date('Y-m-d H:i:s') . "<br>
                        <strong>IP Address:</strong> $ipAddress<br>
                        <strong>Status:</strong> <span class='success'>✅ Authorized</span>
                    </div>
                    
                    <p><strong class='success'>✓ This device is now trusted</strong> and will not require verification for <strong>10 days</strong>.</p>
                    
                    <p class='warning'>⚠️ If this was not you:</p>
                    <ol>
                        <li>Change your password immediately</li>
                        <li>Review your account activity</li>
                        <li>Contact support</li>
                    </ol>
                    
                    <div class='footer'>
                        <p>This is a security notification from our system.</p>
                        <p>To manage trusted devices, visit your account settings.</p>
                    </div>
                </div>
            </div>
        </body>
        </html>
        ";
        
        $mail->Body = $htmlBody;
        $mail->AltBody = "Login Successful\n\nA new device has been authorized for your account.\nDevice: $deviceName\nTime: " . date('Y-m-d H:i:s') . "\nIP: $ipAddress\n\nThis device will be trusted for 10 days.\nIf this wasn't you, please change your password immediately.";
        
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("❌ Mailer Error for success notification: {$mail->ErrorInfo}");
        return false;
    }
}

// Test function to check email configuration
function testEmailConfiguration() {
    $possiblePaths = [
        HR3_ROOT,
        dirname(HR3_ROOT),
        '/Applications/XAMPP/xamppfiles/htdocs/AtieraHotelAndRestaurant',
    ];
    
    foreach ($possiblePaths as $path) {
        $envFile = $path . '/.env';
        if (file_exists($envFile)) {
            echo "✅ Found .env at: " . $envFile . "<br>";
            
            // Load the .env file
            $dotenv = Dotenv\Dotenv::createImmutable($path);
            $dotenv->load();
            
            // Check variables
            echo "MAIL_HOST: " . ($_ENV['MAIL_HOST'] ?? 'NOT SET') . "<br>";
            echo "MAIL_USERNAME: " . ($_ENV['MAIL_USERNAME'] ?? 'NOT SET') . "<br>";
            echo "MAIL_PASSWORD: " . (($_ENV['MAIL_PASSWORD'] ?? '') ? 'SET' : 'NOT SET') . "<br>";
            echo "MAIL_PORT: " . ($_ENV['MAIL_PORT'] ?? 'NOT SET') . "<br>";
            echo "MAIL_FROM_NAME: " . ($_ENV['MAIL_FROM_NAME'] ?? 'NOT SET') . "<br>";
            
            return true;
        }
    }
    
    echo "❌ .env file not found in any searched location<br>";
    return false;
}

// Uncomment to test configuration:
// testEmailConfiguration();
?>