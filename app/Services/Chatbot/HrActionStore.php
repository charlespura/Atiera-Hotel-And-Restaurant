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
    private string $employeeDatabase;

    public function __construct(mysqli $main, mysqli $employees)
    {
        $this->main = $main;
        $result = $employees->query('SELECT DATABASE() AS name');
        $database = $result->fetch_assoc()['name'] ?? '';
        $result->free();
        if (!is_string($database) || $database === '') throw new RuntimeException('The employee database is unavailable.');
        $this->employeeDatabase = '`' . str_replace('`', '``', $database) . '`';
    }

    private function statement(mysqli $connection, string $sql, array $parameters): mysqli_stmt
    {
        $statement = $connection->prepare($sql);
        try {
            if ($parameters) {
                $types = '';
                foreach ($parameters as $value) $types .= is_int($value) ? 'i' : (is_float($value) ? 'd' : 's');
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
        // Employee locks must share the transaction used for schedule/leave
        // writes, even though the employee table lives in another database.
        // These names are fixed application tables, never model-supplied SQL.
        $sql = preg_replace('/\b(FROM|JOIN) (employees|departments|positions)\b/', '$1 ' . $this->employeeDatabase . '.$2', $sql);
        $statement = $this->statement($this->main, $sql, $parameters);
        try { return $statement->get_result()->fetch_all(MYSQLI_ASSOC); }
        finally { $statement->close(); }
    }

    public function write(string $sql, array $parameters = []): int
    {
        $statement = $this->statement($this->main, $sql, $parameters);
        try { return $statement->affected_rows; }
        finally { $statement->close(); }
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
