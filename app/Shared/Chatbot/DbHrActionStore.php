<?php

namespace App\Shared\Chatbot;

use App\Support\Db;
use Illuminate\Support\Facades\DB as Query;

/** The store on Laravel's database connection; reads inside a confirmation share its transaction and row locks. */
final class DbHrActionStore implements HrActionStore
{
    private ?int $lastId = null;

    /** @return list<array<string, mixed>> */
    public function read(string $sql, array $parameters = [], bool $employees = false): array
    {
        return Db::all($sql, $parameters);
    }

    public function write(string $sql, array $parameters = []): int
    {
        $count = Db::exec($sql, $parameters);
        if (str_starts_with(ltrim($sql), 'INSERT')) {
            $id = Query::getPdo()->lastInsertId();
            $this->lastId = is_numeric($id) ? (int) $id : null;
        }

        return $count;
    }

    /** The generated ID from the most recent INSERT. */
    public function insertId(): int
    {
        return (int) $this->lastId;
    }

    public function transaction(callable $operation): mixed
    {
        return Db::tx($operation);
    }
}
