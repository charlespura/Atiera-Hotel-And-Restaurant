<?php

namespace App\Hr1\Recruitment\Careers;

use App\Support\FieldCrypto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/** An applicant's own applications on the careers site: applying, following progress, answering an offer and sending requirements. */
final class ApplicantApplications
{
    public function __construct(private ApplicationNumbers $numbers) {}

    /** @return array<int, mixed> */
    public function appliedPostingIds(string $applicantId): array
    {
        return DB::table('applications')->where('applicant_id', $applicantId)->pluck('posting_id')->all();
    }

    public function hasApplied(string $postingId, string $applicantId): bool
    {
        return DB::table('applications')->where('posting_id', $postingId)->where('applicant_id', $applicantId)->exists();
    }

    /**
     * Saves the application with its first history line and returns its reference number.
     *
     * @param  array<string, mixed>  $values  application columns: resume_path, cover_letter, cover_letter_path and answers
     * @param  array<string, mixed>|null  $details  applicant details to save with it, or null to leave them
     *
     * @throws \DomainException when the applicant already applied for this job
     */
    public function submit(string $applicationId, string $postingId, string $applicantId, array $values, string $note, ?array $details): string
    {
        $reference = '';
        DB::transaction(function () use ($applicationId, $postingId, $applicantId, $values, $note, $details, &$reference): void {
            if (DB::table('applications')->where('posting_id', $postingId)->where('applicant_id', $applicantId)->lockForUpdate()->exists()) {
                throw new \DomainException('You already applied for this job.');
            }
            $reference = $this->numbers->next();
            if ($details !== null) {
                DB::table('applicants')->where('applicant_id', $applicantId)->update($details);
            }
            DB::table('applications')->insert(['application_id' => $applicationId, 'reference_no' => $reference, 'posting_id' => $postingId, 'applicant_id' => $applicantId]
                + $values + ['stage' => 'New', 'created_at' => now(), 'updated_at' => now()]);
            $this->history($applicationId, null, 'New', $note);
        });

        return $reference;
    }

    /** @return array<int, array<string, mixed>> */
    public function listFor(string $applicantId): array
    {
        return DB::table('applications as a')->join('job_postings as jp', 'jp.posting_id', '=', 'a.posting_id')
            ->join('job_requisitions as jr', 'jr.requisition_id', '=', 'jp.requisition_id')->leftJoin('departments as d', 'd.department_id', '=', 'jr.department_id')
            ->where('a.applicant_id', $applicantId)->select(['a.application_id', 'a.reference_no', 'a.stage', 'a.created_at', 'jp.title', 'jr.department_id', 'd.name as department_name'])
            ->orderByDesc('a.created_at')->get()->map(static fn ($r): array => (array) $r)->values()->all();
    }

    /** @return array{history: array<int, array<string, mixed>>, interviews: array<int, array<string, mixed>>, offer: array<string, mixed>|null, documents: array<int, array<string, mixed>>} */
    public function detail(string $applicationId, FieldCrypto $crypto): array
    {
        $offer = DB::table('job_offers as o')->leftJoin('positions as p', 'p.position_id', '=', 'o.position_id')
            ->leftJoin('contract_types as c', 'c.contract_type_id', '=', 'o.contract_type_id')->where('o.application_id', $applicationId)
            ->whereIn('o.status', ['Sent', 'Accepted', 'Declined', 'Expired'])->orderByDesc('o.created_at')->select(['o.*', 'p.title as position_title', 'c.name as contract_name'])->first();
        $docs = DB::table('applicant_documents')->where('application_id', $applicationId)->get()->map(function ($r) use ($crypto): array {
            $d = (array) $r;
            $d['id_number'] = $crypto->decrypt($d['id_number'] ?? null);

            return $d;
        })->values()->all();

        return ['history' => DB::table('application_stage_history')->where('application_id', $applicationId)->orderBy('changed_at')->get()->map(static fn ($r): array => (array) $r)->values()->all(),
            'interviews' => DB::table('interviews')->where('application_id', $applicationId)->where('status', '<>', 'Cancelled')->orderBy('scheduled_at')->get()->map(static fn ($r): array => (array) $r)->values()->all(),
            'offer' => $offer ? (array) $offer : null, 'documents' => $docs];
    }

