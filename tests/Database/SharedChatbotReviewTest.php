<?php

namespace Tests\Database;

use App\Exceptions\RuleViolation;
use App\Shared\Settings\ChatbotReviewService;
use App\Support\Db;
use Tests\TestCase;

final class SharedChatbotReviewTest extends TestCase
{
    use Hr4Parity;

    public function test_list_counts_review_and_cases_match_legacy(): void
    {
        $id = str_repeat('e1', 16);
        $seed = "INSERT INTO chatbot_review_items (review_id, user_id, asker_role, reason, question, answer, provider, expires_at)
                 VALUES ('$id', 'user-admin', 'Admin', 'wrong_data', 'Parity question', 'Parity answer', 'groq', '2099-01-01 00:00:00')";
        $inputs = [
            ['question' => 'Leave of Juan?', 'category' => 'data', 'role' => 'Admin', 'tool' => 'get_leave_balances', 'must_include' => "4.5\nA | a", 'must_not_include' => "₱\n"],
            ['question' => 'Hi [email]', 'category' => 'data', 'role' => 'Admin', 'tool' => 'get_x'],
            ['question' => 'Q', 'category' => 'data', 'role' => 'Boss', 'tool' => 'get_x'],
        ];
        $script = '$seed = '.var_export($seed, true).'; $id = '.var_export($id, true).'; $inputs = '.var_export($inputs, true).";\n".<<<'PHP'
            hr_exec($seed);
            require_once APP_ROOT . '/app/Services/Chatbot/ChatbotReview.php';
            $s = new ChatbotReviewStore();
            $out['cases'] = [];
            foreach ($inputs as $in) {
                try { $out['cases'][] = ChatbotReview::testCase($id, $in); } catch (InvalidArgumentException $e) { $out['cases'][] = $e->getMessage(); }
            }
            $s->review($id, 'Test case', ' note ', $out['cases'][0], 'user-admin');
            $out['row'] = hr_one('SELECT status, review_note, test_case, reviewed_by FROM chatbot_review_items WHERE review_id = ?', [$id]);
            $out['list'] = array_column($s->list(null, 200), 'review_id');
            $out['counts'] = $s->counts();
            $out['file'] = ChatbotReview::casesFile($s->testCases());
            PHP;
        $expected = $this->legacy('demo.admin', $script);

        Db::exec($seed);
        $s = app(ChatbotReviewService::class);
        $cases = [];
        foreach ($inputs as $in) {
            try {
                $cases[] = ChatbotReviewService::testCase($id, $in);
            } catch (RuleViolation $e) {
                $cases[] = $e->getMessage();
            }
        }
        $this->assertSame($expected['cases'], $cases);
        $s->review($id, 'Test case', ' note ', $cases[0], 'user-admin');
        $this->assertEquals($expected['row'], Db::one('SELECT status, review_note, test_case, reviewed_by FROM chatbot_review_items WHERE review_id = ?', [$id]));
        $this->assertSame($expected['list'], array_column($s->list(null, 200), 'review_id'));
        $this->assertSame($expected['counts'], $s->counts());
        // Same cases; only the description line names the artisan commands now (docs/archive/Laravel13.md, Phase 9).
        $this->assertSame(json_decode($expected['file'], true)['cases'], json_decode(ChatbotReviewService::casesFile($s->testCases()), true)['cases']);
    }
}
