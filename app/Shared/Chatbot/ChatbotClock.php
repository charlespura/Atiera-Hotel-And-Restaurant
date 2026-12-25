<?php

namespace App\Shared\Chatbot;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use UnexpectedValueException;

/** Supplies the current system time independently of the AI and PHP's default timezone. */
final class ChatbotClock
{
    private const TIMEZONE = 'Asia/Manila';

    /** @var callable(): mixed */
    private $now;

    private const REQUEST_PATTERNS = [
        '~\b(?:current|local|manila|philippine)\s+(?:date|time)(?:\s*(?:and|&)\s*(?:date|time))?\b~iu',
        '~\b(?:date|time)\s+(?:today|now)(?:\s*(?:and|&)\s*(?:date|time)(?:\s+(?:today|now))?)?\b~iu',
        '~\b(?:today(?:[\x{2019}\x{27}]s)?|todays)\s+(?:date|time)(?:\s*(?:and|&)\s*(?:date|time))?\b~iu',
        '~\bwhat(?:\s+time\s+is\s+it|\s+is\s+(?:the\s+)?time|[\x{2019}\x{27}]s\s+(?:the\s+)?time)(?:\s+(?:today|now))?\b(?!\s+(?:for|of|does|should|to)\b)(?:\s+in\s+(?:manila|the\s+philippines))?~iu',
        '~\bwhat(?:\s+is|[\x{2019}\x{27}]s)\s+(?:the\s+)?date(?:\s+(?:today|now))?\b(?!\s+(?:for|of)\b)~iu',
        '~^\s*(?:(?:please\s+)?(?:tell|show|give)\s+me\s+)?(?:the\s+)?(?:date\s*(?:and|&)\s*time|time\s*(?:and|&)\s*date)(?:\s+please)?\s*[?.!]*\s*$~iu',
        '~\b(?:anong\s+oras\s+na|oras\s+ngayon|(?:anong\s+)?petsa\s+ngayon)\b~iu',
    ];

    public function __construct(?callable $now = null)
    {
        $this->now = $now ?? static fn (): DateTimeImmutable => new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE));
    }

    /** @return array<string, int|string> */
    public function context(): array
    {
        $instant = ($this->now)();
        if (! $instant instanceof DateTimeInterface) {
            throw new UnexpectedValueException('The chatbot clock must return a DateTimeInterface.');
        }
        $local = DateTimeImmutable::createFromInterface($instant)->setTimezone(new DateTimeZone(self::TIMEZONE));

        return [
            'date' => $local->format('Y-m-d'),
            'time' => $local->format('H:i:s'),
            'time_12h' => $local->format('h:i A'),
            'datetime' => $local->format(DateTimeInterface::ATOM),
            'display' => $local->format('F j, Y, g:i A').' ('.self::TIMEZONE.')',
            'timezone' => self::TIMEZONE,
            'timestamp' => $local->getTimestamp(),
        ];
    }

    public function isRequested(string $message): bool
    {
        foreach (self::REQUEST_PATTERNS as $pattern) {
            if (preg_match($pattern, $message) === 1) {
                return true;
            }
        }

        return false;
    }

    /** Leaves the HR part of a mixed question available for normal routing. */
    public function removeRequest(string $message): string
    {
        if (! $this->isRequested($message)) {
            return $message;
        }
        foreach (self::REQUEST_PATTERNS as $pattern) {
            $message = preg_replace($pattern, ' ', $message) ?? $message;
        }
        $message = trim(preg_replace('~\s+~u', ' ', $message) ?? $message);
        $message = preg_replace('~^(?:\s|[,;:?.!&]|and\b)+|(?:\s|[,;:?.!&]|\band)+$~iu', '', $message) ?? $message;
        if (preg_match('~^(?:please\s+)?(?:(?:can|could)\s+you\s+)?(?:(?:tell|show|give)\s+me\s*)?(?:what\s+is\s*)?(?:the\s*)?(?:please)?$~iu', $message)) {
            return '';
        }

        return trim($message);
    }
}
