<?php

namespace App\Exceptions;

final class RuleViolation extends \RuntimeException
{
    public function __construct(string $message = '', int $code = 0, ?\Throwable $previous = null, public readonly ?string $field = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
