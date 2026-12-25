<?php

namespace App\Hr1\Recruitment\Careers;

use Illuminate\Support\Facades\DB;

final class CareersCatalogService
{
    /** @return array<int, array<mixed>> */
    public function openPostings(): array
    {
        return DB::table('job_postings as jp')
            ->join('job_requisitions as jr', 'jr.requisition_id', '=', 'jp.requisition_id')
            ->leftJoin('departments as d', 'd.department_id', '=', 'jr.department_id')
            ->leftJoin('contract_types as ct', 'ct.contract_type_id', '=', 'jr.contract_type_id')
            ->where('jp.status', 'Published')
            ->whereDate('jp.opens_at', '<=', now()->toDateString())
            ->where(function ($query): void {
                $query->whereNull('jp.closes_at')->orWhereDate('jp.closes_at', '>=', now()->toDateString());
            })
            ->select([
                'jp.posting_id', 'jp.title', 'jp.description', 'jp.qualifications', 'jp.screening_questions',
                'jp.location', 'jp.show_salary', 'jp.opens_at', 'jp.closes_at',
                'jr.department_id', 'jr.salary_min', 'jr.salary_max', 'jr.slots',
                'd.name as department_name', 'ct.name as contract_name',
            ])
            ->orderByDesc('jp.opens_at')
            ->get()
            ->map(static fn ($row): array => (array) $row)
            ->all();
    }

    /** @return array<string, mixed> */
    public function companyFacts(): array
    {
        $facts = ['benefits' => ['SSS, PhilHealth and Pag-IBIG contributions'], 'courses' => 0, 'departments' => 0];
        try {
            $facts['benefits'] = array_merge(DB::table('benefit_plans')->where('is_active', 1)->orderBy('name')->limit(4)->pluck('name')->all(), $facts['benefits']);
        } catch (\Throwable) {
            // Optional HR2 data may not be installed in development databases.
        }
        try {
            $facts['courses'] = (int) DB::table('courses')->where('status', 'Published')->count();
        } catch (\Throwable) {
        }
        try {
            $facts['departments'] = (int) DB::table('job_postings as jp')
                ->join('job_requisitions as jr', 'jr.requisition_id', '=', 'jp.requisition_id')
                ->where('jp.status', 'Published')->distinct()->count('jr.department_id');
        } catch (\Throwable) {
        }

        return $facts;
    }

    /**
     * @param array<mixed> $posting
     * @return list<array{q:string,type?:string,knockout?:string|null}>
     */
    public function questions(array $posting): array
    {
        $questions = json_decode((string) ($posting['screening_questions'] ?? ''), true);

        return is_array($questions)
            ? array_values(array_filter($questions, static fn ($question): bool => is_array($question) && isset($question['q']) && is_string($question['q'])))
            : [];
    }

    /**
     * @param array<string, mixed> $applicant
     * @return array<string, array<string, string>>
     */
    public function savedAnswers(array $applicant): array
    {
        $rows = json_decode((string) ($applicant['saved_answers'] ?? ''), true);
        $answers = [];
        foreach (is_array($rows) ? $rows : [] as $question => $answer) {
            if (is_string($answer) && trim($answer) !== '') {
                $answers[$this->answerKey((string) $question)] = ['q' => (string) $question, 'a' => $answer];
            }
        }

        return $answers;
    }

    public function answerKey(string $question): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $question)));
    }

    /**
     * @param array<string, mixed> $existing
     * @param array<string, string> $new
     * @return array<string, string>
     */
    public function mergeAnswers(array $existing, array $new): array
    {
        $merged = $this->savedAnswers($existing);
        foreach ($new as $question => $answer) {
            $question = mb_substr(trim((string) $question), 0, 500);
            $answer = mb_substr(trim((string) $answer), 0, 1000);
            if ($question !== '' && $answer !== '') {
                $merged[$this->answerKey($question)] = ['q' => $question, 'a' => $answer];
            }
        }
        $result = [];
        foreach (array_slice($merged, -100) as $row) {
            $result[$row['q']] = $row['a'];
        }

        return $result;
    }
}
