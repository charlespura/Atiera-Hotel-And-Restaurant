<?php

/** Small database boundary so mutation workflows can be tested without HR data. */
interface HrActionStore
{
    public function read(string $sql, array $parameters = [], bool $employees = false): array;
    public function write(string $sql, array $parameters = []): int;
    public function transaction(callable $operation);
}

final class MysqlHrActionStore implements HrActionStore
{
    private mysqli $main;

    /** $employees is kept for callers that pass both connections; every table is in the same database. */
    public function __construct(mysqli $main, mysqli $employees)
    {
        $this->main = $main;
    }

    private function statement(mysqli $connection, string $sql, array $parameters): mysqli_stmt
    {
        $statement = $connection->prepare($sql);
        try {
            if ($parameters) {
                $types = '';
                foreach ($parameters as $value) {
                    $types .= is_int($value) ? 'i' : (is_float($value) ? 'd' : 's');
                }
                $statement->bind_param($types, ...$parameters);
            }
            $statement->execute();
            return $statement;
        } catch (Throwable $error) {
            $statement->close();
            throw $error;
        }
    }

    public function read(string $sql, array $parameters = [], bool $employees = false): array
    {
        // Employee locks share the transaction used for schedule/leave writes (one connection, one database).
        $statement = $this->statement($this->main, $sql, $parameters);
        try {
            return $statement->get_result()->fetch_all(MYSQLI_ASSOC);
        } finally {
            $statement->close();
        }
    }

    public function write(string $sql, array $parameters = []): int
    {
        $statement = $this->statement($this->main, $sql, $parameters);
        try {
            return $statement->affected_rows;
        } finally {
            $statement->close();
        }
    }

    /** The generated ID from the most recent INSERT on this store's connection. */
    public function insertId(): int
    {
        return (int) $this->main->insert_id;
    }

    public function transaction(callable $operation)
    {
        $this->main->begin_transaction();
        try {
            $result = $operation();
            $this->main->commit();
            return $result;
        } catch (Throwable $error) {
            $this->main->rollback();
            throw $error;
        }
    }
}
