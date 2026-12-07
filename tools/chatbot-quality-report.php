<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/vendor/autoload.php';
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
require_once dirname(__DIR__) . '/app/Services/Chatbot/ChatbotTelemetry.php';
$days = 7;
foreach (array_slice($argv, 1) as $argument) {
    if (!preg_match('/^--days=([1-9]|[12][0-9]|30)$/D', $argument, $m)) {
        fwrite(STDERR, "Usage: php tools/chatbot-quality-report.php [--days=1..30]\n");
        exit(1);
    }
    $days = (int) $m[1];
}
echo json_encode((new ChatbotTelemetry())->report($days), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
