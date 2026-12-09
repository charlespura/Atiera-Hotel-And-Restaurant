<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class Db
{
    public static function all(string $sql, array $params = []): array
    {
        return array_map(static fn (object $row): array => (array) $row, DB::select($sql, $params));
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = DB::selectOne($sql, $params);

        return $row === null ? null : (array) $row;
    }

    public static function val(string $sql, array $params = []): mixed
    {
        $row = self::one($sql, $params);

        return $row === null ? null : reset($row);
    }

    public static function exec(string $sql, array $params = []): int
    {
        return DB::affectingStatement($sql, $params);
    }

    public static function tx(callable $work): mixed
    {
        return DB::transaction($work);
    }
}
