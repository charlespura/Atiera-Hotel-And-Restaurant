<?php

namespace App\Http\Controllers\Careers;

use App\Http\Controllers\Controller;
use App\Models\Applicant;
use App\Hr1\Recruitment\Careers\ApplicantFiles;
use App\Hr1\Recruitment\Careers\ApplicantSessionService;
use App\Hr1\Recruitment\Careers\CareersCatalogService;
use App\Support\FieldCrypto;
use App\Support\Notifications\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class CareersController extends Controller
{
    private const DOCS = [
        'NBI' => 'NBI clearance', 'SSS' => 'SSS number / E-1 form',
        'PhilHealth' => 'PhilHealth number / MDR', 'PagIBIG' => 'Pag-IBIG MID number',
        'TIN' => 'TIN (BIR Form 1902 or ID)', 'BirthCertificate' => 'PSA birth certificate',
        'Medical' => 'Medical certificate', 'Photo' => '2x2 ID photo',
    ];

    public function index(Request $request, CareersCatalogService $catalog): Response
    {
        $all = $catalog->openPostings();
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        $dept = (string) $request->query('dept', '');
        $type = (string) $request->query('type', '');
        $sort = $request->query('sort') === 'closing' ? 'closing' : 'newest';
        $jobs = array_values(array_filter($all, static function (array $j) use ($q, $dept, $type): bool {
            if ($dept !== '' && (string) $j['department_id'] !== $dept) {
                return false;
            }
            if ($type !== '' && (string) ($j['contract_name'] ?? '') !== $type) {
                return false;
            }
            if ($q !== '') {
                $hay = mb_strtolower(implode(' ', [$j['title'], $j['description'], $j['qualifications'], $j['department_name'] ?? '', $j['location'] ?? '']));
                foreach (preg_split('/\s+/', mb_strtolower($q)) ?: [] as $word) {
                    if ($word !== '' && ! str_contains($hay, $word)) {
                        return false;
                    }
                }
            }

            return true;
        }));
        usort($jobs, static fn (array $a, array $b): int => $sort === 'closing'
            ? strcmp($a['closes_at'] ?? '9999-12-31', $b['closes_at'] ?? '9999-12-31')
            : strcmp((string) $b['opens_at'], (string) $a['opens_at']));
        $app = auth('applicant')->user();
        $applied = $app ? DB::table('applications')->where('applicant_id', $app->applicant_id)->pluck('posting_id')->all() : [];
        $quickApplyIds = [];
        if ($app && $app->resume_path) {
            $saved = $catalog->savedAnswers($app->toArray());
            foreach ($all as $job) {
                $ready = true;
                foreach ($catalog->questions($job) as $question) {
                    if (trim((string) ($saved[$catalog->answerKey($question['q'])]['a'] ?? '')) === '') {
                        $ready = false;
                        break;
                    }
                }
                if ($ready) {
                    $quickApplyIds[] = $job['posting_id'];
                }
            }
        }
        $id = (string) $request->query('id', '');
        $selected = collect($all)->firstWhere('posting_id', $id);
        if (! $selected && $id === '') {
            $selected = $jobs[0] ?? null;
        }
        $departments = collect($all)->mapWithKeys(static fn (array $j): array => [(string) $j['department_id'] => (string) ($j['department_name'] ?? '')])->filter()->sort()->all();
        $types = collect($all)->pluck('contract_name')->filter()->unique()->sort()->values()->all();

        return Inertia::render('careers/index', ['jobs' => $jobs, 'selected' => $selected, 'filters' => ['query' => $q, 'department' => $dept, 'type' => $type, 'sort' => $sort],
            'departments' => $departments, 'types' => $types, 'appliedPostingIds' => array_map('strval', $applied), 'quickApplyPostingIds' => $quickApplyIds, 'applicant' => $this->publicApplicant($app), 'facts' => $catalog->companyFacts()]);
    }

    public function account(Request $request, ApplicantSessionService $sessions): Response|RedirectResponse|JsonResponse
    {
        $action = (string) $request->query('action', '');
        if ($action === 'keepalive') {
            return response()->json(['signedIn' => auth('applicant')->check()], 200, ['Cache-Control' => 'no-store']);
        }
        if ($action === 'verify') {
            $row = DB::table('applicants')->where('verify_token_hash', hash('sha256', (string) $request->query('token', '')))->where('verify_expires_at', '>', now())->first();
            if (! $row) {
                return redirect('/careers/account')->with('danger', 'This verification link is invalid or expired. Sign in to get a new one.');
            }
            DB::table('applicants')->where('applicant_id', $row->applicant_id)->update(['email_verified_at' => now(), 'verify_token_hash' => null, 'verify_expires_at' => null]);
            $sessions->start($request, Applicant::query()->findOrFail($row->applicant_id));

            return redirect('/careers')->with('success', 'Email verified. You can now apply for jobs.');
        }
        $app = auth('applicant')->user();
        if ($app && $app->email_verified_at && ! in_array($action, ['verify-pending', 'reset'], true)) {
            return redirect($this->safeNext((string) $request->query('next', '/careers')));
        }
        $token = (string) $request->query('token', '');
        $valid = $action === 'reset' && $token !== '' && DB::table('applicants')->where('reset_token_hash', hash('sha256', $token))->where('reset_expires_at', '>', now())->exists();

        return Inertia::render('careers/account', ['action' => $action, 'tab' => $request->query('tab') === 'register' ? 'register' : 'login',
            'next' => $this->safeNext((string) $request->query('next', '/careers')), 'resetToken' => $valid ? $token : null,
            'devMailLink' => app()->isLocal() ? $request->session()->get('careers.dev_mail_link') : null,
            'applicant' => $this->publicApplicant(auth('applicant')->user())]);
    }

    public function accountAction(Request $request, ApplicantSessionService $sessions): RedirectResponse|JsonResponse
    {
        $action = (string) $request->input('action', '');
        $next = $this->safeNext((string) $request->input('next', '/careers'));
        if ($action === 'register') {
            $this->limit($request, 'register', 5);
            $d = $request->validate(['first_name' => ['required', 'string', 'max:64'], 'middle_name' => ['nullable', 'string', 'max:64'],
                'last_name' => ['required', 'string', 'max:64'], 'email' => ['required', 'email', 'max:254'], 'phone' => ['nullable', 'string', 'max:32'],
                'password' => ['required', 'string', 'min:8', 'same:password_confirm'], 'password_confirm' => ['required', 'string'], 'consent' => ['accepted']]);
            $email = mb_strtolower(trim($d['email']));
            if (DB::table('applicants')->where('email', $email)->exists()) {
                return back()->withInput($request->except(['password', 'password_confirm']))->with('danger', 'An account with this email already exists. Sign in instead.');
            }
            $id = (string) Str::uuid();
            DB::table('applicants')->insert(['applicant_id' => $id, 'email' => $email, 'password_hash' => Hash::make($d['password']),
                'first_name' => trim($d['first_name']), 'middle_name' => trim((string) ($d['middle_name'] ?? '')) ?: null, 'last_name' => trim($d['last_name']),
                'phone' => trim((string) ($d['phone'] ?? '')) ?: null, 'consent_accepted_at' => now(), 'created_at' => now()]);
            $app = Applicant::query()->findOrFail($id);
            $this->sendVerification($app);
            $sessions->start($request, $app);

            return redirect('/careers/account?action=verify-pending')->with('success', 'Account created. Check your email for the verification link.');
        }
        if ($action === 'login') {
            $this->limit($request, 'login', 8);
            $request->validate(['email' => ['required', 'email', 'max:254'], 'password' => ['required', 'string']]);
            $app = Applicant::query()->where('email', mb_strtolower(trim((string) $request->input('email'))))->first();
            if (! $app || ! Hash::check((string) $request->input('password'), $app->password_hash)) {
                return redirect('/careers/account?next='.rawurlencode($next))->with('danger', 'Email or password is incorrect.');
            }
            $sessions->start($request, $app);

            return $app->email_verified_at ? redirect($next) : redirect('/careers/account?action=verify-pending')->with('warning', 'Please verify your email address first.');
        }
        if ($action === 'resend') {
            $this->limit($request, 'resend', 3);
            $app = auth('applicant')->user();
            if ($app && ! $app->email_verified_at) {
                $this->sendVerification($app);

                return redirect('/careers/account?action=verify-pending')->with('success', 'A new verification link was sent.');
            }

            return redirect('/careers/account?action=verify-pending');
        }
        if ($action === 'forgot') {
            $this->limit($request, 'forgot', 3);
            $request->validate(['email' => ['required', 'email', 'max:254']]);
            $app = Applicant::query()->where('email', mb_strtolower(trim((string) $request->input('email'))))->first();
            if ($app) {
                $token = bin2hex(random_bytes(32));
                DB::table('applicants')->where('applicant_id', $app->applicant_id)->update(['reset_token_hash' => hash('sha256', $token), 'reset_expires_at' => now()->addHour()]);
                $url = url('/careers/account?action=reset&token='.$token);
                $this->sendApplicantMail($app->email, 'Reset your ATIERA Careers password', '<p>Hi '.e($app->first_name).', use this link within one hour.</p><p><a href="'.e($url).'">Choose a new password</a></p>', $url);
            }

            return redirect('/careers/account')->with('success', 'If an account uses that email, we sent a link to reset the password. It works for 1 hour.');
        }
        if ($action === 'reset') {
            $d = $request->validate(['token' => ['required', 'string', 'size:64'], 'password' => ['required', 'string', 'min:8', 'same:password_confirm'], 'password_confirm' => ['required', 'string']]);
            $row = DB::table('applicants')->where('reset_token_hash', hash('sha256', $d['token']))->where('reset_expires_at', '>', now())->first();
            if (! $row) {
                return redirect('/careers/account?action=forgot')->with('danger', 'This reset link is invalid or expired. Ask for a new one.');
            }
            DB::table('applicants')->where('applicant_id', $row->applicant_id)->update(['password_hash' => Hash::make($d['password']), 'reset_token_hash' => null, 'reset_expires_at' => null, 'email_verified_at' => $row->email_verified_at ?: now()]);
            $sessions->start($request, Applicant::query()->findOrFail($row->applicant_id));

            return redirect('/careers/my-applications')->with('success', 'Your password was changed and you are signed in.');
        }
        if ($action === 'logout') {
            $sessions->end($request);

            return redirect('/careers')->with('info', 'You are signed out.');
        }
        if ($action === 'keepalive') {
            return response()->json(['signedIn' => auth('applicant')->check()], 200, ['Cache-Control' => 'no-store']);
        }

        return back()->with('danger', 'That account action is not available.');
    }

    public function apply(Request $request, CareersCatalogService $catalog, ApplicantFiles $files, Notifier $notifier): Response|RedirectResponse
    {
        $postingId = (string) ($request->query('posting') ?? $request->query('id') ?? $request->input('posting_id') ?? $request->input('posting') ?? '');
        $posting = collect($catalog->openPostings())->firstWhere('posting_id', $postingId);
        if (! $posting) {
            return redirect('/careers')->with('warning', 'That job is no longer open.');
        }
        $app = auth('applicant')->user();
        if (! $app) {
            return redirect('/careers/account?next='.rawurlencode('/careers/apply?posting='.$postingId));
        }
        if (! $app->email_verified_at) {
            return redirect('/careers/account?action=verify-pending');
        }
        if (DB::table('applications')->where('posting_id', $postingId)->where('applicant_id', $app->applicant_id)->exists()) {
            return redirect('/careers/my-applications')->with('info', 'You already applied for this job.');
        }
        $questions = $catalog->questions($posting);
        if (! $request->isMethod('post')) {
            $saved = $catalog->savedAnswers($app->toArray());
            $prefill = [];
            foreach ($questions as $question) {
                $prefill[$question['q']] = $saved[$catalog->answerKey($question['q'])]['a'] ?? '';
            }

            return Inertia::render('careers/apply', ['posting' => $posting, 'questions' => $questions, 'applicant' => $this->publicApplicant($app),
                'savedAnswers' => $prefill, 'hasSavedResume' => (bool) $app->resume_path, 'hasSavedCover' => (bool) $app->cover_letter_path,
                'savedResumeName' => $app->resume_name, 'savedCoverName' => $app->cover_letter_name, 'savedCoverText' => $app->cover_letter_text]);
        }
        $this->limit($request, 'apply', 10, 3600);
        $quick = $request->boolean('quick');
        $remember = ! $quick && $request->boolean('remember');
        if (! $quick) {
            $request->validate(['phone' => ['nullable', 'string', 'max:32'], 'dob' => ['nullable', 'date', 'before_or_equal:today'], 'gender' => ['nullable', 'in:Male,Female,Prefer not to say'], 'address' => ['nullable', 'string', 'max:500'], 'cover_letter' => ['nullable', 'string', 'max:5000']]);
        }
        $input = $request->input('answers', []);
        if (! is_array($input)) {
            $input = [];
        }
        $known = $catalog->savedAnswers($app->toArray());
        $answers = [];
        $flags = [];
        foreach ($questions as $question) {
            $answer = trim((string) ($quick
                ? ($known[$catalog->answerKey($question['q'])]['a'] ?? '')
                : ($input[$question['q']] ?? '')));
            if ($answer === '') {
                return back()->withInput()->with('danger', 'Please answer every screening question.');
            }
            $answers[$question['q']] = mb_substr($answer, 0, 1000);
            if (! empty($question['knockout']) && strcasecmp($answer, (string) $question['knockout']) !== 0) {
                $flags[] = $question['q'];
            }
        }
        $new = [];
        $resume = null;
        $cover = null;
        $resumeName = null;
        $coverName = null;
        $coverText = '';
        $uploadedResume = $uploadedCover = null;
        try {
            if (($quick || $request->input('resume_source') === 'saved') && $app->resume_path) {
                $resume = $files->copy($app->resume_path, 'resumes');
                $resumeName = $app->resume_name;
            } elseif (! $quick && $request->file('resume')) {
                $resume = $files->store($request->file('resume'), 'resumes');
                $resumeName = $files->displayName($request->file('resume'));
                $uploadedResume = [$resume, $resumeName];
            } else {
                return back()->withInput()->with('danger', 'Upload a resume or choose your saved resume.');
            }
            $new[] = $resume;
            $coverText = mb_substr(trim((string) ($quick ? $app->cover_letter_text : $request->input('cover_letter', ''))), 0, 5000);
            $source = $quick ? ($app->cover_letter_path ? 'saved' : 'none') : (string) $request->input('cover_source', 'none');
            if ($source === 'saved' && $app->cover_letter_path) {
                $cover = $files->copy($app->cover_letter_path, 'coverletters');
                $coverName = $app->cover_letter_name;
                $new[] = $cover;
            } elseif ($source === 'new' && $request->file('cover_file')) {
                $cover = $files->store($request->file('cover_file'), 'coverletters');
                $coverName = $files->displayName($request->file('cover_file'));
                $uploadedCover = [$cover, $coverName];
                $new[] = $cover;
            } elseif ($source === 'new') {
                foreach ($new as $path) {
                    $files->delete($path);
                }

                return back()->withInput()->with('danger', 'Choose a cover letter file or select no file.');
            }
        } catch (\Throwable $e) {
            foreach ($new as $path) {
                $files->delete($path);
            }throw $e;
        }
        $applicationId = (string) Str::uuid();
        $reference = null;
        try {
            DB::transaction(function () use ($app, $postingId, $applicationId, &$reference, $request, $resume, $cover, $coverText, $answers, $flags, $quick): void {
                if (DB::table('applications')->where('posting_id', $postingId)->where('applicant_id', $app->applicant_id)->lockForUpdate()->exists()) {
                    throw new \DomainException('You already applied for this job.');
                }
                $year = now()->format('Y');
                $number = DB::table('applications')->where('reference_no', 'like', 'APP-'.$year.'-%')->count();
                do {
                    $number++;
                    $reference = sprintf('APP-%s-%05d', $year, $number);
                } while (DB::table('applications')->where('reference_no', $reference)->exists());
                if (! $quick) {
                    DB::table('applicants')->where('applicant_id', $app->applicant_id)->update([
                        'dob' => $request->input('dob') ?: null, 'gender' => in_array($request->input('gender'), ['Male', 'Female', 'Prefer not to say'], true) ? $request->input('gender') : null,
                        'address' => mb_substr(trim((string) $request->input('address', '')), 0, 500) ?: null,
                        'phone' => mb_substr(trim((string) $request->input('phone', '')), 0, 32) ?: $app->phone]);
                }
                DB::table('applications')->insert(['application_id' => $applicationId, 'reference_no' => $reference, 'posting_id' => $postingId, 'applicant_id' => $app->applicant_id,
                    'resume_path' => $resume, 'cover_letter' => $coverText ?: null, 'cover_letter_path' => $cover, 'answers' => json_encode(['answers' => $answers, 'knockout_flags' => $flags], JSON_UNESCAPED_UNICODE),
                    'stage' => 'New', 'created_at' => now(), 'updated_at' => now()]);
                DB::table('application_stage_history')->insert(['id' => (string) Str::uuid(), 'application_id' => $applicationId, 'from_stage' => null, 'to_stage' => 'New',
                    'note' => ($flags ? 'Knock-out answer on: '.implode('; ', $flags) : 'Applied online').($quick ? ' (Quick apply)' : ''), 'changed_by' => null, 'changed_at' => now()]);
            });
        } catch (\Throwable $e) {
            foreach ($new as $path) {
                $files->delete($path);
            }if ($e instanceof \DomainException) {
                return redirect('/careers/my-applications')->with('info', $e->getMessage());
            }throw $e;
        }
        if ($remember) {
            try {
                $saved = $catalog->mergeAnswers($app->toArray(), $answers);
                DB::table('applicants')->where('applicant_id', $app->applicant_id)->update(['saved_answers' => json_encode($saved, JSON_UNESCAPED_UNICODE)]);
                foreach (['resume' => $uploadedResume, 'cover_letter' => $uploadedCover] as $column => $upload) {
                    if ($upload === null) {
                        continue;
                    }
                    [$path, $name] = $upload;
                    $copy = $files->copy($path, 'applicantprofile');
                    $old = DB::table('applicants')->where('applicant_id', $app->applicant_id)->value($column.'_path');
                    $v = [$column.'_path' => $copy, $column.'_name' => $name];
                    if ($column === 'resume') {
                        $v['resume_updated_at'] = now();
                    }
                    DB::table('applicants')->where('applicant_id', $app->applicant_id)->update($v);
                    $files->delete(is_string($old) ? $old : null);
                }
                if ($coverText !== '') {
                    DB::table('applicants')->where('applicant_id', $app->applicant_id)->update(['cover_letter_text' => $coverText]);
                }
            } catch (\Throwable $e) {
                Log::warning('Careers profile could not be refreshed after application submission.', ['exception' => $e]);
            }
        }
        $notifier->permission('recruitment.application.move', (string) $posting['department_id'], 'applications', $applicationId, 'New job application',
            $app->first_name.' '.$app->last_name.' applied for '.$posting['title'].' ('.$reference.').');

        return redirect('/careers/my-applications?id='.$applicationId)->with('success', 'Application sent. Your reference number is '.$reference.'.');
    }

    public function myApplications(Request $request, FieldCrypto $crypto): Response|RedirectResponse
    {
        $app = auth('applicant')->user();
        if (! $app || ! $app->email_verified_at) {
            return redirect('/careers/account?action=verify-pending');
        }
        $rows = DB::table('applications as a')->join('job_postings as jp', 'jp.posting_id', '=', 'a.posting_id')
            ->join('job_requisitions as jr', 'jr.requisition_id', '=', 'jp.requisition_id')->leftJoin('departments as d', 'd.department_id', '=', 'jr.department_id')
            ->where('a.applicant_id', $app->applicant_id)->select(['a.application_id', 'a.reference_no', 'a.stage', 'a.created_at', 'jp.title', 'jr.department_id', 'd.name as department_name'])
            ->orderByDesc('a.created_at')->get()->map(static fn ($r): array => (array) $r)->all();
        $id = (string) $request->query('id', '');
        $selected = null;
        foreach ($rows as $row) {
            if ($row['application_id'] === $id) {
                $selected = $row;
                break;
            }
        }
        if (! $selected && count($rows) === 1) {
            $selected = $rows[0];
        }$detail = null;
        if ($selected) {
            $id = $selected['application_id'];
            $offer = DB::table('job_offers as o')->leftJoin('positions as p', 'p.position_id', '=', 'o.position_id')
                ->leftJoin('contract_types as c', 'c.contract_type_id', '=', 'o.contract_type_id')->where('o.application_id', $id)
                ->whereIn('o.status', ['Sent', 'Accepted', 'Declined', 'Expired'])->orderByDesc('o.created_at')->select(['o.*', 'p.title as position_title', 'c.name as contract_name'])->first();
            $docs = DB::table('applicant_documents')->where('application_id', $id)->get()->map(function ($r) use ($crypto): array {
                $d = (array) $r;
                $d['id_number'] = $crypto->decrypt($d['id_number'] ?? null);

                return $d;
            })->all();
            $detail = ['history' => DB::table('application_stage_history')->where('application_id', $id)->orderBy('changed_at')->get()->map(static fn ($r): array => (array) $r)->all(),
                'interviews' => DB::table('interviews')->where('application_id', $id)->where('status', '<>', 'Cancelled')->orderBy('scheduled_at')->get()->map(static fn ($r): array => (array) $r)->all(),
                'offer' => $offer ? (array) $offer : null, 'documents' => $docs];
        }

        return Inertia::render('careers/my-applications', ['applications' => $rows, 'selected' => $selected, 'detail' => $detail,
            'applicant' => $this->publicApplicant($app), 'requiredDocuments' => self::DOCS]);
    }

    public function applicationAction(Request $request, ApplicantFiles $files, FieldCrypto $crypto, Notifier $notifier): RedirectResponse
    {
        $app = auth('applicant')->user();
        $id = (string) $request->input('application_id', '');
        $row = DB::table('applications as a')->join('job_postings as jp', 'jp.posting_id', '=', 'a.posting_id')
            ->join('job_requisitions as jr', 'jr.requisition_id', '=', 'jp.requisition_id')->where('a.application_id', $id)->where('a.applicant_id', $app->applicant_id)
            ->select(['a.*', 'jp.title', 'jr.department_id'])->first();
        if (! $row) {
            return redirect('/careers/my-applications')->with('danger', 'Application not found.');
        }
        $back = '/careers/my-applications?id='.rawurlencode($id);
        $action = (string) $request->input('action', '');
        $closed = in_array($row->stage, ['Hired', 'Rejected', 'Withdrawn'], true);
        if ($action === 'withdraw' && ! $closed) {
            DB::transaction(function () use ($row, $id): void {
                DB::table('applications')->where('application_id', $id)->update(['stage' => 'Withdrawn', 'updated_at' => now()]);
                $this->history($id, (string) $row->stage, 'Withdrawn', 'Withdrawn by applicant');
                DB::table('job_offers')->where('application_id', $id)->whereIn('status', ['Pending Approval', 'Approved', 'Sent'])->update(['status' => 'Withdrawn']);
            });

            return redirect($back)->with('info', 'Your application was withdrawn.');
        }
        if (in_array($action, ['accept_offer', 'decline_offer'], true)) {
            $offer = DB::table('job_offers')->where('application_id', $id)->whereIn('status', ['Sent', 'Accepted', 'Declined', 'Expired'])->orderByDesc('created_at')->first();
            if (! $offer || $offer->status !== 'Sent' || $closed) {
                return redirect($back)->with('warning', 'There is no offer waiting for your answer.');
            }
            if ($offer->expires_at < now()->toDateString()) {
                DB::table('job_offers')->where('offer_id', $offer->offer_id)->update(['status' => 'Expired']);

                return redirect($back)->with('warning', 'This offer has expired. Please contact the recruiter.');
            }
            $accept = $action === 'accept_offer';
            DB::transaction(function () use ($offer, $id, $accept): void {
                DB::table('job_offers')->where('offer_id', $offer->offer_id)->update(['status' => $accept ? 'Accepted' : 'Declined', 'responded_at' => now()]);
                if ($accept) {
                    foreach (array_keys(self::DOCS) as $type) {
                        DB::table('applicant_documents')->insertOrIgnore(['document_id' => (string) Str::uuid(), 'application_id' => $id, 'doc_type' => $type, 'status' => 'Pending']);
                    }
                    $this->history($id, 'Offer', 'Offer', 'Offer accepted by applicant');
                } else {
                    DB::table('applications')->where('application_id', $id)->update(['stage' => 'Withdrawn', 'updated_at' => now()]);
                    $this->history($id, 'Offer', 'Withdrawn', 'Offer declined by applicant');
                }
            });
            $notifier->permission('recruitment.hire', (string) $row->department_id, 'job_offers', (string) $offer->offer_id, $accept ? 'Offer accepted' : 'Offer declined',
                $app->first_name.' '.$app->last_name.($accept ? ' accepted' : ' declined').' the offer for '.$row->title.'.');

            return redirect($back)->with('success', $accept ? 'Offer accepted. Please upload your pre-employment requirements below.' : 'You declined the offer.');
        }
        if ($action === 'upload_doc') {
            $type = (string) $request->input('doc_type', '');
            $doc = DB::table('applicant_documents')->where('application_id', $id)->where('doc_type', $type)->first();
            if (! $doc || in_array($doc->status, ['Verified', 'Waived'], true) || $closed || ! isset(self::DOCS[$type])) {
                return redirect($back)->with('warning', 'This requirement cannot be changed.');
            }
            $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'], 'id_number' => ['nullable', 'string', 'max:64']]);
            $path = $files->storeRequirement($request->file('file'));
            $number = in_array($type, ['SSS', 'PhilHealth', 'PagIBIG', 'TIN'], true) ? $crypto->encrypt(preg_replace('/[^0-9A-Za-z-]/', '', (string) $request->input('id_number')) ?: null) : null;
            DB::table('applicant_documents')->where('document_id', $doc->document_id)->update(['file_path' => $path, 'id_number' => $number, 'status' => 'Submitted', 'remarks' => null, 'updated_at' => now()]);
            $files->delete($doc->file_path);
            $notifier->permission('onboarding.document.verify', (string) $row->department_id, 'applicant_documents', (string) $doc->document_id,
                'Applicant document to review', $app->first_name.' '.$app->last_name.' uploaded their '.self::DOCS[$type].' for '.$row->title.'.');

            return redirect($back.'#requirements')->with('success', self::DOCS[$type].' uploaded. The recruiter will review it.');
        }

        return redirect($back);
    }

    public function profile(Request $request, CareersCatalogService $catalog, ApplicantFiles $files): Response|RedirectResponse
    {
        $app = auth('applicant')->user();
        if (! $app || ! $app->email_verified_at) {
            return redirect('/careers/account?action=verify-pending');
        }
        if (! $request->isMethod('post')) {
            return Inertia::render('careers/profile', ['applicant' => $this->publicApplicant($app), 'savedAnswers' => array_values($catalog->savedAnswers($app->toArray()))]);
        }
        $action = (string) $request->input('action', '');
        if ($action === 'details') {
            $d = $request->validate(['phone' => ['nullable', 'string', 'max:32'], 'dob' => ['nullable', 'date', 'before_or_equal:today'],
                'gender' => ['nullable', 'in:Male,Female,Prefer not to say'], 'address' => ['nullable', 'string', 'max:500']]);
            DB::table('applicants')->where('applicant_id', $app->applicant_id)->update(['phone' => trim((string) ($d['phone'] ?? '')) ?: null, 'dob' => $d['dob'] ?? null,
                'gender' => $d['gender'] ?? null, 'address' => trim((string) ($d['address'] ?? '')) ?: null]);

            return back()->with('success', 'Your details were saved.');
        }
        if (in_array($action, ['resume_upload', 'cover_upload'], true)) {
            $this->limit($request, 'profile-upload', 20, 3600);
            $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:pdf,docx']]);
            $column = $action === 'resume_upload' ? 'resume' : 'cover_letter';
            $old = (string) ($app->{$column.'_path'} ?? '');
            $path = $files->store($request->file('file'), 'applicantprofile');
            $values = [$column.'_path' => $path, $column.'_name' => $files->displayName($request->file('file'))];
            if ($column === 'resume') {
                $values['resume_updated_at'] = now();
            }
            DB::table('applicants')->where('applicant_id', $app->applicant_id)->update($values);
            $files->delete($old);

            return back()->with('success', $column === 'resume' ? 'Resume saved. Quick apply will send this file.' : 'Cover letter file saved.');
        }
        if (in_array($action, ['resume_remove', 'cover_remove'], true)) {
            $column = $action === 'resume_remove' ? 'resume' : 'cover_letter';
            $old = (string) ($app->{$column.'_path'} ?? '');
            $values = [$column.'_path' => null, $column.'_name' => null];
            if ($column === 'resume') {
                $values['resume_updated_at'] = null;
            }
            DB::table('applicants')->where('applicant_id', $app->applicant_id)->update($values);
            $files->delete($old);

            return back()->with('info', 'File removed from your profile. Applications you already sent keep their own copy.');
        }
        if ($action === 'cover_text') {
            DB::table('applicants')->where('applicant_id', $app->applicant_id)->update(['cover_letter_text' => mb_substr(trim((string) $request->input('cover_letter', '')), 0, 5000) ?: null]);

            return back()->with('success', 'Cover letter saved.');
        }
        if ($action === 'answers') {
            $saved = [];
            $rows = $request->input('answers', []);
            foreach (is_array($rows) ? $rows : [] as $row) {
                if (! is_array($row) || ! empty($row['remove'])) {
                    continue;
                }
                $q = mb_substr(trim((string) ($row['q'] ?? '')), 0, 500);
                $a = mb_substr(trim((string) ($row['a'] ?? '')), 0, 1000);
                if ($q !== '' && $a !== '') {
                    $saved[$q] = $a;
                }
            }
            DB::table('applicants')->where('applicant_id', $app->applicant_id)->update(['saved_answers' => $saved ? json_encode($saved, JSON_UNESCAPED_UNICODE) : null]);

            return back()->with('success', 'Saved answers updated.');
        }

        return back()->with('danger', 'That profile action is not available.');
    }

    public function file(Request $request, ApplicantFiles $files): BinaryFileResponse
    {
        $app = auth('applicant')->user();
        $path = null;
        $name = 'document';
        $saved = (string) $request->query('saved', '');
        if (in_array($saved, ['resume', 'cover'], true)) {
            $column = $saved === 'resume' ? 'resume' : 'cover_letter';
            $path = $app?->{$column.'_path'};
            $name = $app?->{$column.'_name'} ?: ($saved === 'resume' ? 'Resume' : 'Cover letter');
        } elseif ($request->query('application')) {
            $application = DB::table('applications')->where('application_id', (string) $request->query('application'))->where('applicant_id', $app?->applicant_id)->first();
            if (! $application) {
                abort(404);
            }$which = $request->query('file') === 'cover' ? 'cover_letter' : 'resume';
            $path = $application->{$which.'_path'};
            $name = $which === 'resume' ? 'Resume' : 'Cover letter';
        } elseif ($request->query('document')) {
            $doc = DB::table('applicant_documents as d')->join('applications as a', 'a.application_id', '=', 'd.application_id')
                ->where('d.document_id', (string) $request->query('document'))->where('a.applicant_id', $app?->applicant_id)->first();
            if (! $doc) {
                abort(404);
            }$path = $doc->file_path;
            $name = self::DOCS[$doc->doc_type] ?? 'Requirement';
        } else {
            abort(404);
        }
        if (! is_string($path) || $path === '') {
            abort(404);
        }

        return response()->file($files->resolve($path), ['Content-Type' => $this->mimeFor($path), 'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="'.str_replace('"', '', basename((string) $name)).'.'.pathinfo($path, PATHINFO_EXTENSION).'"', 'Cache-Control' => 'private, no-store']);
    }

    private function history(string $appId, ?string $from, string $to, string $note): void
    {
        DB::table('application_stage_history')->insert(['id' => (string) Str::uuid(), 'application_id' => $appId, 'from_stage' => $from, 'to_stage' => $to,
            'note' => $note, 'changed_by' => null, 'changed_at' => now()]);
    }

    private function publicApplicant(?Applicant $app): ?array
    {
        if (! $app) {
            return null;
        }

        return ['applicant_id' => $app->applicant_id, 'first_name' => $app->first_name, 'middle_name' => $app->middle_name, 'last_name' => $app->last_name,
            'email' => $app->email, 'phone' => $app->phone, 'dob' => $app->dob, 'gender' => $app->gender, 'address' => $app->address, 'email_verified_at' => $app->email_verified_at,
            'resume_path' => $app->resume_path, 'resume_name' => $app->resume_name, 'resume_updated_at' => $app->resume_updated_at,
            'cover_letter_path' => $app->cover_letter_path, 'cover_letter_name' => $app->cover_letter_name, 'cover_letter_text' => $app->cover_letter_text];
    }

    private function safeNext(string $next): string
    {
        return preg_match('~^/careers(?:/|\?|$)~', $next) === 1
            && ! str_contains($next, '\\') && ! preg_match('/[\r\n]/', $next)
            ? $next
            : '/careers';
    }

    private function limit(Request $request, string $key, int $max, int $seconds = 600): void
    {
        $bucket = 'careers:'.$key.':'.hash('sha256', (string) $request->ip());
        if (RateLimiter::tooManyAttempts($bucket, $max)) {
            abort(429, 'Too many attempts. Please wait a few minutes.');
        }
        RateLimiter::hit($bucket, $seconds);
    }

    private function sendVerification(Applicant $app): void
    {
        $token = bin2hex(random_bytes(32));
        DB::table('applicants')->where('applicant_id', $app->applicant_id)->update([
            'verify_token_hash' => hash('sha256', $token), 'verify_expires_at' => now()->addDay()]);
        $url = url('/careers/account?action=verify&token='.$token);
        $this->sendApplicantMail($app->email, 'Verify your ATIERA Careers account', '<p>Hi '.e($app->first_name).', open the link below to verify your email.</p><p><a href="'.e($url).'">Verify my email</a></p><p>The link expires in 24 hours.</p>', $url);
    }

    private function sendApplicantMail(string $email, string $subject, string $html, string $url): void
    {
        if (app()->isLocal()) {
            session()->flash('careers.dev_mail_link', ['url' => $url, 'subject' => $subject]);

            return;
        }

        try {
            Mail::html($html, static function ($message) use ($email, $subject, $html): void {
                $message->to($email)->subject($subject)->text(strip_tags(str_replace(['</p>', '<br>'], ["\n", "\n"], $html)));
            });
        } catch (\Throwable $e) {
            Log::warning('Careers email could not be sent.', ['exception' => $e]);
        }
    }

    private function mimeFor(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf','docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'jpg','jpeg' => 'image/jpeg','png' => 'image/png',default => 'application/octet-stream'
        };
    }
}