    /** The applicant's own application with its job title and department, or null when it isn't theirs. */
    public function findOwned(string $applicationId, string $applicantId): ?stdClass
    {
        return DB::table('applications as a')->join('job_postings as jp', 'jp.posting_id', '=', 'a.posting_id')
            ->join('job_requisitions as jr', 'jr.requisition_id', '=', 'jp.requisition_id')->where('a.application_id', $applicationId)->where('a.applicant_id', $applicantId)
            ->select(['a.*', 'jp.title', 'jr.department_id'])->first();
    }

    public function withdraw(string $applicationId, string $fromStage): void
    {
        DB::transaction(function () use ($applicationId, $fromStage): void {
            DB::table('applications')->where('application_id', $applicationId)->update(['stage' => 'Withdrawn', 'updated_at' => now()]);
            $this->history($applicationId, $fromStage, 'Withdrawn', 'Withdrawn by applicant');
            DB::table('job_offers')->where('application_id', $applicationId)->whereIn('status', ['Pending Approval', 'Approved', 'Sent'])->update(['status' => 'Withdrawn']);
        });
    }

    /** The latest offer the applicant can see, or null. */
    public function latestOffer(string $applicationId): ?stdClass
    {
        return DB::table('job_offers')->where('application_id', $applicationId)->whereIn('status', ['Sent', 'Accepted', 'Declined', 'Expired'])->orderByDesc('created_at')->first();
    }

    public function expireOffer(string $offerId): void
    {
        DB::table('job_offers')->where('offer_id', $offerId)->update(['status' => 'Expired']);
    }

    /**
     * Records the applicant's answer. Accepting opens the pre-employment requirements; declining withdraws the application.
     *
     * @param  list<string>  $documentTypes
     */
    public function respondToOffer(string $offerId, string $applicationId, bool $accept, array $documentTypes): void
    {
        DB::transaction(function () use ($offerId, $applicationId, $accept, $documentTypes): void {
            DB::table('job_offers')->where('offer_id', $offerId)->update(['status' => $accept ? 'Accepted' : 'Declined', 'responded_at' => now()]);
            if ($accept) {
                foreach ($documentTypes as $type) {
                    DB::table('applicant_documents')->insertOrIgnore(['document_id' => (string) Str::uuid(), 'application_id' => $applicationId, 'doc_type' => $type, 'status' => 'Pending']);
                }
                $this->history($applicationId, 'Offer', 'Offer', 'Offer accepted by applicant');
            } else {
                DB::table('applications')->where('application_id', $applicationId)->update(['stage' => 'Withdrawn', 'updated_at' => now()]);
                $this->history($applicationId, 'Offer', 'Withdrawn', 'Offer declined by applicant');
            }
        });
    }

    public function requirement(string $applicationId, string $type): ?stdClass
    {
        return DB::table('applicant_documents')->where('application_id', $applicationId)->where('doc_type', $type)->first();
    }

    public function submitRequirement(string $documentId, string $path, ?string $idNumber): void
    {
        DB::table('applicant_documents')->where('document_id', $documentId)->update(['file_path' => $path, 'id_number' => $idNumber, 'status' => 'Submitted', 'remarks' => null, 'updated_at' => now()]);
    }

    /** The applicant's own application row, for opening its files, or null. */
    public function ownedApplication(string $applicationId, ?string $applicantId): ?stdClass
    {
        return DB::table('applications')->where('application_id', $applicationId)->where('applicant_id', $applicantId)->first();
    }

    /** A requirement on one of the applicant's own applications, for opening its file, or null. */
    public function ownedRequirement(string $documentId, ?string $applicantId): ?stdClass
    {
        return DB::table('applicant_documents as d')->join('applications as a', 'a.application_id', '=', 'd.application_id')
            ->where('d.document_id', $documentId)->where('a.applicant_id', $applicantId)->first();
    }

    private function history(string $applicationId, ?string $from, string $to, string $note): void
    {
        DB::table('application_stage_history')->insert(['id' => (string) Str::uuid(), 'application_id' => $applicationId, 'from_stage' => $from, 'to_stage' => $to,
            'note' => $note, 'changed_by' => null, 'changed_at' => now()]);
    }
}
