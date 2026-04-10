<?php
include __DIR__ . '/include/theme-sync.php';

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
            'face-api.js',
            'Face++ API',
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
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Skills and Technologies</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/public_html/src/output.css">
    <link rel="icon" type="image/png" href="picture/logo2.png">
    <style>
        :root {
            color-scheme: light;
            --page-bg: linear-gradient(135deg, #f8fafc 0%, #dbeafe 100%);
            --card-bg: rgba(255, 255, 255, 0.86);
            --card-border: rgba(148, 163, 184, 0.25);
            --text-main: #0f172a;
            --text-muted: #475569;
            --pill-bg: #e0f2fe;
            --pill-text: #0c4a6e;
            --pill-border: rgba(14, 116, 144, 0.14);
            --hero-a: #0f172a;
            --hero-b: #1d4ed8;
        }

        :root[data-theme='dark'] {
            color-scheme: dark;
            --page-bg: linear-gradient(135deg, #020617 0%, #0f172a 55%, #172554 100%);
            --card-bg: rgba(15, 23, 42, 0.82);
            --card-border: rgba(148, 163, 184, 0.14);
            --text-main: #e2e8f0;
            --text-muted: #94a3b8;
            --pill-bg: rgba(14, 165, 233, 0.14);
            --pill-text: #bae6fd;
            --pill-border: rgba(56, 189, 248, 0.18);
            --hero-a: #f8fafc;
            --hero-b: #7dd3fc;
        }

        body {
            background: var(--page-bg);
            color: var(--text-main);
        }

        .glass-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
        }

        .tech-pill {
            background: var(--pill-bg);
            color: var(--pill-text);
            border: 1px solid var(--pill-border);
        }

        .hero-title {
            background: linear-gradient(90deg, var(--hero-a), var(--hero-b));
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }
    </style>
</head>
<body class="min-h-screen">
    <main class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
        <section class="glass-card overflow-hidden rounded-3xl p-8 shadow-2xl shadow-slate-900/10">
            <div class="mb-10">
                <p class="text-sm font-semibold uppercase tracking-[0.28em]" style="color: var(--text-muted);">
                    public_html stack inventory
                </p>
                <h1 class="hero-title mt-3 text-4xl font-black tracking-tight sm:text-5xl">
                    Skills and Technologies Used
                </h1>
                <p class="mt-4 max-w-3xl text-base sm:text-lg" style="color: var(--text-muted);">
                    This page was built from the files inside this project and lists the languages, libraries,
                    tools, packages, APIs, browser features, and integrations currently used in your system.
                </p>
            </div>

            <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                <?php foreach ($stack as $group): ?>
                    <section class="glass-card rounded-2xl p-6 shadow-lg shadow-slate-900/5">
                        <h2 class="text-xl font-bold"><?php echo htmlspecialchars($group['title'], ENT_QUOTES, 'UTF-8'); ?></h2>
                        <div class="mt-4 flex flex-wrap gap-2">
                            <?php foreach ($group['items'] as $item): ?>
                                <span class="tech-pill inline-flex rounded-full px-3 py-2 text-sm font-semibold">
                                    <?php echo htmlspecialchars($item, ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>

            <section class="glass-card mt-8 rounded-2xl p-6 shadow-lg shadow-slate-900/5">
                <h2 class="text-xl font-bold">Detected from the codebase</h2>
                <p class="mt-3 leading-7" style="color: var(--text-muted);">
                    Examples found while scanning: Tailwind CDN and compiled Tailwind output, jQuery with DataTables
                    and Select2, Chart.js dashboards, Three.js in the 404 page, face-api.js for camera-based
                    attendance, Face++ verification, Discord bot messaging and OAuth, Firebase auth config,
                    Gemini usage in chatbot testing, PHPMailer SMTP, mPDF and PhpSpreadsheet exports, Dotenv-based
                    environment loading, Google reCAPTCHA, and Google Authenticator-based 2FA.
                </p>
            </section>
        </section>
    </main>
</body>
</html>
