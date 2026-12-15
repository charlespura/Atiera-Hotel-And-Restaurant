<?php

use App\Services\Chatbot\ChatbotClock;
use App\Services\Chatbot\ChatbotIntents;
use App\Services\Chatbot\ChatbotNavigation;
use App\Services\Chatbot\ChatbotQuickReplies;

it('answers "who is absent" locally, even after a greeting and a clock request', function () {
    $question = (new ChatbotClock)->removeRequest('hi date today and who is absent');
    $plan = ChatbotIntents::match($question, 'all', '2026-12-15');

    expect($plan['kind'])->toBe('absent')
        ->and($plan['tool'])->toBe('get_absences')
        ->and($plan['arguments']['start_date'])->toBe('2026-12-15');
});

it('keeps absence lists away from own-records scope and greets without the AI', function () {
    expect(ChatbotIntents::match('who is absent', 'self', '2026-12-15')['kind'])->toBe('clarification')
        ->and(ChatbotIntents::match('hi', 'self', '2026-12-15')['kind'])->toBe('clarification');
});

it('answers menu price, headcount and named-employee questions without the AI', function () {
    $cases = [
        'how much is chicken adobo' => 'menu', 'price of halo-halo' => 'menu',
        'how many employee in hr3 department' => 'headcount',
        'is emp-010 clock in today' => 'attendance', 'leave balance of jj manzano' => 'balance',
    ];
    foreach ($cases as $question => $kind) {
        expect(ChatbotIntents::match($question, 'all', '2026-12-15')['kind'] ?? null)->toBe($kind, $question);
    }
    foreach (['how much is my salary', 'how many leave days am I entitled to', 'jericho mahilom and jj manzano', 'leave balance of maria and jj'] as $question) {
        expect(ChatbotIntents::match($question, 'all', '2026-12-15'))->toBeNull($question);
    }
});

it('prints the menu price from live records and falls through when nothing matches', function () {
    $reply = function (array $result): ?array {
        $quick = new ChatbotQuickReplies(static fn (): array => $result, [['function' => ['name' => 'get_module_records']]], new ChatbotNavigation);

        return $quick->reply('how much is chicken adobo', 'all', (new ChatbotClock)->context());
    };
    $answer = $reply(['success' => true, 'total' => 1, 'records' => [['code' => 'MNU-01', 'name' => 'Chicken adobo rice meal', 'category' => 'Mains', 'price' => '320.00', 'is_available' => 1]]]);
    expect($answer['reply'])->toContain('₱320.00')->toContain('MNU-01')
        ->and($answer['provider'])->toBe('system')
        ->and($reply(['success' => true, 'total' => 0, 'records' => []]))->toBeNull();
});
