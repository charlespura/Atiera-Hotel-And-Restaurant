<?php

namespace App\Core1\Hotel;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Exports\ProtectedExport;
use Illuminate\Support\Str;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * The numbered slip a guest gets for one deposit or payment on their stay. It only reads the folio line, so printing it
 * records no money. The number is given at the first print; every later copy keeps it and says "Reprint".
 */
final class PaymentSlips
{
    private const KINDS = ['Payment', 'Deposit'];

    public function __construct(
        private HotelOperations $hotel,
        private HotelQueries $queries,
        private HotelDetails $details,
        private BudgetGuard $numbers,
        private AuditTrail $audit,
    ) {}

    /** Record one more printed copy of this payment's slip. @return string its print_id, for paper() */
    public function print(string $itemId, string $userId): string
    {
        $item = $this->payment($itemId);
        [$id, $slipNo, $copy] = Db::tx(function () use ($item, $userId): array {
            // The lock gives two desks printing at once different copies of one number.
            $this->hotel->lockReservation((string) $item['reservation_id']);
            $last = Db::one('SELECT slip_no, copy_no FROM hotel_payment_slips WHERE item_id = ? ORDER BY copy_no DESC LIMIT 1', [$item['item_id']]);
            $slipNo = $last === null ? $this->numbers->nextNumber('PS') : (string) $last['slip_no'];
            $copy = 1 + (int) ($last['copy_no'] ?? 0);
            $id = (string) Str::uuid();
            Db::exec('INSERT INTO hotel_payment_slips (print_id, item_id, slip_no, copy_no, printed_by, printed_at) VALUES (?, ?, ?, ?, ?, ?)',
                [$id, $item['item_id'], $slipNo, $copy, $userId, date('Y-m-d H:i:s')]);

            return [$id, $slipNo, $copy];
        });
        $this->audit->log('core1.payment_slip.print', ['slip_no' => $slipNo, 'copy' => $copy, 'amount' => -(float) $item['amount']]);

        return $id;
    }

    /**
     * Everything on one printed copy.
     *
     * @return array{slip_no: string, copy: int, printed_at: string, printed_by: string, received_by: string, kind: string, date: string, amount: float, method: string,
     *     reference: string, hotel: array{name: string, address: string, tin: string}, stay: array<string, mixed>}
     */
    public function paper(string $itemId, string $printId): array
    {
        $print = Db::one('SELECT * FROM hotel_payment_slips WHERE print_id = ? AND item_id = ?', [$printId, $itemId]) ?? throw new RuleViolation(__('This payment slip was not found.'));
        $item = $this->payment($itemId);

        return [
            'slip_no' => (string) $print['slip_no'],
            'copy' => (int) $print['copy_no'],
            'printed_at' => (string) $print['printed_at'],
            'printed_by' => $this->queries->staffName((string) $print['printed_by']),
            'received_by' => $this->queries->staffName((string) $item['created_by']),
            'kind' => (string) $item['kind'],
            'date' => (string) $item['posted_date'],
            'amount' => -(float) $item['amount'],
            'method' => (string) $item['method'],
            'reference' => (string) $item['reference_no'],
            'hotel' => $this->details->forPaper(),
            'stay' => $this->hotel->findReservation((string) $item['reservation_id']) ?? throw new RuleViolation(__('Reservation not found.')),
        ];
    }

    /**
     * The slip as a PDF of half an A4 page (A5, lying down).
     *
     * @param  array<string, mixed>  $paper  what paper() gives
     */
    public function pdf(array $paper): string
    {
        $pdf = new Mpdf([
            'mode' => 'utf-8', 'format' => 'A5-L', 'default_font_size' => 9.5,
            'margin_left' => 14, 'margin_right' => 14, 'margin_top' => 10, 'margin_bottom' => 14, 'margin_footer' => 6,
            'tempDir' => ProtectedExport::pdfTempDirectory(),
        ]);
        $pdf->SetTitle(__('Payment slip').' '.$paper['slip_no']);
        $pdf->SetAuthor($paper['hotel']['name']);
        $pdf->SetHTMLFooter(view('pdf.payment-slip-footer', $paper)->render());
        $pdf->WriteHTML(view('pdf.payment-slip', $paper)->render());

        return (string) $pdf->Output('', Destination::STRING_RETURN);
    }

    /** @return array<string, mixed> */
    private function payment(string $itemId): array
    {
        $item = Db::one('SELECT * FROM hotel_folio_items WHERE item_id = ?', [$itemId]);
        if ($item === null || ! in_array($item['kind'], self::KINDS, true)) {
            throw new RuleViolation(__('A slip is printed for a deposit or a payment. Choose one on the bill.'));
        }

        return $item;
    }
}
