<?php

namespace App\Services\Chatbot;

/** Small database boundary so mutation workflows can be tested without HR data. */
interface HrActionStore
{
    public function read(string $sql, array $parameters = [], bool $employees = false): array;

    public function write(string $sql, array $parameters = []): int;

    public function transaction(callable $operation);
}
