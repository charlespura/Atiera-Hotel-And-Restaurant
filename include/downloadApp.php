<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
date_default_timezone_set('Asia/Manila');

// Detect if we're running on localhost
$host = $_SERVER['HTTP_HOST'] ?? '';
$isLocal = in_array($host, ['localhost', '127.0.0.1', '::1']) || 
           strpos($host, '.local') !== false || 
           strpos($host, '192.168.') !== false;

require __DIR__ . '/../config/GoogleAuthenticator-master/PHPGangsta/GoogleAuthenticator.php';
include __DIR__ . '/../dbconnection/mainDb.php';
$mainConn = $conn;

$ga = new PHPGangsta_GoogleAuthenticator();

// Get theme preference from multiple sources
$theme = 'light'; // default

// 1. Check if theme is passed via URL parameter (for immediate switching)
if (isset($_GET['theme']) && in_array($_GET['theme'], ['light', 'dark'])) {
    $theme = $_GET['theme'];
    setcookie('theme', $theme, time() + (86400 * 365), '/'); // 1 year
}
// 2. Check cookie
elseif (isset($_COOKIE['theme']) && in_array($_COOKIE['theme'], ['light', 'dark'])) {
    $theme = $_COOKIE['theme'];
}
// 3. Check session
elseif (isset($_SESSION['theme']) && in_array($_SESSION['theme'], ['light', 'dark'])) {
    $theme = $_SESSION['theme'];
}

// Store in session for future requests
$_SESSION['theme'] = $theme;

// Base path for images
$basePath = '/public_html/picture/';
$mobileUiPath = $basePath . 'mobileUi/';

// Array of screenshot images with their alt text - using proper filenames
$screenshots = [
    'login.jpg' => 'Login Screen',
    'dashboardhome.jpg' => 'Dashboard Home',
    'dashboardhome2.jpg' => 'Dashboard Overview',
    'facerecogmobile.jpg' => 'Face Recognition',
    'claims2.jpg' => 'Claims Management',
    'claims2 (1).jpg' => 'Claims Details',
    'logout.jpg' => 'Logout Screen',
    'notification.jpg' => 'Notifications',
    'profile.jpg' => 'User Profile',
    'profile2.jpg' => 'Profile Settings',
    'schedule.jpg' => 'Schedule View',
    'schedule2.jpg' => 'Schedule Details',
    'schedule3.jpg' => 'Shift Schedule',
    'timesheet.jpg' => 'Timesheet'
];

// Decorative images array
$decorativeImages = [
    'dashboardhome.jpg',
    'facerecogmobile.jpg',
    'claims2.jpg',
    'profile.jpg'
];
?>
<!-- 

*** © 2025 ATIERA BSIT 4101 CLUSTER 1 ***

    ________________.________________________    _____   
  /  _  \__    ___/|   \_   _____/\______   \  /  _  \  
 /  /_\  \|    |   |   ||    __)_  |       _/ /  /_\  \ 
/    |    \    |   |   ||        \ |    |   \/    |    \
\____|__  /____|   |___/_______  / |____|_  /\____|__  /
        \/                     \/         \/         \/ 
                                                        
                                                        
                                                        
                                                        
                                                        
                                                        
   ___ ___ ______________________________.____          
  /   |   \\_____  \__    ___/\_   _____/|    |         
 /    ~    \/   |   \|    |    |    __)_ |    |         
 \    Y    /    |    \    |    |        \|    |___      
  \___|_  /\_______  /____|   /_______  /|_______ \     
        \/         \/                 \/         \/     
                                                        
                                                        
                                                        
                                                        
                                                        
                                                        
  ____                                                  
 /  _ \                                                 
 >  _ </\                                               
/  <_\ \/                                               
\_____\ \                                               
       \/                                               
                                                        
                                                        
                                                        
                                                        
                                                        
                                                        
 _____________________ _________                        
 \______   \_   _____//   _____/                        
  |       _/|    __)_ \_____  \                         
  |    |   \|        \/        \                        
  |____|_  /_______  /_______  /                        
         \/        \/         \/                        
________________   ____ ___                             
\__    ___/  _  \ |    |   \                            
  |    | /  /_\  \|    |   /                            
  |    |/    |    \    |  /                             
  |____|\____|__  /______/                              
                \/                                      
__________    _____    __________________               
\______   \  /  _  \   \      \__    ___/               
 |       _/ /  /_\  \  /   |   \|    |                  
 |    |   \/    |    \/    |    \    |                  
 |____|_  /\____|__  /\____|__  /____|                  
        \/         \/         \/                        
                                                        
                                                        
                                                        
                                                        
                                                        
                                                        
  ___ _____________________                             
 /   |   \______   \_____  \                            
