<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__, 2) . '/app/Services/Chatbot/ChatbotProviderBudget.php';
$budget = new ChatbotProviderBudget($argv[1], 'cross-process', ['concurrent' => 1, 'queue' => 2, 'wait_ms' => 1500]);
try {
    $lease = $budget->acquire(100);
    echo "acquired\n";
    fflush(STDOUT);
    fgets(STDIN);
    $budget->release($lease);
    echo "released\n";
} catch (GroqRateLimitException $error) {
    echo 'limited:' . $error->limitSource . "\n";
}
