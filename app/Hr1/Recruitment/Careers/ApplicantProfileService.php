<?php

namespace App\Hr1\Recruitment\Careers;

use Illuminate\Support\Facades\DB;

/** The applicant's saved profile on the careers site: contact details, saved resume and cover letter, and saved screening answers. */
final class ApplicantProfileService
{
    /** @param array<string, mixed> $details phone, dob, gender and address, already checked */
    public function saveDetails(string $applicantId, array $details): void
    {
        DB::table('applicants')->where('applicant_id', $applicantId)->update($details);
    }

    /** The stored path of the saved resume or cover letter file, or null. */
    public function filePath(string $applicantId, string $column): ?string
    {
        $path = DB::table('applicants')->where('applicant_id', $applicantId)->value($this->fileColumn($column).'_path');

        return is_string($path) ? $path : null;
    }

    /** Saves a new resume or cover letter file on the profile, or clears it when the path is null. */
    public function setFile(string $applicantId, string $column, ?string $path, ?string $name): void
    {
        $column = $this->fileColumn($column);
        $values = [$column.'_path' => $path, $column.'_name' => $name];
        if ($column === 'resume') {
            $values['resume_updated_at'] = $path === null ? null : now();
        }
        DB::table('applicants')->where('applicant_id', $applicantId)->update($values);
    }

    public function saveCoverText(string $applicantId, ?string $text): void
    {
        DB::table('applicants')->where('applicant_id', $applicantId)->update(['cover_letter_text' => $text]);
    }

    /** @param array<string, mixed> $answers saved answers keyed by question; an empty list is stored as none unless $keepEmpty */
    public function saveAnswers(string $applicantId, array $answers, bool $keepEmpty = false): void
    {
        DB::table('applicants')->where('applicant_id', $applicantId)->update([
            'saved_answers' => $answers || $keepEmpty ? json_encode($answers, JSON_UNESCAPED_UNICODE) : null]);
    }

    private function fileColumn(string $column): string
    {
        return $column === 'resume' ? 'resume' : 'cover_letter';
    }
}
