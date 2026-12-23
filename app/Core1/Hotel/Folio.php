<?php

namespace App\Core1\Hotel;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\JournalPoster;
use App\Support\Db;
use App\Support\Settings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Guest folio entries and their matching FIN journal postings. */
final class Folio
{
    private const CHARGE_ACCOUNTS = [
        'Restaurant' => '4100',
        'Minibar' => '4110',
        'Transport' => '4300',
        'Laundry' => '4300',
        'Other' => '4300',
    ];

    public function __construct(
        private JournalPoster $journals,
        private Settings $settings,
    ) {}

    public function balance(string $reservationId): float
    {
        return JournalPoster::round(Db::val('SELECT COALESCE(SUM(amount), 0) FROM hotel_folio_items WHERE reservation_id = ?', [$reservationId]));
    }

    public function department(): ?string
    {
        $departmentId = trim((string) $this->settings->get('hotel_department_id', ''));

        return $departmentId !== '' ? $departmentId : null;
    }

    /**
     * Folio options for a line typed in by staff (payment, deposit, charge, discount). The form sends a one-time key,
     * stored as the line's source id, so the same form sent twice (a double click, a resent request) is recorded once.
     * With no key, post() falls back to a fresh id, as before.
     *
     * @return array<string, string>
     */
    public static function formKey(?string $key): array
    {
        return $key !== null && $key !== '' ? ['source' => 'manual', 'source_id' => $key] : [];
    }

    /** True when a line from this form key is already on the folio (the form was sent twice). */
    public function hasFormKey(string $reservationId, ?string $key): bool
    {
        return $key !== null && $key !== '' && (bool) Db::val(
            "SELECT 1 FROM hotel_folio_items WHERE reservation_id = ? AND source = 'manual' AND source_id = ?",
            [$reservationId, $key],
        );
    }

