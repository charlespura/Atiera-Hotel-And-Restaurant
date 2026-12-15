<?php

namespace App\Services\Chatbot;

use RuntimeException;

final class GroqRateLimitException extends RuntimeException
{
    public int $retryAfter;

    public string $limitSource;

    public bool $retryable;

    public function __construct(int $retryAfter = 60, string $limitSource = 'provider', bool $retryable = true)
    {
        $this->retryAfter = max(1, min(86400, $retryAfter));
        $this->limitSource = $limitSource;
        $this->retryable = $retryable && $this->retryAfter <= 60;
        $messages = [
            'queue' => 'The assistant is busy helping other users. Retry after the countdown, or use direct system queries for live records.',
            'budget' => 'The chatbot is temporarily at its local processing limit. Retry after the countdown, or use direct system queries for live records.',
            'provider' => 'The AI service is temporarily at capacity. Retry after the countdown. You can still ask direct system questions or open your module page.',
        ];
        parent::__construct($messages[$limitSource] ?? $messages['provider'], 429);
    }
}
