<?php

namespace App\Http\Controllers\Hr1\Applicants;

use App\Hr1\Recruitment\ApplicationService;
use App\Support\Access;
use App\Support\Db;
use App\Support\PrivateFile;
use App\Support\Target;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Permission-checked download of private HR files (legacy public/hr1/applicants/file.php):
 *   ?application=ID   resume (&file=cover: cover letter)   recruitment.application.view on that application
 *   ?document=ID      pre-employment requirement          onboarding.document.verify
 *   ?employee_doc=ID  201-file document                   employee.sensitive.view on that employee
 */
final class FileController
{
    public function legacy(Request $request): RedirectResponse
    {
        return redirect('/hr1/applicants/file'.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function show(Request $request, ApplicationService $applications, Access $access): BinaryFileResponse
    {
        $user = $request->user();

        if (($id = $this->text($request, 'application')) !== '') {
            $application = $applications->find($id);
            abort_unless($application, 404, 'Not found.');
            abort_unless($access->can($user, 'recruitment.application.view', $applications->target($id, $application['department_id'])), 403);
            if ($this->text($request, 'file') === 'cover') {
                abort_if(empty($application['cover_letter_path']), 404, 'Not found.');

                return PrivateFile::send((string) $application['cover_letter_path'], 'Cover-letter-'.$application['reference_no']);
            }

            return PrivateFile::send((string) $application['resume_path'], 'Resume-'.$application['reference_no']);
        }

        if (($id = $this->text($request, 'document')) !== '') {
            abort_unless($access->can($user, 'onboarding.document.verify'), 403);
            $doc = Db::one('SELECT d.*, a.reference_no FROM applicant_documents d JOIN applications a ON a.application_id = d.application_id WHERE d.document_id = ?', [$id]);
            abort_unless($doc && $doc['file_path'], 404, 'Not found.');

            return PrivateFile::send((string) $doc['file_path'], $doc['doc_type'].'-'.$doc['reference_no']);
        }

        if (($id = $this->text($request, 'employee_doc')) !== '') {
            $doc = Db::one('SELECT d.*, e.department_id FROM employee_documents d JOIN employees e ON e.employee_id = d.employee_id WHERE d.doc_id = ?', [$id]);
            abort_unless($doc && str_starts_with((string) $doc['file_reference'], 'private:'), 404, 'Not found.');
            abort_unless($access->can($user, 'employee.sensitive.view', Target::of($doc)), 403);

            return PrivateFile::send(substr((string) $doc['file_reference'], 8), (string) preg_replace('/\s+/', '-', (string) $doc['doc_type']));
        }

        abort(400, 'Missing file reference.');
    }

    private function text(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : '';
    }
}
