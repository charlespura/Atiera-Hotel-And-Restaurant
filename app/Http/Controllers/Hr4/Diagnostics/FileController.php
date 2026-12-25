<?php

namespace App\Http\Controllers\Hr4\Diagnostics;

use App\Hr4\Diagnostics\Diagnostics;
use App\Models\User;
use App\Support\Access;
use App\Support\PrivateFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * HR4 Diagnostic Scheduling files (legacy public/hr4/diagnostics/file.php), served from private storage after a
 * permission check:
 *   ?id=<request>&f=referral   the referral slip PDF   (the employee, HR approvers and HR billing)
 *   ?id=<request>&f=routing    the uploaded routing slip
 *   ?sig=main | alt            a signatory's e-signature image (Clinic setup only)
 */
final class FileController
{
    use ReadsForm;

    public function legacy(Request $request): RedirectResponse
    {
        return $this->legacyRedirect($request, '/hr4/diagnostics/file');
    }

    public function show(Request $request, Diagnostics $diagnostics, Access $access): BinaryFileResponse
    {
        $user = User::signedIn($request);
        $signature = $this->text($request, 'sig');
        if ($signature !== '') {
            abort_unless($access->can($user, 'diagnostic.setup'), 403);
            $relative = $diagnostics->setting($signature === 'alt' ? 'alt_signature' : 'signatory_signature');
            abort_unless($diagnostics->signaturePath($relative) !== null, 404, 'No signature uploaded.');

            return $this->send($diagnostics, $relative, 'signature');
        }

        $row = $diagnostics->request($this->text($request, 'id'));
        abort_unless($row && $diagnostics->canView($user, $row), 404, 'File not found.');
        if ($this->text($request, 'f') === 'routing') {
            $relative = (string) $row['routing_slip_file'];
            $name = 'Routing-slip-'.$row['ref_no'];
        } else {
            $relative = (string) $row['referral_file'];
            $name = 'REF-'.$row['ref_no'];
        }
        abort_if($relative === '', 404, 'This file is not available yet.');

        return $this->send($diagnostics, $relative, $name);
    }

    /** hr_send_private_file() (the Diagnostics argument keeps the call sites unchanged). */
    private function send(Diagnostics $diagnostics, string $relative, string $downloadName): BinaryFileResponse
    {
        return PrivateFile::send($relative, $downloadName);
    }
}
