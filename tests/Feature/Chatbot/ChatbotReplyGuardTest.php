<?php

namespace Tests\Feature\Chatbot;

use App\Shared\Chatbot\ChatbotClock;
use App\Shared\Chatbot\ChatbotNavigation;
use App\Shared\Chatbot\ChatbotReplyGuard;
use DateTimeImmutable;
use LogicException;
use Tests\TestCase;

// Ported from legacy/tests/php/chatbot-reply-guard.php.

function check_chatbot_reply(bool $condition, string $description): void
{
    if (! $condition) {
        throw new LogicException($description);
    }
}

/** Each check throws LogicException with its own message when it fails. */
final class ChatbotReplyGuardTest extends TestCase
{
    public function test_a_line_with_only_a_rejected_link_is_removed(): void
    {
        $guard = new ChatbotReplyGuard(new ChatbotNavigation, 'all');
        foreach (["Link: /made/up\r", '**Link:** /made/up', 'Link: </made/up>', 'Link: (/made/up)', 'Link: `/made/up`', '- https://made.up/page.'] as $line) {
            $reply = $guard->filter("Before\n".$line."\nAfter")['reply'];
            $this->assertStringNotContainsString('unavailable link', $reply, $line);
            $this->assertStringNotContainsString('Link', $reply, $line);
            $this->assertStringContainsString('After', $reply);
        }
    }

    public function test_chatbot_reply_guard_checks(): void
    {
        $clock = (new ChatbotClock(static fn () => new DateTimeImmutable('2026-11-08T03:52:00Z')))->context();
        foreach (['', '/AtieraHotelAndRestaurant'] as $base) {
            $guard = new ChatbotReplyGuard(new ChatbotNavigation($base), 'all');
            $report = $base.'/hr3/shift/no-shift.php?start_date=2026-11-08&end_date=2026-11-08';
            $good = ['page' => 'no_shifts', 'title' => 'No Shift Employees', 'url' => $report];
            $bad = ['page' => 'no_shifts', 'title' => 'Invented link', 'url' => 'https://hr3.example.com/shift_requests'];
            $answer = $guard->filter('Open https://hr3.example.com/shift_requests or /shift_requests.', [$bad, $good]);
            check_chatbot_reply(! str_contains($answer['reply'], 'hr3.example.com') && ! str_contains($answer['reply'], '/shift_requests'), 'Invented links must never remain in generated reply text.');
            check_chatbot_reply(count($answer['links']) === 1 && $answer['links'][0]['url'] === $report, 'Only verified link metadata may reach the browser.');

            $answer = $guard->filter('Open http://localhost'.$report.'.', [$good]);
            check_chatbot_reply($answer['reply'] === 'Open '.$report.'.', 'An absolute system link must be converted to the actual local deployment path.');
            check_chatbot_reply(count($answer['links']) === 1, 'Repeated verified links must be deduplicated.');

            foreach ([
                'Date & Time (Asia/Manila): 2026-11-08 08:45 AM',
                'It is 08:45 AM in Manila.',
                'As of 08:45 AM today',
                '2026-11-08 08:45 AM',
            ] as $claim) {
                $answer = $guard->filter($claim."\n\nThere are 61 employees without shifts.", [$good], $clock);
                check_chatbot_reply(str_starts_with($answer['reply'], 'Date & time: November 8, 2026, 11:52 AM (Asia/Manila)'), 'Every requested-clock answer must use the verified instant.');
                check_chatbot_reply(! str_contains($answer['reply'], '08:45'), 'Generated current-clock claims must be removed.');
                check_chatbot_reply(str_contains($answer['reply'], '61 employees'), 'HR details must remain after clock replacement.');
            }
            $answer = $guard->filter('Your scheduled shift starts at 08:45 AM.', [], $clock);
            check_chatbot_reply(str_contains($answer['reply'], 'shift starts at 08:45 AM'), 'Scheduled work times must not be confused with the current clock.');
            $staff = new ChatbotReplyGuard(new ChatbotNavigation($base), 'self');
            check_chatbot_reply($staff->filter('My profile', [$good])['links'] === [], 'Response metadata must not widen the signed-in scope.');
        }
        echo "Chatbot reply guard checks passed.\n";

        $this->addToAssertionCount(1);
    }
}
