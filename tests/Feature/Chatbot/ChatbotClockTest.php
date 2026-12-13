<?php

namespace Tests\Feature\Chatbot;

use App\Services\Chatbot\ChatbotClock;
use DateTime;
use DateTimeImmutable;
use LogicException;
use Tests\TestCase;

// Ported from legacy/tests/php/chatbot-clock.php.

function check_chatbot_clock(bool $condition, string $description): void
{
    if (! $condition) {
        throw new LogicException($description);
    }
}

/** Each check throws LogicException with its own message when it fails. */
final class ChatbotClockTest extends TestCase
{
    public function test_chatbot_clock_checks(): void
    {
        $clock = new ChatbotClock(static fn () => new DateTimeImmutable('2026-11-08T03:52:00Z'));
        $context = $clock->context();
        check_chatbot_clock($context['date'] === '2026-11-08', 'The requested local date must come from the injected instant.');
        check_chatbot_clock($context['time'] === '11:52:00' && $context['time_12h'] === '11:52 AM', '03:52 UTC must display as 11:52 AM in Manila.');
        check_chatbot_clock($context['datetime'] === '2026-11-08T11:52:00+08:00', 'The timestamp must carry its Manila offset.');
        check_chatbot_clock($context['display'] === 'November 8, 2026, 11:52 AM (Asia/Manila)', 'The display must identify its timezone.');
        check_chatbot_clock($context['timezone'] === 'Asia/Manila' && $context['timestamp'] === 1794109920, 'The clock must preserve the instant and named timezone.');

        $originalTimezone = date_default_timezone_get();
        try {
            date_default_timezone_set('America/New_York');
            check_chatbot_clock($clock->context() === $context, 'The PHP host timezone must not change the chatbot clock.');
            date_default_timezone_set('UTC');
            check_chatbot_clock($clock->context() === $context, 'UTC hosts must produce the same Manila display.');
        } finally {
            date_default_timezone_set($originalTimezone);
        }

        $beforeMidnight = new ChatbotClock(static fn () => new DateTimeImmutable('2026-11-08T15:59:59Z'));
        $afterMidnight = new ChatbotClock(static fn () => new DateTimeImmutable('2026-11-08T16:00:00Z'));
        check_chatbot_clock($beforeMidnight->context()['date'] === '2026-11-08', 'The local date before midnight must remain November 8.');
        check_chatbot_clock($afterMidnight->context()['date'] === '2026-11-09' && $afterMidnight->context()['time'] === '00:00:00', 'Midnight must advance the Manila date independently of UTC.');

        $mutable = new DateTime('2026-11-08T03:52:00Z');
        $mutableClock = new ChatbotClock(static fn () => $mutable);
        check_chatbot_clock($mutableClock->context() === $context && $mutable->format('P') === '+00:00', 'Reading the clock must not mutate an injected DateTime.');

        foreach ([
            'what time is it', 'What time is it in Manila?', 'what is the time?', "What's the time now?",
            'date today and time give me the employee no shift today', 'current date and time', 'today date',
            "today's date", 'time now', 'date and time', 'please tell me the date today', 'anong oras na',
        ] as $question) {
            check_chatbot_clock($clock->isRequested($question), 'An explicit current-time question must be recognized: '.$question);
        }
        foreach ([
            'no shift today', 'attendance today', 'show my time off', 'clock in now', 'open timesheet',
            'time sheet today', 'what time is my shift today', 'what is the time for my shift?',
            'my shift date and time', 'What is the date of my next leave?',
        ] as $question) {
            check_chatbot_clock(! $clock->isRequested($question), 'HR and scheduled-time questions must remain HR questions: '.$question);
            check_chatbot_clock($clock->removeRequest($question) === $question, 'HR-only questions must not be changed: '.$question);
        }
        check_chatbot_clock($clock->removeRequest('date today and time give me the employee no shift today') === 'give me the employee no shift today', 'Mixed requests must preserve the HR lookup.');
        check_chatbot_clock($clock->removeRequest('what time is it and who has no shift today') === 'who has no shift today', 'Combined current-time questions must preserve their second question.');
        foreach (['what time is it?', 'current date and time', 'please tell me the date today', 'date and time', 'What time is it in Manila?'] as $question) {
            check_chatbot_clock($clock->removeRequest($question) === '', 'Time-only questions must need no model response: '.$question);
        }

        $calls = 0;
        $fresh = new ChatbotClock(static function () use (&$calls) {
            return new DateTimeImmutable('2026-11-08T03:52:0'.$calls++.'Z');
        });
        check_chatbot_clock($fresh->context()['time'] === '11:52:00' && $fresh->context()['time'] === '11:52:01', 'Each context read must get a fresh instant.');

        echo "Chatbot clock checks passed.\n";

        $this->addToAssertionCount(1);
    }
}