/    ~    \       _/ _(__  <                            
\    Y    /    |   \/       \                           
 \___|_  /|____|_  /______  /                           
       \/        \/       \/                            
                                                        

Welcome to ATIERA HOTEL & RESTAURANT HR3! -->

<!DOCTYPE html>
<html lang="en" class="scroll-smooth antialiased <?php echo $theme === 'dark' ? 'dark' : ''; ?>">
<head>
    <meta charset="UTF-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes"/>
    <title>ATIERA — Download Mobile App</title>
    <link rel="icon" href="<?php echo $basePath; ?>logo2.png">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/public_html/src/output.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Theme variables - smooth transitions */
        :root {
            /* Light theme (default) */
            --blue-600: #1b2f73;
            --blue-700: #15265e;
            --blue-800: #0f1c49;
            --blue-900: #0a1233;
            --blue-a: #2342a6;
            --gold: #d4af37;
            --gold-light: #f5d97a;
            --gold-dark: #b8960c;
            
            /* Light theme colors */
            --bg-primary: #ffffff;
            --bg-secondary: #f3f4f6;
            --bg-gradient-start: #ffffff;
            --bg-gradient-end: #f3f4f6;
            --text-primary: #111827;
            --text-secondary: #4b5563;
            --text-tertiary: #6b7280;
            --text-inverse: #ffffff;
            --text-gold: #b8960c;
            --text-gold-light: #d4af37;
            --card-bg: rgba(255, 255, 255, 0.95);
            --card-bg-solid: #ffffff;
            --card-border: rgba(0, 0, 0, 0.1);
            --card-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            --nav-bg: rgba(15, 28, 73, 0.95);
            --nav-text: #ffffff;
            --wm-opa: 0.15;
            --rating-bg: rgba(0, 0, 0, 0.05);
            --feature-bg: rgba(255, 255, 255, 0.9);
            --input-bg: #ffffff;
            --input-border: #e5e7eb;
            --ring: 0 0 0 3px rgba(35, 66, 166, 0.2);
            --border-color: #e5e7eb;
            --badge-bg: #f3f4f6;
            --footer-border: #e5e7eb;
        }

        /* Dark theme */
        html.dark {
            --bg-primary: #030712;
            --bg-secondary: #111827;
            --bg-gradient-start: #0a1233;
            --bg-gradient-end: #030712;
            --text-primary: #f9fafb;
            --text-secondary: #e5e7eb;
            --text-tertiary: #9ca3af;
            --text-inverse: #111827;
            --text-gold: #f5d97a;
            --text-gold-light: #d4af37;
            --card-bg: rgba(17, 24, 39, 0.95);
            --card-bg-solid: #1f2937;
            --card-border: rgba(255, 255, 255, 0.1);
            --card-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.5), 0 10px 10px -5px rgba(0, 0, 0, 0.3);
            --nav-bg: rgba(7, 12, 38, 0.98);
            --nav-text: #f9fafb;
            --wm-opa: 0.25;
            --rating-bg: rgba(255, 255, 255, 0.1);
            --feature-bg: rgba(255, 255, 255, 0.03);
            --input-bg: #1f2937;
            --input-border: #374151;
            --ring: 0 0 0 3px rgba(212, 175, 55, 0.3);
            --border-color: #374151;
            --badge-bg: #1f2937;
            --footer-border: #374151;
        }

        /* Smooth transitions for theme switching */
        * {
            transition: background-color 0.3s ease, 
                        border-color 0.3s ease, 
                        color 0.3s ease, 
                        box-shadow 0.3s ease,
                        opacity 0.3s ease,
                        transform 0.3s ease;
        }

        body {
            min-height: 100svh;
            margin: 0;
            color: var(--text-primary);
            background: linear-gradient(135deg, var(--bg-gradient-start) 0%, var(--bg-gradient-end) 100%);
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            line-height: 1.6;
        }

        /* Text color utilities */
        .text-primary { color: var(--text-primary) !important; }
        .text-secondary { color: var(--text-secondary) !important; }
        .text-tertiary { color: var(--text-tertiary) !important; }
        .text-gold { color: var(--text-gold) !important; }
        .text-gold-light { color: var(--text-gold-light) !important; }
        .text-inverse { color: var(--text-inverse) !important; }

        /* Background utilities */
        .bg-primary { background-color: var(--bg-primary) !important; }
        .bg-secondary { background-color: var(--bg-secondary) !important; }
        .bg-card { background-color: var(--card-bg-solid) !important; }
        .border-theme { border-color: var(--border-color) !important; }

        .bg-watermark {
            position: fixed;
            inset: 0;
            z-index: -1;
            display: grid;
            place-items: center;
            pointer-events: none;
        }

        .bg-watermark img {
            width: min(820px, 70vw);
            max-height: 68vh;
            object-fit: contain;
            opacity: var(--wm-opa);
            filter: drop-shadow(0 0 26px rgba(212, 175, 55, 0.2));
        }

        /* Decorative image styles */
        .decorative-img {
            position: absolute;
            width: 160px;
            height: 160px;
            border-radius: 50%;
            object-fit: cover;
            opacity: 0.15;
            filter: blur(8px);
            pointer-events: none;
            z-index: -1;
            animation: floatSlow 20s ease-in-out infinite;
        }

        .decorative-img-1 {
            top: 10%;
            left: 5%;
            animation-delay: 0s;
        }

        .decorative-img-2 {
            bottom: 15%;
            right: 5%;
            animation-delay: -5s;
        }

        .decorative-img-3 {
            top: 40%;
            right: 10%;
            animation-delay: -10s;
        }

        .decorative-img-4 {
            bottom: 30%;
            left: 8%;
            animation-delay: -15s;
        }

        @keyframes floatSlow {
            0%, 100% {
                transform: translateY(0) rotate(0deg);
            }
            33% {
                transform: translateY(-20px) rotate(5deg);
            }
            66% {
                transform: translateY(20px) rotate(-5deg);
            }
        }

        /* Smooth page load animation */
        .page-transition {
            animation: pageFadeIn 0.6s ease-out forwards;
        }

        @keyframes pageFadeIn {
            0% {
                opacity: 0;
                transform: translateY(10px);
            }
            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Staggered reveal animations */
        .reveal {
            opacity: 0;
            transform: translateY(20px);
            animation: reveal 0.6s cubic-bezier(0.4, 0, 0.2, 1) forwards;
        }

        .reveal-delay-1 {
            animation-delay: 0.1s;
        }

        .reveal-delay-2 {
            animation-delay: 0.2s;
        }

        .reveal-delay-3 {
            animation-delay: 0.3s;
        }

        .reveal-delay-4 {
            animation-delay: 0.4s;
        }

        .reveal-delay-5 {
            animation-delay: 0.5s;
        }

        @keyframes reveal {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Hover animations */
        .card {
            background: var(--card-bg);
            backdrop-filter: blur(12px);
            border: 1px solid var(--card-border);
            border-radius: 24px;
            box-shadow: var(--card-shadow);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .card:hover {
            transform: translateY(-4px) scale(1.02);
            box-shadow: 0 30px 40px -10px rgba(0, 0, 0, 0.2);
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.6rem;
            background: linear-gradient(180deg, var(--blue-600), var(--blue-800));
            color: white;
            font-weight: 700;
            border-radius: 16px;
            padding: 1rem 1.5rem;
            border: 1px solid rgba(255, 255, 255, 0.1);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 8px 16px -4px rgba(0, 0, 0, 0.2);
            position: relative;
            overflow: hidden;
        }

        .btn::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 0;
            height: 0;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
            transform: translate(-50%, -50%);
            transition: width 0.6s, height 0.6s;
        }

        .btn:hover::after {
            width: 300px;
            height: 300px;
        }

        .btn:hover:not(:disabled) {
            background: linear-gradient(180deg, var(--blue-700), var(--blue-900));
            transform: translateY(-4px) scale(1.05);
            box-shadow: 0 16px 32px -8px rgba(0, 0, 0, 0.3);
        }

        .btn:active:not(:disabled) {
            transform: translateY(-2px) scale(1.02);
        }

        .btn-outline {
            background: transparent;
            color: var(--blue-600);
            border: 2px solid var(--blue-600);
            box-shadow: none;
        }

        .btn-outline:hover {
            background: var(--blue-600);
            color: white;
        }

        .feature-card {
            background: var(--feature-bg);
            border-radius: 20px;
            padding: 1.5rem;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            border: 1px solid var(--card-border);
        }

        .feature-card:hover {
            transform: translateY(-8px) scale(1.03);
            border-color: var(--gold);
            box-shadow: 0 20px 30px -10px rgba(212, 175, 55, 0.2);
        }

        /* Screenshot grid - improved responsive */
        .screenshot-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 1rem;
            margin: 2rem 0;
        }

        @media (min-width: 768px) {
            .screenshot-grid {
                grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
                gap: 1.5rem;
            }
        }

        .screenshot-item {
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            border: 1px solid var(--card-border);
            background: var(--card-bg-solid);
            aspect-ratio: 9/16;
        }

        .screenshot-item:hover {
            transform: scale(1.05) translateY(-8px);
            box-shadow: 0 30px 40px -10px rgba(0, 0, 0, 0.3);
            z-index: 10;
        }

        .screenshot-item img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            transition: transform 0.3s ease;
        }

        .screenshot-item:hover img {
            transform: scale(1.1);
        }

        .screenshot-caption {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            background: linear-gradient(to top, rgba(0,0,0,0.8), transparent);
            color: white;
            padding: 1rem 0.5rem 0.5rem;
            font-size: 0.75rem;
            text-align: center;
            opacity: 0;
            transform: translateY(100%);
            transition: all 0.3s ease;
        }

        .screenshot-item:hover .screenshot-caption {
            opacity: 1;
            transform: translateY(0);
        }

        /* Phone Mockup with Real Screenshots */
        .phone-mockup {
            animation: float 6s ease-in-out infinite;
            max-width: 320px;
            margin: 0 auto;
            position: relative;
        }

        @media (min-width: 768px) {
            .phone-mockup {
                max-width: 340px;
            }
        }

        .phone-frame {
            background: linear-gradient(135deg, #1f2937, #111827);
            border: 4px solid #2d3748;
            border-radius: 48px;
            padding: 12px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
        }

        .phone-screen {
            background: #000;
            border-radius: 36px;
            overflow: hidden;
            aspect-ratio: 9/19;
            position: relative;
            box-shadow: inset 0 0 20px rgba(0, 0, 0, 0.3);
        }

        .dynamic-island {
            position: absolute;
            top: 8px;
            left: 50%;
            transform: translateX(-50%);
            width: 96px;
            height: 24px;
            background: black;
            border-radius: 20px;
            z-index: 20;
        }

        .screen-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: top;
            display: block;
        }

        @keyframes float {
            0%, 100% {
                transform: translateY(0);
            }
            50% {
                transform: translateY(-15px);
            }
        }

        .platform-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            border-radius: 30px;
            background: var(--rating-bg);
            border: 1px solid var(--card-border);
            backdrop-filter: blur(5px);
            transition: all 0.3s ease;
            color: var(--text-secondary);
        }

        .platform-badge:hover {
            background: var(--card-bg);
            border-color: var(--gold);
            color: var(--gold);
            transform: translateY(-2px);
        }

        .rating-stars {
            color: var(--gold);
            font-size: 1.2rem;
            letter-spacing: 2px;
        }

        .app-store-description {
            line-height: 1.8;
            font-size: 1.1rem;
            color: var(--text-secondary);
        }

        .whats-new-item {
            border-left: 3px solid var(--gold);
            padding-left: 1.5rem;
            margin-bottom: 1.5rem;
            transition: all 0.3s ease;
        }

        .whats-new-item:hover {
            border-left-width: 5px;
            padding-left: 2rem;
        }

        .whats-new-item p:first-child {
            color: var(--text-primary);
            font-weight: 600;
            margin-bottom: 0.25rem;
        }

        .whats-new-item p:last-child {
            color: var(--text-tertiary);
            font-size: 0.95rem;
        }

        .nav-link {
            color: var(--nav-text);
            transition: all 0.3s ease;
            font-weight: 500;
            position: relative;
        }

        .nav-link::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 50%;
            width: 0;
            height: 2px;
            background: var(--gold);
            transition: all 0.3s ease;
            transform: translateX(-50%);
        }

        .nav-link:hover::after {
            width: 100%;
        }

        .nav-link:hover {
            color: var(--gold);
        }

        input, textarea {
            background: var(--input-bg);
            border: 1px solid var(--input-border);
            color: var(--text-primary);
            border-radius: 12px;
            padding: 0.75rem 1rem;
            transition: all 0.3s ease;
        }

        input:focus, textarea:focus {
            outline: none;
            border-color: var(--gold);
            box-shadow: var(--ring);
            transform: translateY(-2px);
        }

        .feature-list {
            list-style: none;
            padding: 0;
        }

        .feature-list li {
            padding: 0.75rem 0;
            padding-left: 2rem;
            position: relative;
            color: var(--text-secondary);
            transition: all 0.3s ease;
        }

        .feature-list li:hover {
            transform: translateX(10px);
            color: var(--text-primary);
        }

        .feature-list li::before {
            content: "✓";
            color: var(--gold);
            font-weight: bold;
            position: absolute;
            left: 0;
            transition: all 0.3s ease;
        }

        .feature-list li:hover::before {
            transform: scale(1.2);
        }

        .badge {
            background: var(--badge-bg);
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.875rem;
            color: var(--text-secondary);
            border: 1px solid var(--card-border);
            transition: all 0.3s ease;
        }

        .badge:hover {
            background: var(--gold);
            color: var(--text-inverse);
            transform: translateY(-2px);
        }

        .footer-link {
            color: var(--text-tertiary);
            transition: all 0.3s ease;
            text-decoration: none;
            position: relative;
        }

        .footer-link::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 0;
            width: 0;
            height: 1px;
            background: var(--gold);
            transition: width 0.3s ease;
        }

        .footer-link:hover::after {
            width: 100%;
        }

        .footer-link:hover {
            color: var(--gold);
        }

        /* Pulse animation for download buttons */
        .btn-pulse {
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% {
                box-shadow: 0 0 0 0 rgba(212, 175, 55, 0.4);
            }
            70% {
                box-shadow: 0 0 0 15px rgba(212, 175, 55, 0);
            }
            100% {
                box-shadow: 0 0 0 0 rgba(212, 175, 55, 0);
            }
        }

        /* Loading animation */
        .loading-spinner {
            width: 40px;
            height: 40px;
            border: 4px solid var(--card-border);
            border-top-color: var(--gold);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
        }

        /* Progress bar animation */
        .progress-bar {
            height: 4px;
            background: linear-gradient(90deg, var(--gold), var(--gold-light));
            border-radius: 2px;
            animation: progress 2s ease-in-out infinite;
            background-size: 200% 100%;
        }

        @keyframes progress {
            0% {
                background-position: 100% 0;
            }
            100% {
                background-position: -100% 0;
            }
        }

        /* Responsive fixes */
        @media (max-width: 640px) {
            body {
                font-size: 0.95rem;
                padding: 12px !important;
            }
            
            h1 {
                font-size: 2.2rem !important;
            }
            
            .app-store-description {
                font-size: 1rem;
            }
            
            .screenshot-grid {
                grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
                gap: 0.75rem;
            }

            .card {
                padding: 1.5rem !important;
            }

            .btn {
                padding: 0.875rem 1.25rem;
                font-size: 0.95rem;
                width: 100%;
            }

            .btn-pulse {
                min-width: auto !important;
            }

            .phone-mockup {
                max-width: 280px;
            }

            .phone-frame {
                border-radius: 36px;
                padding: 8px;
            }

            .phone-screen {
                border-radius: 28px;
            }
        }

        /* Dark mode specific adjustments */
        html.dark .card {
            background: rgba(17, 24, 39, 0.95);
        }

        html.dark .btn-outline {
            color: var(--gold);
            border-color: var(--gold);
        }

        html.dark .btn-outline:hover {
            background: var(--gold);
            color: var(--text-inverse);
        }

        /* Ensure all text has proper contrast */
        h1, h2, h3, h4, h5, h6 {
            color: var(--text-primary);
        }

        p {
            color: var(--text-secondary);
        }

        .text-muted {
            color: var(--text-tertiary);
        }
    </style>
