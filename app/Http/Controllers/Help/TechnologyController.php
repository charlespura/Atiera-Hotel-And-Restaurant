<?php
require_once dirname(__DIR__, 4) . '/bootstrap/paths.php';

if (session_status() === PHP_SESSION_NONE) { session_start(); }

$stack = [
    [
        'title' => 'Core Languages',
        'items' => [
            'HTML',
            'CSS',
            'JavaScript',
            'PHP',
            'SQL'
        ]
    ],
    [
        'title' => 'Frontend UI Libraries',
        'items' => [
            'Tailwind CSS',
            'jQuery',
            'DataTables',
            'Select2',
            'Chart.js',
            'Three.js',
            'Google Fonts'
        ]
    ],
    [
        'title' => 'Backend / PHP Packages',
        'items' => [
            'MySQLi',
            'Composer',
            'mPDF',
            'PhpSpreadsheet',
            'PHPMailer',
            'vlucas/phpdotenv',
            'FPDI',
            'HTMLPurifier'
        ]
    ],
    [
        'title' => 'Database',
        'items' => [
            'MySQL',
            'MariaDB-compatible SQL structure'
        ]
    ],
    [
        'title' => 'Browser and Device APIs',
        'items' => [
            'Fetch API',
            'Local Storage',
            'Session Storage',
            'Geolocation API',
            'MediaDevices.getUserMedia',
            'SpeechRecognition / webkitSpeechRecognition',
            'SpeechSynthesis',
            'Canvas API',
            'iframe embedding'
        ]
    ],
    [
        'title' => 'AI / Vision / Identity Features',
        'items' => [
            'Python face service (OpenCV YuNet + SFace, MediaPipe), on this computer only',
            'Gemini API',
            'Google Authenticator TOTP',
            'Google reCAPTCHA'
        ]
    ],
    [
        'title' => 'External Services and Integrations',
        'items' => [
            'Discord Bot API',
            'Discord OAuth2',
            'Firebase Authentication',
            'SMTP email delivery'
        ]
    ],
    [
        'title' => 'Project Tooling / Environment',
        'items' => [
            'Node.js',
            'npm',
            '@tailwindcss/cli',
            'Tailwind CSS v4 build pipeline',
            'XAMPP / Apache local environment',
            'Git'
        ]
    ],
    [
        'title' => 'Custom Modules Built In This Project',
        'items' => [
            'Time and Attendance',
            'Shift Scheduling',
            'Timesheet Management',
            'Leave Management',
            'Claims Management',
            'User Management',
            'Mobile API endpoints',
            'Chatbot features',
            'Notification management'
        ]
    ]
];
?>
<?php
require APP_ROOT . '/resources/views/help/technology.php';
