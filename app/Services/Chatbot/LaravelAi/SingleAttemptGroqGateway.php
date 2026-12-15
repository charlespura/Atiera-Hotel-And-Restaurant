<?php

namespace App\Services\Chatbot\LaravelAi;

use Laravel\Ai\Gateway\Groq\GroqGateway;
use Throwable;

/** Every HTTP attempt must pass through our shared budget; retries belong to GroqClient/the widget. */
final class SingleAttemptGroqGateway extends GroqGateway
{
    protected function retryAfterSeconds(Throwable $exception): ?int
    {
        return null;
    }
}
