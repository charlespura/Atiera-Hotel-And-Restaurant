<?php

namespace App\Console\Commands;

use App\Services\Chatbot\ChatbotEvaluation;
use App\Shared\Settings\ChatbotReviewService;
use Illuminate\Console\Command;

/**
 * Copy the ATIERAbot answers marked "Test case" in Settings → ATIERAbot review into the answer-quality evaluation
 * (legacy tools/chatbot-review-cases.php). Without --write it only lists them. The cases are checked with the
 * evaluation's own rules first; cases already in the file but no longer in the database (deleted after 90 days) are
 * kept. Then run `php artisan chatbot:eval`, and commit the file so the mistake stays covered.
 */
final class ChatbotReviewCasesCommand extends Command
{
    protected $signature = 'chatbot:review-cases {--write : Write resources/chatbot/eval/chatbot-eval-reviewed.json}';

    protected $description = 'Copy ATIERAbot answers marked "Test case" into the evaluation';

    public function handle(ChatbotReviewService $store): int
    {
        if (! $store->ready()) {
            $this->error('Import database/migrations/20261223_chatbot_review.sql first.');

            return self::FAILURE;
        }
        $file = ChatbotEvaluation::reviewedFile();
        $cases = [];
        if (is_file($file)) {
            foreach (json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR)['cases'] ?? [] as $case) {
                $cases[$case['id']] = $case;
            }
        }
        $before = count($cases);
        $fresh = $store->testCases();
        foreach ($fresh as $case) {
            $cases[$case['id']] = $case;
        }

        // The same rules as the evaluation: known category and role, a question and at least one check.
        $main = ChatbotEvaluation::dataset(false);
        $ids = array_column($main['cases'], 'id');
        $problems = [];
        foreach ($cases as $id => $case) {
            if (in_array($id, $ids, true)) {
                $problems[] = "$id: the id is already used in chatbot-eval.json";
            }
            if (! in_array($case['category'] ?? '', ChatbotReviewService::EVAL_CATEGORIES, true)) {
                $problems[] = "$id: unknown category";
            }
            if (! isset($main['identities'][$case['role'] ?? ''])) {
                $problems[] = "$id: unknown role";
            }
            if (trim((string) ($case['question'] ?? '')) === '') {
                $problems[] = "$id: missing question";
            }
            if (! array_intersect(array_keys($case), ['expect_tools_any', 'must_include', 'must_not_include'])) {
                $problems[] = "$id: has no checks";
            }
        }
        if ($problems) {
            $this->error("Fix these in Settings → ATIERAbot review first:\n  ".implode("\n  ", $problems));

            return self::FAILURE;
        }

        foreach ($cases as $case) {
            $this->line($case['id'].' ('.$case['category'].', '.$case['role'].'): '.$case['question']);
        }
        $this->line(count($fresh).' test case(s) in the database; '.count($cases).' in total ('.(count($cases) - $before).' new).');
        if (! $this->option('write')) {
            $this->line('Nothing written. Add --write to save resources/chatbot/eval/chatbot-eval-reviewed.json.');

            return self::SUCCESS;
        }
        file_put_contents($file, ChatbotReviewService::casesFile(array_values($cases)));
        $this->line('Wrote resources/chatbot/eval/chatbot-eval-reviewed.json. Check it with: php artisan chatbot:eval --dry-run');

        return self::SUCCESS;
    }
}
