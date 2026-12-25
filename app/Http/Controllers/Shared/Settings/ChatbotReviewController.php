<?php

namespace App\Http\Controllers\Shared\Settings;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Shared\Settings\ChatbotReviewService;
use App\Support\Audit\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

/**
 * Settings > ATIERAbot review (legacy shared/settings/chatbot-review.php; chatbot.review, the route middleware):
 * shared Incorrect answers by status, one answer with the decision form, and the test-case download.
 */
final class ChatbotReviewController
{
    private const BASE = '/shared/settings/chatbot-review';

    private const PER_PAGE = 50;

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, ChatbotReviewService $reviews, AuditTrail $audit): Response|HttpResponse
    {
        $ready = $reviews->ready();
        if ($ready) {
            $reviews->purge();
        }
        if ($ready && $request->query('download') === 'cases') {
            $cases = $reviews->testCases();
            $audit->log('chatbot.review_cases_exported', ['cases' => count($cases)], ['description' => 'Downloaded '.count($cases).' ATIERAbot test case(s)']);

            return response(ChatbotReviewService::casesFile($cases), 200, [
                'Content-Type' => 'application/json; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="chatbot-eval-reviewed.json"',
                'Cache-Control' => 'no-store',
            ]);
        }

        $status = is_string($s = $request->query('status')) ? $s : 'New';
        if ($status !== 'all' && ! in_array($status, ChatbotReviewService::STATUSES, true)) {
            $status = 'New';
        }
        $page = max(1, (int) $request->query('page', '1'));
        $item = $ready && is_string($id = $request->query('id')) && $id !== '' ? $reviews->find($id) : null;
        $rows = $ready && ! $item ? $reviews->list($status === 'all' ? null : $status, self::PER_PAGE + 1, ($page - 1) * self::PER_PAGE) : [];

        return Inertia::render('shared/settings/chatbot-review', [
            'ready' => $ready,
            'status' => $status,
            'page' => $page,
            'more' => count($rows) > self::PER_PAGE,
            'rows' => array_slice($rows, 0, self::PER_PAGE),
            'item' => $item ? $this->item($item) : null,
            'counts' => $ready ? $reviews->counts() : ['status' => array_fill_keys(ChatbotReviewService::STATUSES, 0), 'reason' => []],
            'reasons' => ChatbotReviewService::REASONS,
            'statuses' => ChatbotReviewService::STATUSES,
            'categories' => ChatbotReviewService::EVAL_CATEGORIES,
            'roles' => ChatbotReviewService::EVAL_ROLES,
        ]);
    }

    public function save(Request $request, ChatbotReviewService $reviews, AuditTrail $audit): RedirectResponse
    {
        $text = static fn (string $key): string => is_string($v = $request->input($key)) ? $v : '';
        $id = $text('review_id');
        $item = $reviews->ready() ? $reviews->find($id) : null;
        if (! $item) {
            return redirect(self::BASE)->with('danger', __('That answer is no longer here. It may have been deleted by the person who shared it, or after 90 days.'));
        }
        $status = $text('status');
        try {
            if (! in_array($status, ChatbotReviewService::STATUSES, true)) {
                throw new RuleViolation(__('Choose a status.'));
            }
            $case = $status === 'Test case' ? ChatbotReviewService::testCase($id, [
                'question' => $text('case_question'), 'category' => $text('case_category'), 'role' => $text('case_role'),
                'tool' => $text('case_tool'), 'must_include' => $text('case_must_include'), 'must_not_include' => $text('case_must_not_include'),
            ]) : null;
            $reviews->review($id, $status, trim($text('review_note')), $case, (string) User::signedIn($request)->user_id);
            $audit->log('chatbot.review_updated', ['review_id' => $id, 'from' => $item['status'], 'to' => $status], ['description' => 'Marked a shared ATIERAbot answer '.$status]);
        } catch (RuleViolation $error) {
            return redirect(self::BASE.'?id='.rawurlencode($id))->withErrors(['review' => $error->getMessage()])->withInput();
        } catch (Throwable $error) {
            Log::error('ATIERAbot review page: '.$error::class);

            return redirect(self::BASE.'?id='.rawurlencode($id))->with('danger', __('Could not save. Please try again.'));
        }
        $back = $text('back_status') !== '' ? $text('back_status') : 'New';

        return redirect(self::BASE.'?status='.rawurlencode($back))
            ->with('success', ($status === 'Test case' ? __('Saved as test case :value1. Download the test cases to add it to the evaluation.', ['value1' => $case['id']]) : __('Marked :value1.', ['value1' => $status])));
    }

    /**
     * The answer, with the saved test case (or the defaults for a new one) for the form.
     *
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private function item(array $item): array
    {
        $saved = json_decode((string) $item['test_case'], true) ?: [];
        $role = (string) $item['asker_role'];
        $defaultRole = stripos($role, 'admin') !== false ? 'Admin' : (stripos($role, 'manager') !== false || stripos($role, 'head') !== false ? 'Manager' : 'Employee');

        return [
            'review_id' => $item['review_id'],
            'reason' => ChatbotReviewService::REASONS[$item['reason']] ?? (string) $item['reason'],
            'asker_role' => $item['asker_role'],
            'provider' => $item['provider'],
            'intent' => $item['intent'],
            'question' => $item['question'],
            'answer' => $item['answer'],
            'user_note' => $item['user_note'],
            'sources' => json_decode((string) $item['sources'], true) ?: [],
            'status' => $item['status'],
            'review_note' => (string) ($item['review_note'] ?? ''),
            'created_at' => $item['created_at'],
            'expires_at' => $item['expires_at'],
            'case' => [
                'question' => $saved['question'] ?? $item['question'],
                'category' => $saved['category'] ?? ($item['reason'] === 'missing_policy' ? 'policy' : 'data'),
                'role' => $saved['role'] ?? $defaultRole,
                'tool' => ($saved['expect_tools_any'] ?? [])[0] ?? '',
                'must_include' => implode("\n", array_map(static fn ($group): string => implode(' | ', (array) $group), $saved['must_include'] ?? [])),
                'must_not_include' => implode("\n", $saved['must_not_include'] ?? []),
            ],
        ];
    }
}
