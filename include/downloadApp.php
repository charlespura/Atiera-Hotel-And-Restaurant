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
        <!-- Add this after your existing meta tags in downloadApp.php -->
<script>
// Theme synchronization - MUST run before page render to prevent flash
(function() {
    // Check for saved theme in localStorage
    const savedTheme = localStorage.getItem('theme');
    
    // Check for system preference if no saved theme
    if (!savedTheme) {
        const systemPrefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
        if (systemPrefersDark) {
            document.documentElement.classList.add('dark');
            localStorage.setItem('theme', 'dark');
        }
    } else if (savedTheme === 'dark') {
        document.documentElement.classList.add('dark');
    }
    
    // Also check cookie as backup
    const cookieTheme = document.cookie.replace(/(?:(?:^|.*;\s*)theme\s*\=\s*([^;]*).*$)|^.*$/, "$1");
    if (cookieTheme === 'dark' && savedTheme !== 'dark') {
        document.documentElement.classList.add('dark');
        localStorage.setItem('theme', 'dark');
    }
})();
</script>
<head>
    <meta charset="UTF-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1"/>
    <title>ATIERA — Download Mobile App</title>
    <link rel="icon" href="/public_html/picture/logo2.png">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/public_html/src/output.css">
    <style>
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

        body {
            min-height: 100svh;
            margin: 0;
            color: var(--text-primary);
            background: linear-gradient(135deg, var(--bg-gradient-start) 0%, var(--bg-gradient-end) 100%);
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            line-height: 1.6;
            transition: background-color 0.3s ease, color 0.2s ease;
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
            transition: opacity 0.25s ease, filter 0.25s ease, transform 0.6s ease;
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

        .screenshot-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin: 2rem 0;
        }

        .screenshot-item {
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            border: 1px solid var(--card-border);
        }

        .screenshot-item:hover {
            transform: scale(1.05) translateY(-8px);
            box-shadow: 0 30px 40px -10px rgba(0, 0, 0, 0.3);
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

        /* Phone mockup animation */
        .phone-mockup {
            animation: float 6s ease-in-out infinite;
        }

        @keyframes float {
            0%, 100% {
                transform: translateY(0);
            }
            50% {
                transform: translateY(-20px);
            }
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

        @media (max-width: 640px) {
            body {
                font-size: 0.95rem;
            }
            
            h1 {
                font-size: 2.5rem !important;
            }
            
            .app-store-description {
                font-size: 1rem;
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

        /* Smooth theme transition */
        * {
            transition: background-color 0.3s ease, border-color 0.3s ease, color 0.2s ease, box-shadow 0.3s ease;
        }
    </style>
</head>
<body class="p-6 md:p-10 page-transition">
    <?php include_once __DIR__ . '/../include/cookiesNotice.php'; ?>

    <!-- Watermark -->
    <div class="bg-watermark" aria-hidden="true">
        <img src="/public_html/picture/logo.png" alt="ATIERA watermark" id="wm">
    </div>

    <!-- Loading Progress Bar -->
    <div class="fixed top-0 left-0 w-full z-50">
        <div class="progress-bar" style="width: 100%;"></div>
    </div>

    <!-- Navigation Bar -->
    <nav class="flex justify-between items-center mb-8 max-w-7xl mx-auto relative z-10 reveal reveal-delay-1" style="background: var(--nav-bg); backdrop-filter: blur(12px); border-radius: 1rem; padding: 0.75rem 1.5rem; border: 1px solid rgba(255,255,255,0.1);">
        <div class="flex items-center gap-3">
            <img src="/public_html/picture/logo.png" alt="ATIERA" class="h-12 w-auto drop-shadow-lg">
            <div>
                <div class="text-xl font-bold" style="color: var(--nav-text);">ATIERA HR3</div>
                <div class="text-xs" style="color: rgba(255,255,255,0.7);">Enterprise Mobile App</div>
            </div>
        </div>
        <div class="flex items-center gap-4">
            <a href="/public_html/index.php" class="nav-link px-4 py-2 rounded-lg hover:bg-white/10 transition-all flex items-center gap-2">
                <span>←</span> <span class="hidden sm:inline">Back to Login</span>
            </a>
            <button id="modeBtn" class="w-10 h-10 rounded-lg border" style="border-color: rgba(255,255,255,0.2); color: var(--nav-text); hover:background: rgba(255,255,255,0.1); transition: all 0.2s; display: flex; align-items: center; justify-content: center; font-size: 1.25rem;" title="Toggle dark mode" aria-label="Toggle dark mode">
                🌓
            </button>
        </div>
    </nav>

    <!-- Main Content -->
    <main class="max-w-7xl mx-auto relative z-10">
        <!-- Hero Section -->
        <div class="grid md:grid-cols-2 gap-12 items-center mb-16">
            <div class="space-y-6">
                <!-- App Store Rating Badge -->
                <div class="flex items-center gap-3 flex-wrap reveal reveal-delay-2">
                    <div class="flex items-center px-4 py-2 rounded-full border" style="background: var(--rating-bg); border-color: var(--card-border);">
                        <span class="rating-stars text-xl">★★★★★</span>
                        <span class="ml-2 font-semibold" style="color: var(--text-primary);">4.8</span>
                    </div>
                    <span style="color: var(--text-tertiary);">•</span>
                    <span class="badge">Business</span>
                    <span class="badge">HR Management</span>
                </div>

                <h1 class="text-5xl md:text-6xl font-extrabold mb-4 leading-tight reveal reveal-delay-2" style="color: var(--text-primary);">
                    Atiera HR3
                </h1>
                
                <p class="text-2xl font-medium mb-4 reveal reveal-delay-3" style="color: var(--text-gold);">
                    Smart Face Recognition Attendance
                </p>
                
                <div class="flex items-center gap-4 mb-6 flex-wrap reveal reveal-delay-3">
                    <span class="badge">Version 1.0.0</span>
                    <span style="color: var(--text-tertiary);">•</span>
                    <span class="badge">Updated Feb 18, 2026</span>
                </div>

                <p class="text-lg mb-8 app-store-description reveal reveal-delay-4" style="color: var(--text-secondary);">
                    The official <span style="color: var(--text-gold); font-weight: 600;">ATIERA HR3 mobile app</span> brings secure attendance tracking, 
                    leave management, and shift scheduling right to your pocket. 
                    Experience enterprise-grade HR management with the convenience of 
                    facial recognition technology.
                </p>

                <div class="flex flex-wrap gap-4 mb-8 reveal reveal-delay-5">
                    <a href="#" class="btn !w-auto px-8 py-4 text-lg group min-w-[200px] btn-pulse">
                        <svg class="w-6 h-6 group-hover:scale-110 transition" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M3,20.5V3.5C3,2.91 3.34,2.39 3.84,2.15L13.69,12L3.84,21.85C3.34,21.6 3,21.09 3,20.5M16.81,15.12L6.05,21.34L14.54,12.85L16.81,15.12M20.16,10.81C20.5,11.08 20.75,11.5 20.75,12C20.75,12.5 20.53,12.9 20.18,13.18L17.89,14.5L15.39,12L17.89,9.5L20.16,10.81M6.05,2.66L16.81,8.88L14.54,11.15L6.05,2.66Z"/>
                        </svg>
                        <div class="text-left">
                            <div class="text-xs opacity-90 tracking-wider">GET IT ON</div>
                            <div class="text-lg font-bold tracking-tight">Google Play</div>
                        </div>
                    </a>
                    <a href="#" class="btn !w-auto px-8 py-4 text-lg group min-w-[200px] btn-pulse">
                        <svg class="w-6 h-6 group-hover:scale-110 transition" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M18.7,12.5C18.7,10.3 20.2,8.4 22,7.5C21.1,5.5 19,4 16.5,4C14.1,4 12,5.5 11.2,7.5C10.4,5.5 8.3,4 5.9,4C3.4,4 1.3,5.5 0.4,7.5C2.2,8.4 3.7,10.3 3.7,12.5C3.7,14.7 2.2,16.6 0.4,17.5C1.3,19.5 3.4,21 5.9,21C8.3,21 10.4,19.5 11.2,17.5C12,19.5 14.1,21 16.5,21C19,21 21.1,19.5 22,17.5C20.2,16.6 18.7,14.7 18.7,12.5Z"/>
                        </svg>
                        <div class="text-left">
                            <div class="text-xs opacity-90 tracking-wider">Download on the</div>
                            <div class="text-lg font-bold tracking-tight">App Store</div>
                        </div>
                    </a>
                </div>
                
                <p class="text-sm flex items-center gap-2 reveal reveal-delay-5" style="color: var(--text-tertiary);">
                    <span class="w-1.5 h-1.5 rounded-full" style="background-color: var(--gold);"></span>
                    Free • No credit card required
                </p>
            </div>

            <!-- App Preview with Phone Mockup -->
            <div class="relative reveal reveal-delay-4 flex justify-center">
                <div class="relative max-w-[300px] phone-mockup">
                    <!-- Phone mockup with app preview -->
                    <div class="rounded-[48px] p-3 shadow-2xl border-4" style="background: linear-gradient(135deg, #1f2937, #111827); border-color: #2d3748;">
                        <div class="rounded-[36px] overflow-hidden aspect-[9/19] relative shadow-inner" style="background: linear-gradient(180deg, var(--blue-900), var(--blue-700));">
                            <!-- Dynamic Island -->
                            <div class="absolute top-2 left-1/2 transform -translate-x-1/2 w-24 h-6 bg-black rounded-full z-10"></div>
                            
                            <!-- App UI Preview -->
                            <div class="absolute inset-0" style="background: linear-gradient(180deg, var(--blue-900), var(--blue-700));">
                                <!-- Status Bar -->
                                <div class="pt-8 px-5 flex justify-between text-white text-xs">
                                    <span class="font-semibold">9:41</span>
                                    <div class="flex gap-1">
                                        <span>📶</span>
                                        <span>📶</span>
                                        <span>🔋</span>
                                    </div>
                                </div>
                                
                                <!-- App Content Preview -->
                                <div class="mt-6 px-4">
                                    <div class="text-white/80 text-xs">Welcome back,</div>
                                    <div class="text-white text-2xl font-bold tracking-tight">John Doe</div>
                                    <div style="color: var(--gold-light);" class="text-sm font-medium">HR Manager</div>
                                    
                                    <!-- Time Card -->
                                    <div class="mt-6 rounded-2xl p-4 backdrop-blur-sm border" style="background: rgba(255,255,255,0.1); border-color: rgba(255,255,255,0.2);">
                                        <div class="text-white/60 text-xs uppercase tracking-wider">Current Time</div>
                                        <div class="text-white text-3xl font-bold mt-1">08:45 AM</div>
                                        <div class="text-white/60 text-xs mt-1">Monday, February 18</div>
                                        <div class="mt-3 flex gap-2">
                                            <div class="rounded-full px-3 py-1.5 text-xs font-medium flex items-center gap-1" style="background: rgba(212,175,55,0.2); color: var(--gold-light);">
                                                <span>⏰</span> Clock In
                                            </div>
                                            <div class="rounded-full px-3 py-1.5 text-xs text-white/90 flex items-center gap-1" style="background: rgba(255,255,255,0.1);">
                                                <span>📍</span> On Site
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Quick Actions -->
                                    <div class="mt-4 grid grid-cols-3 gap-2">
                                        <div class="rounded-xl p-3 text-center transition cursor-pointer" style="background: rgba(255,255,255,0.05);" onmouseover="this.style.background='rgba(255,255,255,0.1)'" onmouseout="this.style.background='rgba(255,255,255,0.05)'">
                                            <div style="color: var(--gold);" class="text-xl mb-1">📅</div>
                                            <div class="text-white text-xs font-medium">Schedule</div>
                                        </div>
                                        <div class="rounded-xl p-3 text-center transition cursor-pointer" style="background: rgba(255,255,255,0.05);" onmouseover="this.style.background='rgba(255,255,255,0.1)'" onmouseout="this.style.background='rgba(255,255,255,0.05)'">
                                            <div style="color: var(--gold);" class="text-xl mb-1">📋</div>
                                            <div class="text-white text-xs font-medium">Leave</div>
                                        </div>
                                        <div class="rounded-xl p-3 text-center transition cursor-pointer" style="background: rgba(255,255,255,0.05);" onmouseover="this.style.background='rgba(255,255,255,0.1)'" onmouseout="this.style.background='rgba(255,255,255,0.05)'">
                                            <div style="color: var(--gold);" class="text-xl mb-1">💰</div>
                                            <div class="text-white text-xs font-medium">Claims</div>
                                        </div>
                                    </div>
                                    
                                    <!-- Bottom Navigation Preview -->
                                    <div class="absolute bottom-4 left-4 right-4 flex justify-around rounded-full py-2 px-2 backdrop-blur-md border" style="background: rgba(255,255,255,0.1); border-color: rgba(255,255,255,0.2);">
                                        <div class="text-white/80 text-xs">🏠</div>
                                        <div style="color: var(--gold);" class="text-xs">📊</div>
                                        <div class="text-white/80 text-xs">👤</div>
                                        <div class="text-white/80 text-xs">⚙️</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Decorative elements -->
                    <div class="absolute -top-6 -right-6 w-32 h-32 rounded-full blur-3xl -z-10" style="background: rgba(212,175,55,0.2);"></div>
                    <div class="absolute -bottom-6 -left-6 w-40 h-40 rounded-full blur-3xl -z-10" style="background: rgba(27,47,115,0.2);"></div>
                </div>
            </div>
        </div>

        <!-- Feature Cards -->
        <div class="grid md:grid-cols-3 gap-6 mb-16">
            <div class="card p-6 transition-all reveal reveal-delay-2" style="border-color: var(--card-border);" onmouseover="this.style.borderColor='var(--gold)'" onmouseout="this.style.borderColor='var(--card-border)'">
                <div style="color: var(--gold);" class="text-4xl mb-4">📸</div>
                <h3 class="text-xl font-bold mb-2" style="color: var(--text-primary);">Face Recognition</h3>
                <p class="text-sm leading-relaxed" style="color: var(--text-secondary);">Secure and contactless attendance using advanced facial recognition technology. Say goodbye to biometric fingerprints.</p>
                <div class="mt-4 flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full" style="background-color: var(--gold);"></span>
                    <span class="text-xs" style="color: var(--text-tertiary);">Supports low-light conditions</span>
                </div>
            </div>
            <div class="card p-6 transition-all reveal reveal-delay-3" style="border-color: var(--card-border);" onmouseover="this.style.borderColor='var(--gold)'" onmouseout="this.style.borderColor='var(--card-border)'">
                <div style="color: var(--gold);" class="text-4xl mb-4">🕒</div>
                <h3 class="text-xl font-bold mb-2" style="color: var(--text-primary);">Real-time Tracking</h3>
                <p class="text-sm leading-relaxed" style="color: var(--text-secondary);">Monitor work hours, overtime, and breaks in real-time. Get instant notifications for clock-in/out reminders.</p>
                <div class="mt-4 flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full" style="background-color: var(--gold);"></span>
                    <span class="text-xs" style="color: var(--text-tertiary);">GPS location verification</span>
                </div>
            </div>
            <div class="card p-6 transition-all reveal reveal-delay-4" style="border-color: var(--card-border);" onmouseover="this.style.borderColor='var(--gold)'" onmouseout="this.style.borderColor='var(--card-border)'">
                <div style="color: var(--gold);" class="text-4xl mb-4">🔐</div>
                <h3 class="text-xl font-bold mb-2" style="color: var(--text-primary);">Enterprise Security</h3>
                <p class="text-sm leading-relaxed" style="color: var(--text-secondary);">Two-factor authentication, device verification, and encrypted data transmission. Your data is always protected.</p>
                <div class="mt-4 flex items-center gap-2">
                    <span class="w-1.5 h-1.5 rounded-full" style="background-color: var(--gold);"></span>
                    <span class="text-xs" style="color: var(--text-tertiary);">GDPR compliant</span>
                </div>
            </div>
        </div>

        <!-- What's New Section -->
        <div class="card p-8 mb-16 reveal reveal-delay-2">
            <h2 class="text-2xl font-bold mb-6 flex items-center gap-2" style="color: var(--text-primary);">
                <span style="color: var(--gold);" class="text-3xl">✨</span> 
                <span>What's New in Version 1.0.0</span>
            </h2>
            
            <div class="grid md:grid-cols-2 gap-4">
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
        <div class="grid md:grid-cols-2 gap-8 mb-16">
            <div class="card p-8 reveal reveal-delay-2">
                <h3 class="text-xl font-bold mb-6" style="color: var(--text-primary);">Information</h3>
                <div class="space-y-4">
                    <div class="flex justify-between py-2" style="border-bottom: 1px solid var(--border-color);">
                        <span style="color: var(--text-tertiary);">Seller</span>
                        <span class="font-semibold" style="color: var(--text-primary);">ATIERA BSIT 4101 CLUSTER 1</span>
                    </div>
                    <div class="flex justify-between py-2" style="border-bottom: 1px solid var(--border-color);">
                        <span style="color: var(--text-tertiary);">Size</span>
                        <span class="font-semibold" style="color: var(--text-primary);">45.2 MB</span>
                    </div>
                    <div class="flex justify-between py-2" style="border-bottom: 1px solid var(--border-color);">
                        <span style="color: var(--text-tertiary);">Category</span>
                        <span class="font-semibold" style="color: var(--text-primary);">Business</span>
                    </div>
                    <div class="flex justify-between py-2" style="border-bottom: 1px solid var(--border-color);">
                        <span style="color: var(--text-tertiary);">Compatibility</span>
                        <span class="font-semibold" style="color: var(--text-primary);">Android 5.0+ / iOS 12.0+</span>
                    </div>
                    <div class="flex justify-between py-2">
                        <span style="color: var(--text-tertiary);">Languages</span>
                        <span class="font-semibold" style="color: var(--text-primary);">English</span>
                    </div>
                </div>
            </div>

            <div class="card p-8 reveal reveal-delay-3">
                <h3 class="text-xl font-bold mb-6" style="color: var(--text-primary);">Ratings & Reviews</h3>
                <div class="flex items-center gap-6 mb-6">
                    <div class="text-5xl font-bold" style="color: var(--text-primary);">4.8</div>
                    <div>
                        <div class="rating-stars text-2xl">★★★★★</div>
                        <div class="text-sm mt-1" style="color: var(--text-tertiary);">Based on 128 ratings</div>
                    </div>
                </div>
                <div class="space-y-3">
                    <?php
                    $ratings = [5 => 85, 4 => 10, 3 => 3, 2 => 1, 1 => 1];
                    foreach ($ratings as $stars => $percentage) {
                        echo '<div class="flex items-center gap-3">';
                        echo '<span class="text-sm w-8 font-medium" style="color: var(--text-primary);">' . $stars . ' ★</span>';
                        echo '<div class="flex-1 h-2 rounded-full overflow-hidden" style="background: var(--border-color);">';
                        echo '<div class="h-full" style="width: ' . $percentage . '%; background: linear-gradient(90deg, var(--gold), var(--gold-light));"></div>';
                        echo '</div>';
                        echo '<span class="text-sm w-12" style="color: var(--text-tertiary);">' . $percentage . '%</span>';
                        echo '</div>';
                    }
                    ?>
                </div>
            </div>
        </div>

        <!-- Description Section -->
        <div class="card p-8 mb-16 reveal reveal-delay-2">
            <h2 class="text-2xl font-bold mb-6" style="color: var(--text-primary);">Description</h2>
            <div class="space-y-6 app-store-description">
                <p style="color: var(--text-secondary);" class="leading-relaxed">
                    <span style="color: var(--gold); font-weight: bold; font-size: 1.2rem;">Atiera HR3</span> is the ultimate workforce management solution 
                    designed for modern businesses. With cutting-edge face recognition technology, 
                    employees can clock in and out securely without the need for physical contact or 
                    traditional biometric scanners.
                </p>
                
                <p class="font-semibold text-lg mt-8 mb-4" style="color: var(--text-primary);">🌟 Key Features:</p>
                
                <ul class="feature-list space-y-3">
                    <li><span class="font-semibold" style="color: var(--text-primary);">Smart Attendance:</span> <span style="color: var(--text-secondary);">Facial recognition ensures accurate and tamper-proof time tracking. The system works even in low-light conditions and recognizes faces from multiple angles.</span></li>
                    <li><span class="font-semibold" style="color: var(--text-primary);">Leave Management:</span> <span style="color: var(--text-secondary);">Request time off, view your leave balance, and track approval status in real-time. Managers can approve or reject requests with a single tap.</span></li>
                    <li><span class="font-semibold" style="color: var(--text-primary);">Expense Claims:</span> <span style="color: var(--text-secondary);">Submit business expenses with photo receipts. Track the status of your claims from submission to reimbursement.</span></li>
                    <li><span class="font-semibold" style="color: var(--text-primary);">Shift Scheduling:</span> <span style="color: var(--text-secondary);">View your weekly schedule, request shift changes, and swap shifts with colleagues. Never miss a shift with push notifications.</span></li>
                    <li><span class="font-semibold" style="color: var(--text-primary);">Real-time Notifications:</span> <span style="color: var(--text-secondary);">Get instant alerts for shift reminders, leave approvals, claim updates, and important announcements.</span></li>
                    <li><span class="font-semibold" style="color: var(--text-primary);">Timesheet Reports:</span> <span style="color: var(--text-secondary);">Generate detailed timesheet reports for payroll processing. Export data in multiple formats.</span></li>
                    <li><span class="font-semibold" style="color: var(--text-primary);">Secure Authentication:</span> <span style="color: var(--text-secondary);">Two-factor authentication and device verification ensure only authorized users can access the system.</span></li>
                </ul>

                <div class="mt-8 p-6 rounded-xl border" style="background: linear-gradient(135deg, rgba(27,47,115,0.05), rgba(100,116,139,0.05)); border-color: var(--border-color);">
                    <p class="italic leading-relaxed" style="color: var(--text-secondary);">
                        Whether you're an employee tracking your work hours or a manager approving time-off requests, 
                        Atiera HR3 streamlines your HR processes with an intuitive interface and powerful features. 
                        Download now and transform the way you manage attendance!
                    </p>
                </div>
            </div>
        </div>

        <!-- Download Section -->
        <div class="card p-8 text-center mb-12 reveal reveal-delay-3" style="background: linear-gradient(135deg, rgba(27,47,115,0.05), rgba(139,92,246,0.05));">
            <h2 class="text-3xl font-bold mb-3" style="color: var(--text-primary);">Download Atiera HR3 Today</h2>
            <p class="text-lg mb-8 max-w-2xl mx-auto" style="color: var(--text-secondary);">Join thousands of businesses using Atiera for workforce management</p>
            
            <div class="flex flex-col sm:flex-row justify-center gap-4 mb-6">
                <a href="#" class="btn !w-auto px-8 py-4 text-lg group min-w-[220px] btn-pulse">
                    <svg class="w-6 h-6 group-hover:scale-110 transition" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M3,20.5V3.5C3,2.91 3.34,2.39 3.84,2.15L13.69,12L3.84,21.85C3.34,21.6 3,21.09 3,20.5M16.81,15.12L6.05,21.34L14.54,12.85L16.81,15.12M20.16,10.81C20.5,11.08 20.75,11.5 20.75,12C20.75,12.5 20.53,12.9 20.18,13.18L17.89,14.5L15.39,12L17.89,9.5L20.16,10.81M6.05,2.66L16.81,8.88L14.54,11.15L6.05,2.66Z"/>
                    </svg>
                    <div class="text-left">
                        <div class="text-xs opacity-90">GET IT ON</div>
                        <div class="text-lg font-bold">Google Play</div>
                    </div>
                </a>
                <a href="#" class="btn !w-auto px-8 py-4 text-lg group min-w-[220px] btn-pulse">
                    <svg class="w-6 h-6 group-hover:scale-110 transition" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M18.7,12.5C18.7,10.3 20.2,8.4 22,7.5C21.1,5.5 19,4 16.5,4C14.1,4 12,5.5 11.2,7.5C10.4,5.5 8.3,4 5.9,4C3.4,4 1.3,5.5 0.4,7.5C2.2,8.4 3.7,10.3 3.7,12.5C3.7,14.7 2.2,16.6 0.4,17.5C1.3,19.5 3.4,21 5.9,21C8.3,21 10.4,19.5 11.2,17.5C12,19.5 14.1,21 16.5,21C19,21 21.1,19.5 22,17.5C20.2,16.6 18.7,14.7 18.7,12.5Z"/>
                    </svg>
                    <div class="text-left">
                        <div class="text-xs opacity-90">Download on the</div>
                        <div class="text-lg font-bold">App Store</div>
                    </div>
                </a>
            </div>
            
            <div class="flex items-center justify-center gap-4 text-sm" style="color: var(--text-tertiary);">
                <span>✓ Free download</span>
                <span class="w-1 h-1 rounded-full" style="background-color: var(--text-tertiary);"></span>
                <span>✓ No credit card</span>
                <span class="w-1 h-1 rounded-full" style="background-color: var(--text-tertiary);"></span>
                <span>✓ Instant access</span>
            </div>
        </div>

        <!-- Footer -->
        <footer class="text-center text-sm py-8 reveal reveal-delay-4" style="border-top: 1px solid var(--footer-border);">
            <p class="font-medium" style="color: var(--text-tertiary);">© 2025 ATIERA BSIT 4101 CLUSTER 1. All rights reserved.</p>
            <p class="mt-2 flex items-center justify-center gap-2" style="color: var(--text-tertiary);">
                <span>Made with</span>
                <span class="text-red-500 text-lg">❤️</span>
                <span>in the Philippines</span>
            </p>
            <div class="flex justify-center gap-6 mt-6">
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

    <!-- Dark Mode Toggle Script -->
    <script>
        (function() {
            // Theme management
            const modeBtn = document.getElementById('modeBtn');
            const wmImg = document.getElementById('wm');
            const loadingSpinner = document.getElementById('loadingSpinner');
            
            // Check for saved preference or system preference
            function getInitialTheme() {
                const savedTheme = localStorage.getItem('theme');
                if (savedTheme) {
                    return savedTheme === 'dark';
                }
                return window.matchMedia('(prefers-color-scheme: dark)').matches;
            }

            // Apply theme
            function setTheme(isDark) {
                // Show loading spinner for smooth transition
                if (loadingSpinner) {
                    loadingSpinner.classList.remove('hidden');
                }
                
                // Small delay to ensure spinner is visible
                setTimeout(() => {
                    if (isDark) {
                        document.documentElement.classList.add('dark');
                    } else {
                        document.documentElement.classList.remove('dark');
                    }
                    
                    // Save theme to localStorage and cookie for cross-page sync
                    const themeValue = isDark ? 'dark' : 'light';
                    localStorage.setItem('theme', themeValue);
                    document.cookie = `theme=${themeValue}; path=/; max-age=31536000`; // 1 year
                    
                    // Update button state
                    if (modeBtn) {
                        modeBtn.setAttribute('aria-pressed', String(isDark));
                        modeBtn.setAttribute('aria-label', isDark ? 'Switch to light mode' : 'Switch to dark mode');
                    }
                    
                    // Visual feedback
                    if (wmImg) {
                        wmImg.style.transform = 'scale(1.02)';
                        setTimeout(() => wmImg.style.transform = '', 200);
                    }
                    
                    // Hide loading spinner after transition
                    setTimeout(() => {
                        if (loadingSpinner) {
                            loadingSpinner.classList.add('hidden');
                        }
                    }, 300);
                }, 50);
            }

            // Initialize theme
            setTheme(getInitialTheme());

            // Theme toggle handler
            if (modeBtn) {
                modeBtn.addEventListener('click', () => {
                    const isDark = !document.documentElement.classList.contains('dark');
                    setTheme(isDark);
                });
            }

            // Listen for system preference changes
            window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', (e) => {
                if (!localStorage.getItem('theme')) {
                    setTheme(e.matches);
                }
            });

            // Security warning
            console.clear();
            console.log(
                "%cSTOP!",
                "color: #d4af37; font-size: 40px; font-weight: bold; text-shadow: 2px 2px 4px rgba(0,0,0,0.3);"
            );
            console.log(
                "%cThis console is intended for developers.\n" +
                "Do not paste or run code here unless you fully understand what it does.\n" +
                "Running unknown code may compromise your system or account.",
                "font-size: 14px; color: #666;"
            );

            // Smooth scrolling for anchor links
            document.querySelectorAll('a[href^="#"]').forEach(anchor => {
                anchor.addEventListener('click', function (e) {
                    e.preventDefault();
                    const target = document.querySelector(this.getAttribute('href'));
                    if (target) {
                        target.scrollIntoView({
                            behavior: 'smooth',
                            block: 'start'
                        });
                    }
                });
            });

            // Intersection Observer for reveal animations
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('reveal');
                        observer.unobserve(entry.target);
                    }
                });
            }, {
                threshold: 0.1,
                rootMargin: '50px'
            });

            // Observe all elements with reveal class
            document.querySelectorAll('.reveal').forEach(el => {
                if (!el.classList.contains('reveal-delay-1') && 
                    !el.classList.contains('reveal-delay-2') && 
                    !el.classList.contains('reveal-delay-3') && 
                    !el.classList.contains('reveal-delay-4') && 
                    !el.classList.contains('reveal-delay-5')) {
                    observer.observe(el);
                }
            });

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

            // Prevent flicker on page load
            document.documentElement.style.visibility = 'visible';
        })();
    </script>
</body>
</html>