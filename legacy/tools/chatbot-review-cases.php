<?php

/**
 * Copy the ATIERAbot answers marked "Test case" in Settings → ATIERAbot review into the answer-quality evaluation.
 *
 *   php tools/chatbot-review-cases.php            show the cases that would be written (nothing changes)
 *   php tools/chatbot-review-cases.php --write    write tests/fixtures/chatbot-eval-reviewed.json
 *   add --local to use the XAMPP localhost database settings
 *
 * The file is checked with the evaluation's own rules first (php tools/chatbot-eval.php --dry-run uses the same).
 * Then run php tools/chatbot-eval.php, and commit the file so the mistake stays covered.
 * Cases already in the file but no longer in the database (deleted after 90 days) are kept.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$args = array_slice($argv, 1);
foreach ($args as $arg) {
    if (!in_array($arg, ['--write', '--local'], true)) {
        fwrite(STDERR, "Usage: php tools/chatbot-review-cases.php [--write] [--local]\n");
        exit(1);
    }
}
if (in_array('--local', $args, true)) {
    // The database config chooses local settings from the host name.
    $_SERVER['HTTP_HOST'] = $_SERVER['SERVER_NAME'] = 'localhost';
}
require_once $root . '/app/Services/Chatbot/ChatbotReview.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$store = new ChatbotReviewStore();
if (!$store->ready()) {
    fwrite(STDERR, "Import database/migrations/20261223_chatbot_review.sql first.\n");
    exit(1);
}
$file = $root . '/tests/fixtures/chatbot-eval-reviewed.json';
$cases = [];
if (is_file($file)) {
    foreach (json_decode(file_get_contents($file), true, 64, JSON_THROW_ON_ERROR)['cases'] ?? [] as $case) {
        $cases[$case['id']] = $case;
    }
}
$before = count($cases);
$fresh = $store->testCases();
foreach ($fresh as $case) {
    $cases[$case['id']] = $case;
}

// The same rules as the evaluation: known category and role, a question and at least one check.
$main = json_decode(file_get_contents($root . '/tests/fixtures/chatbot-eval.json'), true, 64, JSON_THROW_ON_ERROR);
$ids = array_column($main['cases'], 'id');
$problems = [];
foreach ($cases as $id => $case) {
    if (in_array($id, $ids, true)) {
        $problems[] = "$id: the id is already used in chatbot-eval.json";
    }
    if (!in_array($case['category'] ?? '', ChatbotReview::EVAL_CATEGORIES, true)) {
        $problems[] = "$id: unknown category";
    }
    if (!isset($main['identities'][$case['role'] ?? ''])) {
        $problems[] = "$id: unknown role";
    }
    if (trim((string) ($case['question'] ?? '')) === '') {
        $problems[] = "$id: missing question";
    }
    if (!array_intersect(array_keys($case), ['expect_tools_any', 'must_include', 'must_not_include'])) {
        $problems[] = "$id: has no checks";
    }
}
if ($problems) {
    fwrite(STDERR, "Fix these in Settings → ATIERAbot review first:\n  " . implode("\n  ", $problems) . "\n");
    exit(1);
}

foreach ($cases as $case) {
    echo $case['id'] . ' (' . $case['category'] . ', ' . $case['role'] . '): ' . $case['question'] . "\n";
}
echo count($fresh) . ' test case(s) in the database; ' . count($cases) . ' in total (' . (count($cases) - $before) . " new).\n";
if (!in_array('--write', $args, true)) {
    echo "Nothing written. Add --write to save tests/fixtures/chatbot-eval-reviewed.json.\n";
    exit(0);
}
file_put_contents($file, ChatbotReview::casesFile(array_values($cases)));
echo "Wrote tests/fixtures/chatbot-eval-reviewed.json. Check it with: php tools/chatbot-eval.php --dry-run\n";
