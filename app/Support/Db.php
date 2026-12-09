<?php

namespace App\Support;

use Illuminate\Support\Facades\DB as LaravelDB;

final class Db
{
    public static function all(string $sql, array $params = []): array
    {
        return array_map(static fn (object $row): array => (array) $row, LaravelDB::select($sql, $params));
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = LaravelDB::selectOne($sql, $params);

        return $row === null ? null : (array) $row;
    }

    public static function val(string $sql, array $params = []): mixed
    {
        $row = self::one($sql, $params);

        return $row === null ? null : reset($row);
    }

    public static function exec(string $sql, array $params = []): int
    {
        return LaravelDB::affectingStatement($sql, $params);
    }

    public static function tx(callable $work): mixed
    {
        return LaravelDB::transaction($work);
    }
}
