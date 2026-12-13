<?php

// One PHP worker for chatbot-budget-concurrency.test.cjs: takes a slot of the shared AI budget, says "acquired",
// waits for a line on stdin, then releases it. Prints "limited:<source>" when the queue is full.
use App\Services\Chatbot\ChatbotProviderBudget;
use App\Services\Chatbot\GroqRateLimitException;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__, 3).'/vendor/autoload.php';
$budget = new ChatbotProviderBudget($argv[1], 'cross-process', ['concurrent' => 1, 'queue' => 2, 'wait_ms' => 1500]);
try {
    $lease = $budget->acquire(100);
    echo "acquired\n";
    fflush(STDOUT);
    fgets(STDIN);
    $budget->release($lease);
    echo "released\n";
} catch (GroqRateLimitException $error) {
    echo 'limited:'.$error->limitSource."\n";
}
