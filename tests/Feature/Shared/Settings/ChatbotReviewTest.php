<?php

namespace Tests\Feature\Shared\Settings;

use App\Exceptions\RuleViolation;
use App\Shared\Settings\ChatbotReviewService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class ChatbotReviewTest extends TestCase
{
    private string $base = '/shared/settings/chatbot-review';

    private string $id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Schema::create('chatbot_review_items', function (Blueprint $t) {
            $t->string('review_id')->primary();
            $t->string('user_id');
            $t->string('asker_role')->nullable();
            $t->string('reason');
            $t->text('user_note')->nullable();
            $t->text('question');
            $t->text('answer');
            $t->string('intent')->nullable();
            $t->string('provider')->nullable();
            $t->text('sources')->nullable();
            $t->string('status')->default('New');
            $t->text('review_note')->nullable();
            $t->text('test_case')->nullable();
            $t->string('reviewed_by')->nullable();
            $t->dateTime('reviewed_at')->nullable();
            $t->dateTime('created_at');
            $t->dateTime('expires_at');
        });
        $this->id = str_repeat('ab', 16);
        DB::table('chatbot_review_items')->insert([
            ['review_id' => $this->id, 'user_id' => 'u-x', 'asker_role' => 'Front Desk Manager', 'reason' => 'missing_policy', 'user_note' => null, 'question' => 'How many leave days?',
                'answer' => 'I do not know.', 'intent' => null, 'provider' => 'groq', 'sources' => '["Leave guide"]', 'status' => 'New', 'created_at' => '2026-12-10 09:00:00', 'expires_at' => '2027-03-10 09:00:00'],
            ['review_id' => str_repeat('cd', 16), 'user_id' => 'u-x', 'asker_role' => null, 'reason' => 'other', 'user_note' => null, 'question' => 'Old', 'answer' => 'Old',
                'intent' => null, 'provider' => 'system', 'sources' => null, 'status' => 'New', 'created_at' => '2026-09-01 09:00:00', 'expires_at' => '2026-11-30 09:00:00'],
        ]);
        $this->travelTo('2026-12-12 10:00:00');
    }

    public function test_test_case_rules(): void
    {
        $case = ChatbotReviewService::testCase($this->id, ['question' => 'Leave days of Juan?', 'category' => 'policy', 'role' => 'Manager',
            'tool' => 'get_leave_balances', 'must_include' => "4.5\nPending | pending\n", 'must_not_include' => '₱']);
        $this->assertSame(['id' => 'review-abababababab', 'category' => 'policy', 'role' => 'Manager', 'question' => 'Leave days of Juan?',
            'expect_tools_any' => ['get_leave_balances'], 'must_include' => [['4.5'], ['Pending', 'pending']], 'must_not_include' => ['₱']], $case);
        foreach ([
            [['question' => 'Hi [name]'], 'Replace the hidden details ([name], [number]…) in the test question with the test data, for example Juan Dela Cruz.'],
            [['category' => 'x'], 'Choose a test category.'],
            [['tool' => 'Bad Tool'], 'The expected tool is a name such as get_leave_balances.'],
            [['tool' => '', 'must_include' => '', 'must_not_include' => ''], 'Add at least one check: an expected tool, words the answer must include, or words it must not include.'],
        ] as [$override, $message]) {
            try {
                ChatbotReviewService::testCase($this->id, $override + ['question' => 'Q', 'category' => 'data', 'role' => 'Admin', 'tool' => 'get_x']);
                $this->fail('No error for '.json_encode($override));
            } catch (RuleViolation $error) {
                $this->assertSame($message, $error->getMessage());
            }
        }
    }

    public function test_reviewers_decide_and_download_cases(): void
    {
        $this->actingAs(Hr4Schema::user('u-rev', ['chatbot.review' => 'all']));
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/settings/chatbot-review')
            ->where('ready', true)->where('status', 'New')->has('rows', 1)->where('counts.status.New', 1)->where('counts.reason.missing_policy', 1)->missing('rows.0.user_id'));
        $this->get($this->base.'?id='.$this->id.'&status=all')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('item.reason', 'Did not know the policy or answer')->where('item.case.category', 'policy')->where('item.case.role', 'Manager')->where('item.sources', ['Leave guide']));

        $this->post($this->base, ['review_id' => $this->id, 'status' => 'Test case', 'case_question' => 'Q', 'case_category' => 'data', 'case_role' => 'Admin'])
            ->assertRedirect($this->base.'?id='.$this->id)->assertSessionHasErrors(['review' => 'Add at least one check: an expected tool, words the answer must include, or words it must not include.']);
        $this->post($this->base, ['review_id' => $this->id, 'back_status' => 'all', 'status' => 'Test case', 'review_note' => 'Added the guide', 'case_question' => 'Leave days?',
            'case_category' => 'policy', 'case_role' => 'Manager', 'case_must_include' => '15'])
            ->assertRedirect($this->base.'?status=all')->assertSessionHas('success', 'Saved as test case review-abababababab. Download the test cases to add it to the evaluation.');
        $this->assertDatabaseHas('chatbot_review_items', ['review_id' => $this->id, 'status' => 'Test case', 'review_note' => 'Added the guide', 'reviewed_by' => 'u-rev']);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'chatbot.review_updated']);

        $file = $this->get($this->base.'?download=cases')->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="chatbot-eval-reviewed.json"');
        $this->assertSame('review-abababababab', json_decode($file->getContent(), true)['cases'][0]['id']);
        $this->post($this->base, ['review_id' => 'nope', 'status' => 'Fixed'])->assertSessionHas('danger');
        $this->get($this->base.'.php?status=Fixed')->assertStatus(308)->assertRedirect($this->base.'?status=Fixed');
    }

    public function test_others_cannot_open_it(): void
    {
        $this->actingAs(Hr4Schema::user('u-staff'));
        $this->get($this->base)->assertForbidden();
        $this->post($this->base, ['review_id' => $this->id, 'status' => 'Fixed'])->assertForbidden();
    }
}
