<?php

namespace App\Http\Controllers\Shared\Exports;

use App\Models\User;
use App\Support\Exports\ProtectedExport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Download of a password-protected export from the "Export ready" page (legacy include/export-download.php). */
final class ExportDownloadController
{
    public function __invoke(Request $request, ProtectedExport $exports): Response
    {
        return $exports->downloadLocked(is_string($id = $request->query('id')) ? $id : '', (string) User::signedIn($request)->user_id);
    }
}
