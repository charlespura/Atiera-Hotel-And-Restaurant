<?php

namespace App\Shared\Chatbot;

/** Small database boundary so mutation workflows can be tested without HR data. */
interface HrActionStore
{
    /**
     * @param list<mixed> $parameters
     * @return array<mixed>
     */
    public function read(string $sql, array $parameters = [], bool $employees = false): array;

    /** @param list<mixed> $parameters */
    public function write(string $sql, array $parameters = []): int;

    /** @return mixed what $operation returns */
    public function transaction(callable $operation);
}