    /**
     * Add one folio line and its journal entry. Charges are positive and payments negative. A date in a month FIN has
     * closed stays on the folio, and the journal entry goes to the first open day.
     *
     * @param  array<string, mixed>  $reservation
     * @param  array<string, mixed>  $options
     * @return string Folio item id
     */
    public function post(array $reservation, string $kind, string $description, float $amount, array $options = []): string
    {
        $source = (string) ($options['source'] ?? 'manual');
        $sourceId = (string) ($options['source_id'] ?? Str::uuid());
        $existing = Db::val(
            'SELECT item_id FROM hotel_folio_items WHERE reservation_id = ? AND source = ? AND source_id = ?',
            [$reservation['reservation_id'], $source, $sourceId],
        );
        if ($existing) {
            return (string) $existing;
        }

        $amount = JournalPoster::round($amount);
        $date = (string) ($options['date'] ?? date('Y-m-d'));
        $memo = (string) $reservation['res_no'].' · '.(string) ($reservation['guest_name'] ?? '');
        $departmentId = $options['department_id'] ?? $this->department();
        $cashAccount = (string) ($options['cash_account'] ?? '1000');

        $lines = match ($kind) {
            'Payment', 'Deposit' => $this->paymentLines($kind, $amount, $cashAccount, $options, $memo),
            'Refund' => [
                JournalPoster::debit((string) ($options['from_account'] ?? '1100'), $amount, null, $memo),
                JournalPoster::credit($cashAccount, $amount, null, 'Refund'),
            ],
            'City ledger' => [
                JournalPoster::debit('1110', -$amount, null, (string) ($options['customer_name'] ?? '')),
                JournalPoster::credit('1100', -$amount, null, $memo),
            ],
            default => $this->chargeLines($kind, $description, $amount, $departmentId, $memo, $options),
        };

        return Db::tx(function () use ($reservation, $kind, $description, $amount, $options, $source, $sourceId, $date, $lines): string {
            $existing = Db::val(
                'SELECT item_id FROM hotel_folio_items WHERE reservation_id = ? AND source = ? AND source_id = ?',
                [$reservation['reservation_id'], $source, $sourceId],
            );
            if ($existing) {
                return (string) $existing;
            }

            $itemId = (string) Str::uuid();
            $entryId = $this->journals->post(
                'Folio',
                $itemId,
                $date,
                (string) $reservation['res_no'].': '.$description,
                $lines,
                'Posted',
                Auth::id(),
                late: true,
            );
            $benefit = array_intersect_key((array) ($options['benefit'] ?? []), array_flip(['benefit_of', 'benefit_net', 'benefit_vat', 'benefit_discount']));
            Db::exec(
                'INSERT INTO hotel_folio_items (item_id, reservation_id, posted_date, kind, description, amount, method, reference_no, source, source_id, entry_id, created_by, requested_by, approved_by'
                    .implode('', array_map(static fn (string $column): string => ', '.$column, array_keys($benefit))).')
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?'.str_repeat(', ?', count($benefit)).')',
                [
                    $itemId,
                    $reservation['reservation_id'],
                    $date,
                    $kind,
                    mb_substr($description, 0, 255),
                    $amount,
                    $options['method'] ?? null,
                    mb_substr((string) ($options['reference'] ?? ''), 0, 64) ?: null,
                    $source,
                    $sourceId,
                    $entryId,
                    Auth::id(),
                    $options['requested_by'] ?? null,
                    $options['approved_by'] ?? null,
                    ...array_values($benefit),
                ],
            );

            return $itemId;
        });
    }

    /**
     * @param  array<string, mixed>  $options
     * @return list<array{account: string, debit: float, credit: float, department_id: ?string, memo: ?string}>
     */
    private function paymentLines(string $kind, float $amount, string $cashAccount, array $options, string $memo): array
    {
        if (! Db::val('SELECT 1 FROM fin_accounts WHERE account_code = ? AND is_cash = 1 AND is_active = 1', [$cashAccount])) {
            throw new RuleViolation(__('Choose the cash or bank account the money went into.'));
        }

        return [
            JournalPoster::debit($cashAccount, -$amount, null, (string) ($options['method'] ?? 'Cash').' '.(string) ($options['reference'] ?? '')),
            JournalPoster::credit($kind === 'Deposit' ? '2300' : '1100', -$amount, null, $memo),
        ];
    }

    /**
     * A charge's revenue parts are [account, amount, department], VAT included; a fourth value false means the part has
     * no VAT in it (an exempt sale, or a senior/PWD discount).
     *
     * @param  array<string, mixed>  $options
     * @return list<array{account: string, debit: float, credit: float, department_id: ?string, memo: ?string}>
     */
    private function chargeLines(string $kind, string $description, float $amount, ?string $departmentId, string $memo, array $options): array
    {
        $parts = $options['revenue'] ?? [[
            $options['account'] ?? (($kind === 'Room' || $kind === 'Discount') ? '4000' : (self::CHARGE_ACCOUNTS[$kind] ?? '4300')),
            $amount,
            $departmentId,
        ]];
        $lines = [JournalPoster::debit('1100', $amount, null, $memo)];
        foreach ($parts as $part) {
            [$account, $inclusive, $department] = $part;
            [$net, $vat] = ($part[3] ?? true) ? $this->vatSplit((float) $inclusive) : [(float) $inclusive, 0.0];
            $lines[] = JournalPoster::credit((string) $account, $net, $department, $description);
            $lines[] = JournalPoster::credit('2200', $vat, null, 'Output VAT');
        }

        return $lines;
    }

    /** @return array{0: float, 1: float} */
    private function vatSplit(float $inclusive): array
    {
        $rate = $this->settings->get('vat_rate', 0.12);
        $rate = is_numeric($rate) ? (float) $rate : 0.12;
        $net = JournalPoster::round($inclusive / (1 + $rate));

        return [$net, JournalPoster::round($inclusive - $net)];
    }
}
