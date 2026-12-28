<?php

namespace App\Core1\Hotel;

use App\Support\Exports\ProtectedExport;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * One printed copy of a stay's bill as an A4 PDF. It is a paper for the guest, so it has no password and no
 * "Confidential" mark like the staff exports (ProtectedExport) have.
 */
final class StayBillPdf
{
    /** @param array<string, mixed> $paper what StayBill::paper() gives */
    public function make(array $paper): string
    {
        $pdf = new Mpdf([
            'mode' => 'utf-8', 'format' => 'A4', 'default_font_size' => 9.5,
            'margin_left' => 16, 'margin_right' => 16, 'margin_top' => 14, 'margin_bottom' => 20, 'margin_footer' => 9,
            'tempDir' => ProtectedExport::pdfTempDirectory(),
        ]);
        $pdf->SetTitle(__($paper['paper']).' '.$paper['stay']['res_no']);
        $pdf->SetAuthor($paper['hotel']['name']);
        $pdf->SetHTMLFooter(view('pdf.stay-bill-footer', $paper)->render());
        $pdf->WriteHTML(view('pdf.stay-bill', $paper)->render());

        return (string) $pdf->Output('', Destination::STRING_RETURN);
    }
}
