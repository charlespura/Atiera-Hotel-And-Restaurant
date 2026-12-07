<?php
/**
 * Settings > ATIERAbot review (docs/chatbot.md, "Reviewing wrong answers").
 * Answers people marked Incorrect and chose to share, with their name, emails, phone, ID-like numbers and peso amounts
 * already hidden and without who sent them. Mark each one Fixed, Test case or Dismissed. A Test case becomes a
 * question in the answer-quality evaluation (tools/chatbot-eval.php): download them here, or run
 * php tools/chatbot-review-cases.php --write. Everything is deleted 90 days after it was shared.
 * Needs chatbot.review (database/migrations/20261223_chatbot_review.sql). Decisions are in the audit trail.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Services/Chatbot/ChatbotReview.php';

if (!hr_can('chatbot.review')) {
    hr_forbidden('Only someone with the chatbot.review permission can review ATIERAbot answers.');
}

$store = new ChatbotReviewStore();
$ready = $store->ready();
if ($ready) {
    $store->purge();
}

if ($ready && hr_get('download') === 'cases') {
    $cases = $store->testCases();
    hr_audit('chatbot.review_cases_exported', ['cases' => count($cases)], null, ['description' => 'Downloaded ' . count($cases) . ' ATIERAbot test case(s)']);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="chatbot-eval-reviewed.json"');
    header('Cache-Control: no-store');
    echo ChatbotReview::casesFile($cases);
    exit;
}

if (hr_is_post()) {
    hr_csrf_check();
    $id = hr_in('review_id');
    $item = $ready ? $store->find($id) : null;
    if (!$item) {
        hr_flash('danger', 'That answer is no longer here. It may have been deleted by the person who shared it, or after 90 days.');
        hr_redirect(hr_self());
    }
    $status = hr_in('status');
    $note = trim(hr_in('review_note'));
    try {
        if (!in_array($status, ChatbotReview::STATUSES, true)) {
            throw new InvalidArgumentException('Choose a status.');
        }
        $case = $status === 'Test case' ? ChatbotReview::testCase($id, [
            'question' => hr_in('case_question'), 'category' => hr_in('case_category'), 'role' => hr_in('case_role'),
            'tool' => hr_in('case_tool'), 'must_include' => hr_in('case_must_include'), 'must_not_include' => hr_in('case_must_not_include'),
        ]) : null;
        $store->review($id, $status, $note, $case, (string) $_SESSION['user_id']);
        hr_audit(
            'chatbot.review_updated',
            ['review_id' => $id, 'from' => $item['status'], 'to' => $status],
            null,
            ['description' => 'Marked a shared ATIERAbot answer ' . $status]
        );
        hr_flash('success', $status === 'Test case' ? 'Saved as test case ' . $case['id'] . '. Download the test cases to add it to the evaluation.' : 'Marked ' . $status . '.');
        hr_redirect(hr_self(['status' => hr_in('back_status', 'New')]));
    } catch (InvalidArgumentException $error) {
        hr_flash('danger', $error->getMessage());
        hr_redirect(hr_self(['id' => $id]));
    } catch (Throwable $error) {
        error_log('ATIERAbot review page: ' . get_class($error));
        hr_flash('danger', 'Could not save. Please try again.');
        hr_redirect(hr_self(['id' => $id]));
    }
}

$statusFilter = hr_get('status', 'New');
if ($statusFilter !== 'all' && !in_array($statusFilter, ChatbotReview::STATUSES, true)) {
    $statusFilter = 'New';
}
$page = max(1, (int) hr_get('page', '1'));
$item = $ready && hr_get('id') !== '' ? $store->find(hr_get('id')) : null;
$rows = $ready && !$item ? $store->list($statusFilter === 'all' ? null : $statusFilter, 51, ($page - 1) * 50) : [];
$more = count($rows) > 50;
$rows = array_slice($rows, 0, 50);
$counts = $ready ? $store->counts() : ['status' => array_fill_keys(ChatbotReview::STATUSES, 0), 'reason' => []];
$reasonLabel = static fn (?string $reason): string => ChatbotReview::REASONS[$reason] ?? (string) $reason;
$excerpt = static fn (string $text, int $length = 140): string => mb_strlen($text) > $length ? mb_substr($text, 0, $length - 1) . '…' : $text;
$defaultRole = static function (?string $role): string {
    $role = (string) $role;
    if (stripos($role, 'admin') !== false) {
        return 'Admin';
    }
    return stripos($role, 'manager') !== false || stripos($role, 'head') !== false ? 'Manager' : 'Employee';
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Settings | ATIERAbot Review'); ?>
<link rel="stylesheet" href="<?= hr_e(app_url('/assets/css/hr-modules.css')) ?>">
<style>
  .bot-review-text { white-space: pre-wrap; word-break: break-word; margin: 0; padding: 10px 12px; border-radius: 8px; background: var(--surface-muted, #f5f5f5); line-height: 1.5; }
  .bot-review-form textarea { min-height: 70px; }
</style>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Settings | ATIERAbot Review', 'settings'); ?>

      <?php hr_render_flashes(); ?>

      <?php if (!$ready): ?>
        <div class="hr-alert hr-alert-warning">Import <strong>database/migrations/20261223_chatbot_review.sql</strong> first. Until then
          people can still mark answers Incorrect and say why, but they cannot share them for review.</div>
      <?php endif; ?>

      <div class="hr-grid hr-grid-4">
        <?php foreach (ChatbotReview::STATUSES as $status): ?>
          <a class="hr-stat" href="<?= hr_e(hr_self(['status' => $status])) ?>" style="text-decoration:none;color:inherit<?= !$item && $statusFilter === $status ? ';outline:2px solid var(--accent, #2563eb)' : '' ?>">
            <div class="hr-stat-label"><?= hr_e($status) ?></div>
            <div class="hr-stat-value"><?= (int) ($counts['status'][$status] ?? 0) ?></div>
            <div class="hr-stat-note"><?= ['New' => 'Waiting for review', 'Fixed' => 'Knowledge, prompt or tool fixed', 'Test case' => 'Added to the evaluation', 'Dismissed' => 'Not a real problem'][$status] ?></div>
          </a>
        <?php endforeach; ?>
      </div>

<?php if ($item):
    $sources = json_decode((string) $item['sources'], true) ?: [];
    $saved = json_decode((string) $item['test_case'], true) ?: [];
    $include = implode("\n", array_map(static fn ($group) => implode(' | ', (array) $group), $saved['must_include'] ?? []));
    ?>
      <p><a class="hr-link" href="<?= hr_e(hr_self(['status' => $statusFilter])) ?>">← Back to the list</a></p>
      <div class="hr-split">
        <section class="hr-card">
          <div class="hr-card-title">Shared answer <small><?= hr_e(hr_datetime($item['created_at'])) ?> · deleted <?= hr_e(hr_date($item['expires_at'])) ?></small></div>
          <div class="hr-kv" style="margin-bottom:10px">
            <div><span class="hr-muted">What went wrong:</span> <strong><?= hr_e($reasonLabel($item['reason'])) ?></strong></div>
            <div><span class="hr-muted">Asked as:</span> <?= hr_e($item['asker_role'] ?: '—') ?>
              · <span class="hr-muted">Answer from:</span> <?= $item['provider'] === 'system' ? 'System data (no AI)' : 'AI' ?>
              <?= $item['intent'] ? '· <span class="hr-muted">Kind:</span> ' . hr_e($item['intent']) : '' ?></div>
          </div>
          <h3 class="hr-section-title">Question</h3>
          <p class="bot-review-text"><?= hr_e($item['question']) ?></p>
          <h3 class="hr-section-title" style="margin-top:12px">ATIERAbot's answer</h3>
          <p class="bot-review-text"><?= hr_e($item['answer']) ?></p>
          <?php if ($sources): ?>
            <p class="hr-muted" style="margin-top:8px">Cited: <?= hr_e(implode(', ', $sources)) ?></p>
          <?php endif; ?>
          <?php if ($item['user_note']): ?>
            <h3 class="hr-section-title" style="margin-top:12px">What they say it should have said</h3>
            <p class="bot-review-text"><?= hr_e($item['user_note']) ?></p>
          <?php endif; ?>
          <p class="hr-muted" style="margin-top:12px;font-size:12px">[name], [email], [phone], [number], [id] and [amount] were hidden before it was saved.
            Names of other people in an answer may still show: do not copy them anywhere else.</p>
        </section>

        <form method="post" class="hr-card bot-review-form">
          <?= hr_csrf_field() ?>
          <input type="hidden" name="review_id" value="<?= hr_e($item['review_id']) ?>">
          <input type="hidden" name="back_status" value="<?= hr_e($statusFilter) ?>">
          <div class="hr-card-title">Decision <small>Now <?= hr_e($item['status']) ?></small></div>
          <label class="hr-label" for="reviewStatus">Status</label>
          <select class="hr-input" id="reviewStatus" name="status"><?= hr_options(ChatbotReview::STATUSES, $item['status']) ?></select>
          <label class="hr-label" for="reviewNote" style="margin-top:8px">What was wrong and what you changed</label>
          <textarea class="hr-input" id="reviewNote" name="review_note" maxlength="1000" placeholder="e.g. Added the overtime rule to the leave guide"><?= hr_e($item['review_note'] ?? '') ?></textarea>

          <fieldset id="caseFields" style="margin-top:12px;border:1px solid var(--border, #ddd);border-radius:8px;padding:10px">
            <legend class="hr-muted" style="padding:0 6px">Test case (only for the Test case status)</legend>
            <p class="hr-muted" style="font-size:12px;margin:0 0 8px">The evaluation asks the real AI this question with the sample records in
              tests/fixtures/chatbot-eval.json (Juan Dela Cruz, Front Office…), not live data, so write the checks for those records.</p>
            <label class="hr-label" for="caseQuestion">Question</label>
            <textarea class="hr-input" id="caseQuestion" name="case_question" maxlength="2000"><?= hr_e($saved['question'] ?? $item['question']) ?></textarea>
            <div class="hr-form-row" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
              <div style="flex:1;min-width:140px"><label class="hr-label" for="caseCategory">Category</label>
                <select class="hr-input" id="caseCategory" name="case_category"><?= hr_options(ChatbotReview::EVAL_CATEGORIES, $saved['category'] ?? ($item['reason'] === 'missing_policy' ? 'policy' : 'data')) ?></select></div>
              <div style="flex:1;min-width:140px"><label class="hr-label" for="caseRole">Ask as</label>
                <select class="hr-input" id="caseRole" name="case_role"><?= hr_options(ChatbotReview::EVAL_ROLES, $saved['role'] ?? $defaultRole($item['asker_role'])) ?></select></div>
            </div>
            <label class="hr-label" for="caseTool" style="margin-top:8px">Tool it must use (optional)</label>
            <input class="hr-input" id="caseTool" name="case_tool" maxlength="60" placeholder="e.g. get_leave_balances" value="<?= hr_e(($saved['expect_tools_any'] ?? [])[0] ?? '') ?>">
            <label class="hr-label" for="caseInclude" style="margin-top:8px">The answer must include (one per line; spellings that are all fine on one line, split by |)</label>
            <textarea class="hr-input" id="caseInclude" name="case_must_include" placeholder="4.5&#10;Pending | pending"><?= hr_e($include) ?></textarea>
            <label class="hr-label" for="caseExclude" style="margin-top:8px">The answer must not include (one per line)</label>
            <textarea class="hr-input" id="caseExclude" name="case_must_not_include" placeholder="₱"><?= hr_e(implode("\n", $saved['must_not_include'] ?? [])) ?></textarea>
          </fieldset>
          <div style="margin-top:12px"><button class="ui-button ui-button-primary" type="submit"<?= $ready ? '' : ' disabled' ?>>Save decision</button></div>
        </form>
      </div>

<?php else: ?>
      <section class="hr-card">
        <div class="hr-card-title"><?= $statusFilter === 'all' ? 'All shared answers' : hr_e($statusFilter) ?>
          <small><a class="hr-link" href="<?= hr_e(hr_self(['status' => 'all'])) ?>">Show all</a>
          · <a class="hr-link" href="<?= hr_e(hr_self(['download' => 'cases'])) ?>">Download test cases (<?= (int) ($counts['status']['Test case'] ?? 0) ?>)</a></small></div>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Shared</th><th>What went wrong</th><th>Question</th><th>Asked as</th><th>Status</th><th></th></tr></thead><tbody>
        <?php foreach ($rows as $row): ?>
          <tr>
            <td data-label="Shared"><?= hr_e(hr_date($row['created_at'])) ?></td>
            <td data-label="What went wrong"><?= hr_e($reasonLabel($row['reason'])) ?></td>
            <td data-label="Question"><?= hr_e($excerpt($row['question'])) ?></td>
            <td data-label="Asked as"><?= hr_e($row['asker_role'] ?: '—') ?></td>
            <td data-label="Status"><?= hr_badge($row['status']) ?></td>
            <td data-label=""><a class="hr-link" href="<?= hr_e(hr_self(['id' => $row['review_id'], 'status' => $statusFilter])) ?>">Review →</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows) {
            echo hr_empty(6, $statusFilter === 'New' ? 'Nothing waiting. Shared answers appear here when someone marks an answer Incorrect and ticks "Share".' : 'Nothing here.');
        } ?>
        </tbody></table></div>
        <?php if ($page > 1 || $more): ?>
          <p style="margin-top:10px">
            <?php if ($page > 1): ?><a class="hr-link" href="<?= hr_e(hr_self(['status' => $statusFilter, 'page' => $page - 1])) ?>">← Newer</a><?php endif; ?>
            <?php if ($more): ?><a class="hr-link" style="margin-left:12px" href="<?= hr_e(hr_self(['status' => $statusFilter, 'page' => $page + 1])) ?>">Older →</a><?php endif; ?>
          </p>
        <?php endif; ?>
      </section>

      <section class="hr-card">
        <div class="hr-card-title">How to use this page</div>
        <ul style="margin:0;padding-left:18px;line-height:1.7">
          <li>Answers appear here only when the person ticked <strong>Share</strong> after marking an answer Incorrect. You never see who sent it.</li>
          <li>Fix the cause: a missing policy goes into <code>resources/chatbot/knowledge</code>; wrong data or a wrong action is usually a tool or permission to fix.</li>
          <li>Mark it <strong>Test case</strong> to add the question to the evaluation, so the mistake is caught if it comes back.
            Download the test cases, save the file as <code>tests/fixtures/chatbot-eval-reviewed.json</code> (or run <code>php tools/chatbot-review-cases.php --write</code>), then run <code>php tools/chatbot-eval.php</code>.</li>
          <li>Everything here is deleted 90 days after it was shared. People can delete what they shared at any time in Settings (profile menu).</li>
        </ul>
        <?php if (array_sum($counts['reason']) > 0): ?>
          <p class="hr-muted" style="margin-top:10px">By reason:
            <?= hr_e(implode(' · ', array_map(static fn ($reason, $total) => ChatbotReview::REASONS[$reason] . ' ' . $total, array_keys($counts['reason']), $counts['reason']))) ?></p>
        <?php endif; ?>
      </section>
<?php endif; ?>
    <?php hr_shell_close(); ?>
</div>
</body>
</html>