</head>
<body class="p-4 md:p-6 lg:p-10 page-transition">

    <!-- Decorative background images -->
    <?php 
    $counter = 1;
    foreach ($decorativeImages as $decorativeImg): 
        if (file_exists($_SERVER['DOCUMENT_ROOT'] . $mobileUiPath . $decorativeImg)):
    ?>
    <img src="<?php echo $mobileUiPath . $decorativeImg; ?>" 
         alt="" 
         class="decorative-img decorative-img-<?php echo $counter; ?>"
         onerror="this.style.display='none'">
    <?php 
        $counter++;
        endif;
    endforeach; 
    ?>

    <!-- Watermark -->
    <div class="bg-watermark" aria-hidden="true">
        <img src="<?php echo $basePath; ?>logo.png" alt="ATIERA watermark" id="wm">
    </div>

    <!-- Loading Progress Bar -->
    <div class="fixed top-0 left-0 w-full z-50">
        <div class="progress-bar" style="width: 100%;"></div>
    </div>

    <!-- Navigation Bar -->
    <nav class="flex justify-between items-center mb-6 md:mb-8 max-w-7xl mx-auto relative z-10 reveal reveal-delay-1" style="background: var(--nav-bg); backdrop-filter: blur(12px); border-radius: 1rem; padding: 0.75rem 1rem; border: 1px solid rgba(255,255,255,0.1);">
        <div class="flex items-center gap-2 md:gap-3">
            <img src="<?php echo $basePath; ?>logo.png" alt="ATIERA" class="h-10 md:h-12 w-auto drop-shadow-lg">
            <div>
                <div class="text-base md:text-xl font-bold" style="color: var(--nav-text);">ATIERA HR3</div>
                <div class="text-xs" style="color: rgba(255,255,255,0.7);">Enterprise Mobile App</div>
            </div>
        </div>
        <div class="flex items-center gap-2 md:gap-4">
            <a href="/public_html/index.php" class="nav-link px-3 md:px-4 py-2 rounded-lg hover:bg-white/10 transition-all flex items-center gap-1 md:gap-2 text-sm md:text-base">
                <span>←</span> <span class="hidden sm:inline">Back to Login</span>
            </a>
            <button id="modeBtn" class="w-10 h-10 rounded-lg border hover:bg-white/10 transition-all duration-300" style="border-color: rgba(255,255,255,0.2); color: var(--nav-text); display: flex; align-items: center; justify-content: center; font-size: 1.25rem;" title="Toggle dark mode" aria-label="Toggle dark mode">
                🌓
            </button>
        </div>
    </nav>

    <!-- Main Content -->
    <main class="max-w-7xl mx-auto relative z-10">
        <!-- Hero Section -->
        <div class="grid md:grid-cols-2 gap-8 md:gap-12 items-center mb-12 md:mb-16">
            <div class="space-y-4 md:space-y-6">
                <!-- App Store Rating Badge -->
                <div class="flex items-center gap-2 md:gap-3 flex-wrap reveal reveal-delay-2">
                    <div class="flex items-center px-3 md:px-4 py-2 rounded-full border" style="background: var(--rating-bg); border-color: var(--card-border);">
                        <span class="rating-stars text-lg md:text-xl">★★★★★</span>
                        <span class="ml-2 font-semibold" style="color: var(--text-primary);">4.8</span>
                    </div>
                    <span style="color: var(--text-tertiary);">•</span>
                    <span class="badge">Business</span>
                    <span class="badge">HR Management</span>
                </div>

                <h1 class="text-4xl md:text-5xl lg:text-6xl font-extrabold mb-2 md:mb-4 leading-tight reveal reveal-delay-2" style="color: var(--text-primary);">
                    Atiera HR3
                </h1>
                
                <p class="text-xl md:text-2xl font-medium mb-3 md:mb-4 reveal reveal-delay-3" style="color: var(--text-gold);">
                    Smart Face Recognition Attendance
                </p>
                
                <div class="flex items-center gap-3 md:gap-4 mb-4 md:mb-6 flex-wrap reveal reveal-delay-3">
                    <span class="badge">Version 1.0.0</span>
                    <span style="color: var(--text-tertiary);">•</span>
                    <span class="badge">Updated Feb 18, 2026</span>
                </div>

                <p class="text-base md:text-lg mb-6 md:mb-8 app-store-description reveal reveal-delay-4" style="color: var(--text-secondary);">
                    The official <span style="color: var(--text-gold); font-weight: 600;">ATIERA HR3 mobile app</span> brings secure attendance tracking, 
                    leave management, and shift scheduling right to your pocket. 
                    Experience enterprise-grade HR management with the convenience of 
                    facial recognition technology.
                </p>

                <div class="flex flex-col sm:flex-row gap-3 md:gap-4 mb-6 md:mb-8 reveal reveal-delay-5">
                    <a href="#" class="btn !w-auto px-6 md:px-8 py-3 md:py-4 text-base md:text-lg group btn-pulse">
                        <svg class="w-5 h-5 md:w-6 md:h-6 group-hover:scale-110 transition" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M3,20.5V3.5C3,2.91 3.34,2.39 3.84,2.15L13.69,12L3.84,21.85C3.34,21.6 3,21.09 3,20.5M16.81,15.12L6.05,21.34L14.54,12.85L16.81,15.12M20.16,10.81C20.5,11.08 20.75,11.5 20.75,12C20.75,12.5 20.53,12.9 20.18,13.18L17.89,14.5L15.39,12L17.89,9.5L20.16,10.81M6.05,2.66L16.81,8.88L14.54,11.15L6.05,2.66Z"/>
                        </svg>
                        <div class="text-left">
                            <div class="text-xs opacity-90 tracking-wider">GET IT ON</div>
                            <div class="text-base md:text-lg font-bold tracking-tight">Google Play</div>
                        </div>
                    </a>
                    <a href="#" class="btn !w-auto px-6 md:px-8 py-3 md:py-4 text-base md:text-lg group btn-pulse">
                        <svg class="w-5 h-5 md:w-6 md:h-6 group-hover:scale-110 transition" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M18.7,12.5C18.7,10.3 20.2,8.4 22,7.5C21.1,5.5 19,4 16.5,4C14.1,4 12,5.5 11.2,7.5C10.4,5.5 8.3,4 5.9,4C3.4,4 1.3,5.5 0.4,7.5C2.2,8.4 3.7,10.3 3.7,12.5C3.7,14.7 2.2,16.6 0.4,17.5C1.3,19.5 3.4,21 5.9,21C8.3,21 10.4,19.5 11.2,17.5C12,19.5 14.1,21 16.5,21C19,21 21.1,19.5 22,17.5C20.2,16.6 18.7,14.7 18.7,12.5Z"/>
                        </svg>
                        <div class="text-left">
                            <div class="text-xs opacity-90 tracking-wider">Download on the</div>
                            <div class="text-base md:text-lg font-bold tracking-tight">App Store</div>
                        </div>
                    </a>
                </div>
                
                <p class="text-xs md:text-sm flex items-center gap-2 reveal reveal-delay-5" style="color: var(--text-tertiary);">
                    <span class="w-1.5 h-1.5 rounded-full" style="background-color: var(--gold);"></span>
                    Free • No credit card required
                </p>
            </div>

            <!-- Enhanced Phone Mockup with Dashboard Home Image -->
            <div class="relative reveal reveal-delay-4 flex justify-center">
                <div class="phone-mockup">
                    <div class="phone-frame">
                        <div class="phone-screen">
                            <!-- Dynamic Island -->
                            <div class="dynamic-island"></div>
                            
                            <!-- Background Image - Dashboard Home -->
                            <img src="<?php echo $mobileUiPath; ?>dashboardhome.jpg" 
                                 alt="Dashboard Home" 
                                 class="screen-image"
                                 onerror="this.style.display='none'; this.nextElementSibling.style.background='linear-gradient(180deg, #1b2f73, #0f1c49)';">
                        </div>
                    </div>
                    
                    <!-- Decorative elements -->
                    <div class="absolute -top-6 -right-6 w-32 h-32 rounded-full blur-3xl -z-10" style="background: rgba(212,175,55,0.2);"></div>
                    <div class="absolute -bottom-6 -left-6 w-40 h-40 rounded-full blur-3xl -z-10" style="background: rgba(27,47,115,0.2);"></div>
                </div>
            </div>
        </div>

        <!-- App Screenshots Section -->
        <div class="card p-4 md:p-8 mb-12 md:mb-16 reveal reveal-delay-2">
            <div class="flex items-center justify-between mb-4 md:mb-8">
                <div>
                    <h2 class="text-2xl md:text-3xl font-bold flex items-center gap-2 md:gap-3" style="color: var(--text-primary);">
                        <span style="color: var(--gold);">📱</span> 
                        App Screenshots
                    </h2>
                    <p class="text-base md:text-lg mt-1 md:mt-2" style="color: var(--text-secondary);">Explore the Atiera HR3 mobile app interface</p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="badge"><?php echo count($screenshots); ?> Screenshots</span>
                </div>
            </div>
            
            <div class="screenshot-grid">
                <?php 
                $index = 0;
                foreach ($screenshots as $filename => $altText): 
                ?>
                <div class="screenshot-item">
                    <img src="<?php echo $mobileUiPath . rawurlencode($filename); ?>" 
                         alt="<?php echo htmlspecialchars($altText); ?>"
                         loading="lazy"
                         onerror="this.src='<?php echo $basePath; ?>placeholder.jpg'; this.onerror=null; this.parentElement.classList.add('opacity-50');">
                    <div class="screenshot-caption">
                        <?php echo htmlspecialchars($altText); ?>
                    </div>
                </div>
                <?php 
                $index++;
                endforeach; 
                ?>
            </div>
            
            <!-- Screenshot categories -->
            <div class="flex flex-wrap gap-2 md:gap-3 mt-4 md:mt-8 justify-center">
                <span class="badge">Dashboard</span>
                <span class="badge">Face Recognition</span>
                <span class="badge">Claims</span>
                <span class="badge">Schedule</span>
                <span class="badge">Profile</span>
                <span class="badge">Timesheet</span>
                <span class="badge">Notifications</span>
                <span class="badge">Login</span>
            </div>
        </div>

        <!-- Feature Cards -->
        <div class="grid md:grid-cols-3 gap-4 md:gap-6 mb-12 md:mb-16">
            <div class="card p-4 md:p-6 transition-all reveal reveal-delay-2" style="border-color: var(--card-border);" onmouseover="this.style.borderColor='var(--gold)'" onmouseout="this.style.borderColor='var(--card-border)'">
                <div style="color: var(--gold);" class="text-3xl md:text-4xl mb-3 md:mb-4">📸</div>
                <h3 class="text-lg md:text-xl font-bold mb-2" style="color: var(--text-primary);">Face Recognition</h3>
                <p class="text-sm leading-relaxed" style="color: var(--text-secondary);">Secure and contactless attendance using advanced facial recognition technology. Say goodbye to biometric fingerprints.</p>
                <div class="mt-3 md:mt-4 flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full" style="background-color: var(--gold);"></span>
                    <span class="text-xs" style="color: var(--text-tertiary);">Supports low-light conditions</span>
                </div>
            </div>
            <div class="card p-4 md:p-6 transition-all reveal reveal-delay-3" style="border-color: var(--card-border);" onmouseover="this.style.borderColor='var(--gold)'" onmouseout="this.style.borderColor='var(--card-border)'">
                <div style="color: var(--gold);" class="text-3xl md:text-4xl mb-3 md:mb-4">🕒</div>
                <h3 class="text-lg md:text-xl font-bold mb-2" style="color: var(--text-primary);">Real-time Tracking</h3>
                <p class="text-sm leading-relaxed" style="color: var(--text-secondary);">Monitor work hours, overtime, and breaks in real-time. Get instant notifications for clock-in/out reminders.</p>
                <div class="mt-3 md:mt-4 flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full" style="background-color: var(--gold);"></span>
                    <span class="text-xs" style="color: var(--text-tertiary);">GPS location verification</span>
                </div>
            </div>
            <div class="card p-4 md:p-6 transition-all reveal reveal-delay-4" style="border-color: var(--card-border);" onmouseover="this.style.borderColor='var(--gold)'" onmouseout="this.style.borderColor='var(--card-border)'">
                <div style="color: var(--gold);" class="text-3xl md:text-4xl mb-3 md:mb-4">🔐</div>
                <h3 class="text-lg md:text-xl font-bold mb-2" style="color: var(--text-primary);">Enterprise Security</h3>
                <p class="text-sm leading-relaxed" style="color: var(--text-secondary);">Two-factor authentication, device verification, and encrypted data transmission. Your data is always protected.</p>
                <div class="mt-3 md:mt-4 flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full" style="background-color: var(--gold);"></span>
                    <span class="text-xs" style="color: var(--text-tertiary);">GDPR compliant</span>
                </div>
            </div>
        </div>

        <!-- What's New Section -->
        <div class="card p-4 md:p-8 mb-12 md:mb-16 reveal reveal-delay-2">
            <h2 class="text-xl md:text-2xl font-bold mb-4 md:mb-6 flex items-center gap-2" style="color: var(--text-primary);">
                <span style="color: var(--gold);" class="text-2xl md:text-3xl">✨</span> 
                <span>What's New in Version 1.0.0</span>
            </h2>
            
            <div class="grid md:grid-cols-2 gap-3 md:gap-4">
                <div class="whats-new-item">
                    <p class="font-semibold" style="color: var(--text-primary);">Face Recognition Attendance</p>
                    <p style="color: var(--text-tertiary);" class="text-sm">Initial release with advanced facial recognition for secure attendance tracking. Supports multiple face angles and low-light conditions.</p>
                </div>
                <div class="whats-new-item">
                    <p class="font-semibold" style="color: var(--text-primary);">Leave Management System</p>
                    <p style="color: var(--text-tertiary);" class="text-sm">Request and track vacation leaves, sick leaves, and other time-off requests. Real-time approval workflow.</p>
                </div>
                <div class="whats-new-item">
                    <p class="font-semibold" style="color: var(--text-primary);">Expense Claims</p>
                    <p style="color: var(--text-tertiary);" class="text-sm">Submit expense claims with receipt attachments. Track reimbursement status with push notifications.</p>
                </div>
                <div class="whats-new-item">
                    <p class="font-semibold" style="color: var(--text-primary);">Shift Scheduling</p>
                    <p style="color: var(--text-tertiary);" class="text-sm">View your schedule, request shift changes, and swap shifts with colleagues. Calendar integration included.</p>
                </div>
            </div>
        </div>

        <!-- App Information -->
        <div class="grid md:grid-cols-2 gap-6 md:gap-8 mb-12 md:mb-16">
            <div class="card p-4 md:p-8 reveal reveal-delay-2">
                <h3 class="text-lg md:text-xl font-bold mb-4 md:mb-6" style="color: var(--text-primary);">Information</h3>
                <div class="space-y-3 md:space-y-4">
                    <div class="flex justify-between py-2 text-sm md:text-base" style="border-bottom: 1px solid var(--border-color);">
                        <span style="color: var(--text-tertiary);">Seller</span>
                        <span class="font-semibold" style="color: var(--text-primary);">ATIERA BSIT 4101 CLUSTER 1</span>
                    </div>
                    <div class="flex justify-between py-2 text-sm md:text-base" style="border-bottom: 1px solid var(--border-color);">
                        <span style="color: var(--text-tertiary);">Size</span>
                        <span class="font-semibold" style="color: var(--text-primary);">45.2 MB</span>
                    </div>
                    <div class="flex justify-between py-2 text-sm md:text-base" style="border-bottom: 1px solid var(--border-color);">
                        <span style="color: var(--text-tertiary);">Category</span>
                        <span class="font-semibold" style="color: var(--text-primary);">Business</span>
                    </div>
                    <div class="flex justify-between py-2 text-sm md:text-base" style="border-bottom: 1px solid var(--border-color);">
                        <span style="color: var(--text-tertiary);">Compatibility</span>
                        <span class="font-semibold" style="color: var(--text-primary);">Android 5.0+ / iOS 12.0+</span>
                    </div>
                    <div class="flex justify-between py-2 text-sm md:text-base">
                        <span style="color: var(--text-tertiary);">Languages</span>
                        <span class="font-semibold" style="color: var(--text-primary);">English</span>
                    </div>
                </div>
            </div>

            <div class="card p-4 md:p-8 reveal reveal-delay-3">
                <h3 class="text-lg md:text-xl font-bold mb-4 md:mb-6" style="color: var(--text-primary);">Ratings & Reviews</h3>
                <div class="flex items-center gap-4 md:gap-6 mb-4 md:mb-6">
                    <div class="text-4xl md:text-5xl font-bold" style="color: var(--text-primary);">4.8</div>
                    <div>
                        <div class="rating-stars text-xl md:text-2xl">★★★★★</div>
                        <div class="text-xs md:text-sm mt-1" style="color: var(--text-tertiary);">Based on 128 ratings</div>
                    </div>
                </div>
                <div class="space-y-2 md:space-y-3">
                    <?php
                    $ratings = [5 => 85, 4 => 10, 3 => 3, 2 => 1, 1 => 1];
                    foreach ($ratings as $stars => $percentage) {
                        echo '<div class="flex items-center gap-2 md:gap-3 text-sm">';
                        echo '<span class="text-xs md:text-sm w-6 md:w-8 font-medium" style="color: var(--text-primary);">' . $stars . ' ★</span>';
                        echo '<div class="flex-1 h-2 rounded-full overflow-hidden" style="background: var(--border-color);">';
                        echo '<div class="h-full" style="width: ' . $percentage . '%; background: linear-gradient(90deg, var(--gold), var(--gold-light));"></div>';
                        echo '</div>';
                        echo '<span class="text-xs md:text-sm w-10 md:w-12" style="color: var(--text-tertiary);">' . $percentage . '%</span>';
                        echo '</div>';
                    }
                    ?>
                </div>
            </div>
        </div>

        <!-- Description Section -->
        <div class="card p-4 md:p-8 mb-12 md:mb-16 reveal reveal-delay-2">
            <h2 class="text-xl md:text-2xl font-bold mb-4 md:mb-6" style="color: var(--text-primary);">Description</h2>
            <div class="space-y-4 md:space-y-6 app-store-description">
                <p style="color: var(--text-secondary);" class="leading-relaxed text-sm md:text-base">
                    <span style="color: var(--gold); font-weight: bold; font-size: 1.1rem;">Atiera HR3</span> is the ultimate workforce management solution 
                    designed for modern businesses. With cutting-edge face recognition technology, 
                    employees can clock in and out securely without the need for physical contact or 
                    traditional biometric scanners.
                </p>
                
                <p class="font-semibold text-base md:text-lg mt-6 md:mt-8 mb-3 md:mb-4" style="color: var(--text-primary);">🌟 Key Features:</p>
                
                <ul class="feature-list space-y-2 md:space-y-3">
                    <li class="text-sm md:text-base"><span class="font-semibold" style="color: var(--text-primary);">Smart Attendance:</span> <span style="color: var(--text-secondary);">Facial recognition ensures accurate and tamper-proof time tracking. The system works even in low-light conditions and recognizes faces from multiple angles.</span></li>
                    <li class="text-sm md:text-base"><span class="font-semibold" style="color: var(--text-primary);">Leave Management:</span> <span style="color: var(--text-secondary);">Request time off, view your leave balance, and track approval status in real-time. Managers can approve or reject requests with a single tap.</span></li>
                    <li class="text-sm md:text-base"><span class="font-semibold" style="color: var(--text-primary);">Expense Claims:</span> <span style="color: var(--text-secondary);">Submit business expenses with photo receipts. Track the status of your claims from submission to reimbursement.</span></li>
                    <li class="text-sm md:text-base"><span class="font-semibold" style="color: var(--text-primary);">Shift Scheduling:</span> <span style="color: var(--text-secondary);">View your weekly schedule, request shift changes, and swap shifts with colleagues. Never miss a shift with push notifications.</span></li>
                    <li class="text-sm md:text-base"><span class="font-semibold" style="color: var(--text-primary);">Real-time Notifications:</span> <span style="color: var(--text-secondary);">Get instant alerts for shift reminders, leave approvals, claim updates, and important announcements.</span></li>
                    <li class="text-sm md:text-base"><span class="font-semibold" style="color: var(--text-primary);">Timesheet Reports:</span> <span style="color: var(--text-secondary);">Generate detailed timesheet reports for payroll processing. Export data in multiple formats.</span></li>
                    <li class="text-sm md:text-base"><span class="font-semibold" style="color: var(--text-primary);">Secure Authentication:</span> <span style="color: var(--text-secondary);">Two-factor authentication and device verification ensure only authorized users can access the system.</span></li>
                </ul>

                <div class="mt-6 md:mt-8 p-4 md:p-6 rounded-xl border" style="background: linear-gradient(135deg, rgba(27,47,115,0.05), rgba(100,116,139,0.05)); border-color: var(--border-color);">
                    <p class="italic leading-relaxed text-sm md:text-base" style="color: var(--text-secondary);">
                        Whether you're an employee tracking your work hours or a manager approving time-off requests, 
                        Atiera HR3 streamlines your HR processes with an intuitive interface and powerful features. 
                        Download now and transform the way you manage attendance!
                    </p>
                </div>
            </div>
        </div>

        <!-- Download Section -->
        <div class="card p-6 md:p-8 text-center mb-10 md:mb-12 reveal reveal-delay-3" style="background: linear-gradient(135deg, rgba(27,47,115,0.05), rgba(139,92,246,0.05));">
            <h2 class="text-2xl md:text-3xl font-bold mb-2 md:mb-3" style="color: var(--text-primary);">Download Atiera HR3 Today</h2>
            <p class="text-base md:text-lg mb-6 md:mb-8 max-w-2xl mx-auto" style="color: var(--text-secondary);">Join thousands of businesses using Atiera for workforce management</p>
            
            <div class="flex flex-col sm:flex-row justify-center gap-3 md:gap-4 mb-4 md:mb-6">
                <a href="#" class="btn !w-auto px-6 md:px-8 py-3 md:py-4 text-base md:text-lg group btn-pulse">
                    <svg class="w-5 h-5 md:w-6 md:h-6 group-hover:scale-110 transition" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M3,20.5V3.5C3,2.91 3.34,2.39 3.84,2.15L13.69,12L3.84,21.85C3.34,21.6 3,21.09 3,20.5M16.81,15.12L6.05,21.34L14.54,12.85L16.81,15.12M20.16,10.81C20.5,11.08 20.75,11.5 20.75,12C20.75,12.5 20.53,12.9 20.18,13.18L17.89,14.5L15.39,12L17.89,9.5L20.16,10.81M6.05,2.66L16.81,8.88L14.54,11.15L6.05,2.66Z"/>
                    </svg>
                    <div class="text-left">
                        <div class="text-xs opacity-90">GET IT ON</div>
                        <div class="text-base md:text-lg font-bold">Google Play</div>
                    </div>
                </a>
                <a href="#" class="btn !w-auto px-6 md:px-8 py-3 md:py-4 text-base md:text-lg group btn-pulse">
                    <svg class="w-5 h-5 md:w-6 md:h-6 group-hover:scale-110 transition" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M18.7,12.5C18.7,10.3 20.2,8.4 22,7.5C21.1,5.5 19,4 16.5,4C14.1,4 12,5.5 11.2,7.5C10.4,5.5 8.3,4 5.9,4C3.4,4 1.3,5.5 0.4,7.5C2.2,8.4 3.7,10.3 3.7,12.5C3.7,14.7 2.2,16.6 0.4,17.5C1.3,19.5 3.4,21 5.9,21C8.3,21 10.4,19.5 11.2,17.5C12,19.5 14.1,21 16.5,21C19,21 21.1,19.5 22,17.5C20.2,16.6 18.7,14.7 18.7,12.5Z"/>
                    </svg>
                    <div class="text-left">
                        <div class="text-xs opacity-90">Download on the</div>
                        <div class="text-base md:text-lg font-bold">App Store</div>
                    </div>
                </a>
            </div>
            
            <div class="flex flex-wrap items-center justify-center gap-3 md:gap-4 text-xs md:text-sm" style="color: var(--text-tertiary);">
                <span>✓ Free download</span>
                <span class="w-1 h-1 rounded-full" style="background-color: var(--text-tertiary);"></span>
                <span>✓ No credit card</span>
                <span class="w-1 h-1 rounded-full" style="background-color: var(--text-tertiary);"></span>
                <span>✓ Instant access</span>
            </div>
        </div>

        <!-- Footer -->
        <footer class="text-center text-xs md:text-sm py-6 md:py-8 reveal reveal-delay-4" style="border-top: 1px solid var(--footer-border);">
            <p class="font-medium" style="color: var(--text-tertiary);">© 2025 ATIERA BSIT 4101 CLUSTER 1. All rights reserved.</p>
            <p class="mt-2 flex items-center justify-center gap-2" style="color: var(--text-tertiary);">
                <span>Made with</span>
                <span class="text-red-500 text-lg">❤️</span>
                <span>in the Philippines</span>
            </p>
            <div class="flex flex-wrap justify-center gap-4 md:gap-6 mt-4 md:mt-6">
                <a href="#" class="footer-link">Privacy Policy</a>
                <a href="#" class="footer-link">Terms of Use</a>
                <a href="#" class="footer-link">Support</a>
                <a href="#" class="footer-link">Contact</a>
            </div>
        </footer>
    </main>

    <!-- Loading Spinner (hidden by default) -->
    <div id="loadingSpinner" class="hidden fixed inset-0 bg-black/50 z-[9999] flex items-center justify-center">
        <div class="loading-spinner"></div>
    </div>

    <!-- JavaScript for Theme -->
    <script>
        // Theme management with smooth transitions
        (function() {
            const savedTheme = localStorage.getItem('theme');
            if (savedTheme === 'dark') {
                document.documentElement.classList.add('dark');
            } else if (!savedTheme && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                document.documentElement.classList.add('dark');
                localStorage.setItem('theme', 'dark');
            }
            
            // Check cookie
            const cookieTheme = document.cookie.replace(/(?:(?:^|.*;\s*)theme\s*\=\s*([^;]*).*$)|^.*$/, "$1");
            if (cookieTheme === 'dark' && !document.documentElement.classList.contains('dark')) {
                document.documentElement.classList.add('dark');
                localStorage.setItem('theme', 'dark');
            }
        })();

        // Dark mode toggle
        const modeBtn = document.getElementById('modeBtn');
        if (modeBtn) {
            modeBtn.addEventListener('click', () => {
                const isDark = document.documentElement.classList.contains('dark');
                if (isDark) {
                    document.documentElement.classList.remove('dark');
                    localStorage.setItem('theme', 'light');
                    document.cookie = 'theme=light; path=/; max-age=31536000';
                } else {
                    document.documentElement.classList.add('dark');
                    localStorage.setItem('theme', 'dark');
                    document.cookie = 'theme=dark; path=/; max-age=31536000';
                }
            });
        }

        // Remove progress bar after load
        window.addEventListener('load', () => {
            const progressBar = document.querySelector('.progress-bar');
            if (progressBar) {
                setTimeout(() => {
                    progressBar.style.opacity = '0';
                    setTimeout(() => {
                        progressBar.remove();
                    }, 500);
                }, 500);
            }
        });
    </script>
</body>
</html>