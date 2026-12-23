<?php

namespace App\Fin\Financials;

use App\Exceptions\RuleViolation;

/**
 * Reads the lines of a bank statement from a CSV file (or cells pasted from a sheet). Banks name their columns
 * differently, so the columns are found by their headings: a date, a description, and either one amount or money out
 * and money in. Other columns, such as the running balance, are ignored.
 */
final class BankStatementFile
{
    public const MAX_LINES = 2000;

    /** @return list<array{date: string, description: string, reference: string, amount: float}> money in is positive, money out negative */
    public static function read(string $content): array
    {
        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $rows = self::rows($content);
        [$start, $columns] = self::heading($rows);
        $dates = array_map(static fn (array $row): string => trim($row[$columns['date']] ?? ''), array_slice($rows, $start));
        $dayFirst = self::dayFirst($dates);
        $lines = [];
        foreach (array_slice($rows, $start, null, true) as $number => $row) {
            $amount = self::amount($row, $columns);
            if ($amount === null) {
                continue; // a blank row, or an opening or closing balance with no movement
            }
            $date = self::date(trim($row[$columns['date']] ?? ''), $dayFirst);
            if ($date === null) {
                throw new RuleViolation(__('Row :row: the date is not clear. Use dates like 2026-12-31 or 12/31/2026.', ['row' => $number + 1]), field: 'file');
            }
            $lines[] = [
                'date' => $date,
                'description' => mb_substr(trim((string) preg_replace('/\s+/', ' ', $row[$columns['description'] ?? -1] ?? '')), 0, 255),
                'reference' => mb_substr(trim($row[$columns['reference'] ?? -1] ?? ''), 0, 64),
                'amount' => $amount,
            ];
        }
        if (count($lines) > self::MAX_LINES) {
            throw new RuleViolation(__('A statement can have up to :max lines. Split it into shorter periods.', ['max' => number_format(self::MAX_LINES)]), field: 'file');
        }

        return $lines;
    }

    /** @return list<list<string>> */
    private static function rows(string $content): array
    {
        $first = strtok($content, "\r\n") ?: '';
        $separator = ',';
        foreach (["\t", ';'] as $candidate) {
            if (substr_count($first, $candidate) > substr_count($first, $separator)) {
                $separator = $candidate;
            }
        }
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return [];
        }
        fwrite($stream, $content);
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, 0, $separator, '"', '')) !== false) {
            $rows[] = array_map(static fn (?string $cell): string => (string) $cell, $row);
        }
        fclose($stream);

        return $rows;
    }

    /**
     * The row after the headings, and which column holds what.
     *
     * @param  list<list<string>>  $rows
     * @return array{0: int, 1: array<string, int>}
     */
    private static function heading(array $rows): array
    {
        $patterns = [
            'date' => '/\bdate\b|petsa/',
            'debit' => '/debit|withdraw|money out|paid out/',
            'credit' => '/credit|deposit|money in|paid in/',
            'side' => '/^(type|dr ?cr|cr ?dr|d ?c|c ?d)$/',
            'amount' => '/amount/',
            'reference' => '/\bref|check|cheque|trace/',
            'description' => '/desc|particular|detail|remark|narrat|transaction/',
        ];
        foreach (array_slice($rows, 0, 30) as $index => $row) {
            $columns = [];
            foreach ($row as $position => $cell) {
                $cell = trim((string) preg_replace('/[^a-z]+/', ' ', mb_strtolower($cell)));
                foreach ($patterns as $name => $pattern) {
                    if ($cell !== '' && preg_match($pattern, $cell) === 1) {
                        $columns[$name] ??= $position;
                        break;
                    }
                }
            }
            if (isset($columns['date']) && (isset($columns['amount']) || isset($columns['debit'], $columns['credit']))) {
                return [$index + 1, $columns];
            }
        }

        throw new RuleViolation(__('The file needs a heading row with Date, Description, and either Amount, or Withdrawal and Deposit.'), field: 'file');
    }

    /**
     * @param  list<string>  $row
     * @param  array<string, int>  $columns
     */
    private static function amount(array $row, array $columns): ?float
    {
        if (isset($columns['debit'], $columns['credit'])) {
            $amount = abs(self::number($row[$columns['credit']] ?? '')) - abs(self::number($row[$columns['debit']] ?? ''));
        } else {
            $cell = $row[$columns['amount']] ?? '';
            $amount = self::number($cell);
            $side = mb_strtoupper(trim(isset($columns['side']) ? ($row[$columns['side']] ?? '') : (preg_match('/\b(DR|CR)\b/i', $cell, $match) === 1 ? $match[1] : '')));
            if (str_starts_with($side, 'D') || str_starts_with($side, 'W')) {
                $amount = $side === 'DEPOSIT' ? abs($amount) : -abs($amount);
            } elseif (str_starts_with($side, 'C')) {
                $amount = abs($amount);
            }
        }

        return abs($amount) < 0.005 ? null : round($amount, 2);
    }

    private static function number(string $cell): float
    {
        $negative = preg_match('/^\s*\(.*\)\s*$|-/', $cell) === 1;
        $value = (float) preg_replace('/[^0-9.]/', '', $cell);

        return $negative ? -$value : $value;
    }

    /**
     * 13/12/2026 can only be day first; without such a date the month comes first, as on Philippine statements.
     *
     * @param  list<string>  $dates
     */
    private static function dayFirst(array $dates): bool
    {
        foreach ($dates as $date) {
            if (preg_match('#^(\d{1,2})[/.-]\d{1,2}[/.-]\d{2,4}#', $date, $match) === 1 && (int) $match[1] > 12) {
                return true;
            }
        }

        return false;
    }

    private static function date(string $value, bool $dayFirst): ?string
    {
        if (preg_match('#^(\d{4})[/.-](\d{1,2})[/.-](\d{1,2})#', $value, $match) === 1) {
            [$year, $month, $day] = [(int) $match[1], (int) $match[2], (int) $match[3]];
        } elseif (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{2,4})#', $value, $match) === 1) {
            [$month, $day] = $dayFirst ? [(int) $match[2], (int) $match[1]] : [(int) $match[1], (int) $match[2]];
            $year = (int) $match[3] + ((int) $match[3] < 100 ? 2000 : 0);
        } else {
            $time = preg_match('/[a-z]{3}/i', $value) === 1 && preg_match('/\d{4}|\d{2}$/', $value) === 1 ? strtotime(str_replace(['-', ','], ' ', $value)) : false;

            return $time === false ? null : date('Y-m-d', $time);
        }

        return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }
}
