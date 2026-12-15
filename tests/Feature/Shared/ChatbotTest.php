<?php

namespace Tests\Feature\Shared;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class ChatbotTest extends TestCase
{
    private string $state;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->state = sys_get_temp_dir().'/atiera-chatbot-'.bin2hex(random_bytes(4));
        putenv('GROQ_CHATBOT_STATE_DIR='.$this->state);
        config(['services.groq.key' => 'test-key']);
        Hr4Schema::access();
        Hr4Schema::shared();
        Schema::create('positions', function (Blueprint $t) {
            $t->string('position_id');
            $t->string('title');
        });
        Schema::create('chat_history', function (Blueprint $t) {
            $t->id();
            $t->string('employee_id');
            $t->string('sender');
            $t->text('message');
            $t->date('date_used')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('chatbot_review_items', function (Blueprint $t) {
            foreach (['review_id', 'user_id', 'asker_role', 'reason', 'user_note', 'question', 'answer', 'intent', 'provider', 'sources', 'expires_at'] as $c) {
                $t->text($c)->nullable();
            }
            $t->string('status')->default('New');
            $t->timestamp('created_at')->useCurrent();
        });
        DB::table('departments')->insert(['department_id' => 'd1', 'name' => 'Front Office']);
        DB::table('employees')->insert(['employee_id' => 'e-ana', 'user_id' => 'u-ana', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'department_id' => 'd1']);
        $this->actingAs(Hr4Schema::user('u-ana', ['leave.request' => 'own']));
    }

    protected function tearDown(): void
    {
        putenv('GROQ_CHATBOT_STATE_DIR');
        File::deleteDirectory($this->state);
        parent::tearDown();
    }

    private function ask(string $message, array $headers = [])
    {
        return $this->post('/api/chatbot.php', ['message' => $message, 'action' => 'chatbot'], $headers);
    }

    public function test_an_answer_can_be_rated_and_shared_for_review(): void
    {
        $answer = $this->ask('what time is it')->assertOk()->assertJson(['success' => true, 'provider' => 'system', 'intent' => 'clock'])->json();
        $id = $answer['response_id'];

        $this->post('/api/chatbot.php', ['action' => 'feedback', 'response_id' => $id, 'rating' => 'incorrect'])->assertJson(['success' => true]);
        $this->post('/api/chatbot.php', ['action' => 'feedback', 'response_id' => $id, 'rating' => 'helpful'])->assertStatus(409);
        $this->post('/api/chatbot.php', ['action' => 'feedback_detail', 'response_id' => $id, 'reason' => 'wrong_data', 'note' => 'Call me at 09171234567', 'share' => '1'])
            ->assertJson(['success' => true]);
        $this->assertDatabaseHas('chatbot_review_items', ['review_id' => $id, 'reason' => 'wrong_data', 'user_note' => 'Call me at [phone]', 'question' => 'what time is it']);
        $this->post('/api/chatbot.php', ['action' => 'feedback_detail', 'response_id' => $id, 'reason' => 'other', 'share' => '0'])->assertStatus(409);
        $this->post('/api/chatbot.php', ['action' => 'feedback', 'response_id' => str_repeat('0', 32), 'rating' => 'helpful'])->assertNotFound();
    }

    public function test_streamed_answers_end_with_the_final_event(): void
    {
        $response = $this->ask('what time is it', ['Accept' => 'application/x-ndjson, application/json'])->assertOk();
        $lines = array_values(array_filter(explode("\n", $response->streamedContent())));
        $final = json_decode(end($lines), true);
        $this->assertSame('final', $final['type']);
        $this->assertSame(200, $final['status']);
        $this->assertSame('clock', $final['body']['intent']);
        $this->assertCount(2, session('chatbot_turns'));
    }

    public function test_saved_answers_restore_feedback_state_and_disable_expired_feedback(): void
    {
        $answer = $this->ask('what time is it')->assertOk()->json();
        $id = $answer['response_id'];
        $this->post('/save-chat-history.php', ['sender' => 'bot', 'message' => json_encode([
            'hr3_chat' => 2, 'reply' => $answer['reply'], 'response_id' => $id,
            'feedback' => ['rating' => 'incorrect'], // Stored client state is not authoritative.
        ])])->assertJson(['success' => true]);
        $this->getJson('/get-chat-history.php')->assertJsonPath('0.feedback.rating', null)
            ->assertJsonPath('0.feedback.available', true);
        $this->post('/api/chatbot.php', ['action' => 'feedback', 'response_id' => $id, 'rating' => 'helpful'])->assertOk();
        $this->getJson('/get-chat-history.php')->assertJsonPath('0.feedback.rating', 'helpful')
            ->assertJsonPath('0.feedback.detail_submitted', false);
        $this->post('/api/chatbot.php', ['action' => 'feedback', 'response_id' => $id, 'rating' => 'incorrect'])->assertStatus(409);
        session()->forget('chatbot_responses');
        $this->getJson('/get-chat-history.php')->assertJsonPath('0.feedback.available', false)
            ->assertJsonPath('0.feedback.rating', null);
    }

    public function test_messages_are_checked_and_limited(): void
    {
        $this->ask('')->assertStatus(422);
        $this->ask(str_repeat('a', 4001))->assertStatus(422);
        $this->post('/api/chatbot.php', ['action' => 'confirm_hr_action', 'action_token' => 'nope'])->assertStatus(422);
        $this->post('/api/chatbot.php', ['action' => 'confirm_hr_action', 'action_token' => str_repeat('a', 32)])
            ->assertStatus(409)->assertJson(['error' => 'This action expired or belongs to another login. Ask for a new preview.']);
        for ($i = 0; $i < 14; $i++) { // the confirmation above counted too
            $this->ask('what time is it');
        }
        $this->ask('what time is it')->assertStatus(429)->assertHeader('Retry-After', '60');

        config(['services.groq.key' => '']);
        session()->forget('chatbot_requests');
        $this->ask('hello')->assertStatus(503);
    }

    public function test_daily_quota_disables_automatic_retry_but_direct_answers_still_work(): void
    {
        config(['services.groq.fallback_model' => 'none']);
        Http::fake(['api.groq.com/*' => Http::response(['error' => ['message' => 'requests per day (RPD) exceeded']], 429, ['retry-after' => '10'])]);
        $this->ask('Translate good morning to Tagalog')->assertStatus(429)
            ->assertJson(['retryable' => false, 'retry_after' => 10, 'limit_source' => 'provider']);
        $this->ask('What time is it?')->assertOk()->assertJson(['provider' => 'system']);
        Http::assertSentCount(1);
    }

    public function test_chat_history_and_old_addresses(): void
    {
        $this->post('/save-chat-history.php', ['sender' => 'user', 'message' => 'Hi'])->assertJson(['success' => true]);
        $this->post('/save-chat-history.php', ['sender' => 'admin', 'message' => 'Hi'])->assertJson(['success' => false, 'error' => 'Invalid data']);
        $this->getJson('/get-chat-history.php')->assertJsonPath('0.message', 'Hi')->assertJsonCount(1);

        $this->get('/api/chatbot-api.php')->assertStatus(410);
        $this->post('/api/chatbot-api.php', ['action' => 'chatbot', 'message' => 'what time is it'])->assertJson(['intent' => 'clock']);
        $this->get('/chatbot.php')->assertOk()->assertSee('id="chatbot-root"', false);
    }

    public function test_the_panel_is_on_staff_pages_only_for_people_with_an_employee_record(): void
    {
        $this->get('/shared/help')->assertOk()->assertSee('id="chatbot-root"', false)->assertSee('&quot;userId&quot;', false);

        $this->actingAs(Hr4Schema::user('u-system'));
        $this->get('/shared/help')->assertOk()->assertDontSee('id="chatbot-root"', false);
        $this->postJson('/api/chatbot.php', ['message' => 'what time is it'])->assertStatus(401);
    }
}
