<?php

namespace App\Services\Chatbot;

use RuntimeException;

final class GroqRateLimitException extends RuntimeException
{
    public int $retryAfter;

    public string $limitSource;

    public function __construct(int $retryAfter = 60, string $limitSource = 'provider')
    {
        $this->retryAfter = max(1, min(86400, $retryAfter));
        $this->limitSource = $limitSource;
        $messages = [
            'queue' => 'AI is busy helping other employees. Retry after the countdown, or use the quick actions for live records.',
            'budget' => 'The chatbot is temporarily at its local processing limit. Retry after the countdown, or use the quick actions for live records.',
            'provider' => 'Groq is temporarily at its request or token limit. Try again after the countdown, or use My shift, My attendance, or Leave balance. An administrator can check the Groq account quota.',
        ];
        parent::__construct($messages[$limitSource] ?? $messages['provider'], 429);
    }
}
