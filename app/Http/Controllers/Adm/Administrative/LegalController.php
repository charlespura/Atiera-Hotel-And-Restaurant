<?php

/**
 * ADM Legal management: supplier and lease contracts, permits and licenses (business permit,
 * sanitary permit, fire safety…) and cases (labor complaints, disputes).
 *   legal.view   department = items of their own department; all = everything.
 *   legal.manage add and edit items, add case notes, close and reopen.
 * End dates drive the warnings: "Expires in N days" (30 days ahead) and "Expired" for open items.
 * A contract or permit can be linked to a LOG1 supplier; it then shows on that supplier's page.
 * (/adm/administrative/legal.php through public/router.php, which signs the user in first.)
 * The rules are in app/Adm/Administrative/LegalService.php; the page is resources/views/adm/administrative/legal.php.
 */

use Atiera\Adm\Administrative\LegalService;
use Atiera\Exceptions\ValidationException;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require_any('legal.view', 'legal.manage');

$me = hr_me();
$canManage = hr_can('legal.manage');

$legal = new LegalService();

/** ['Expired', 'danger'] / ['Expires in 12 days', 'warning'] / ['Active', ''] for an open item (used by the page). */
function legal_expiry(array $m): array
{
    return LegalService::expiry($m);
}

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('legal.manage');
    $action = hr_in('action');
    if ($action === 'save') {
        $id = hr_in('matter_id');
        try {
            [$id, $message] = $legal->save(
                $id,
                ['type' => hr_in('type'), 'title' => hr_in('title'), 'counterparty' => hr_in('counterparty'), 'reference_no' => hr_in('reference_no'),
                'department_id' => hr_in('department_id'), 'start_date' => hr_date_in('start_date'), 'end_date' => hr_date_in('end_date'), 'amount' => hr_in('amount'),
                'next_action' => hr_in('next_action'), 'next_action_date' => hr_date_in('next_action_date'), 'document_id' => hr_in('document_id'), 'supplier_id' => hr_in('supplier_id')],
                trim((string) ($_POST['note'] ?? '')),
                $me
            );
        } catch (ValidationException $error) {
            hr_flash('danger', $error->getMessage());
            hr_redirect(hr_self($id !== '' ? ['edit' => $id] : []));
        }
        hr_flash('success', $message);
        hr_redirect(hr_self(['id' => $id]));
    }
    $matter = $legal->find(hr_in('matter_id'));
    if (!$matter) {
        hr_forbidden('Not found.');
    }
    if ($action === 'note' && trim((string) ($_POST['note'] ?? '')) !== '') {
        $legal->addNote($matter['matter_id'], trim($_POST['note']), $me['name']);
        hr_flash('success', 'Note added.');
    }
    if (in_array($action, ['close', 'reopen'], true)) {
        $legal->setClosed($matter['matter_id'], $action === 'close', $me['name']);
        hr_flash('info', $action === 'close' ? 'Closed.' : 'Reopened.');
    }
    hr_redirect(hr_self(['id' => $matter['matter_id']]));
}

$legalTypes = hr_configurable_type_values('legal_type', hr_get('type') ?: null);
$type = in_array(hr_get('type'), $legalTypes, true) ? hr_get('type') : '';
$showClosed = hr_get('closed') === '1';
$list = $legal->list($type, $showClosed);
$attention = count(array_filter($list, static fn ($m) => legal_expiry($m)[1] !== ''));
$view = hr_get('id') !== '' ? $legal->find(hr_get('id')) : null;
if (hr_get('id') !== '' && !$view) {
    hr_forbidden('Not found or not in your department.');
}
$notes = $view ? $legal->notes($view['matter_id']) : [];
$editing = $canManage && hr_get('edit') !== '' ? $legal->find(hr_get('edit')) : null;
$departments = array_column(hr_all('SELECT department_id, name FROM departments ORDER BY name'), 'name', 'department_id');
$documents = $canManage ? $legal->documents() : [];
$pill = static fn (string $value, string $label) => '<a class="ui-action' . ($type === $value ? ' ui-action-edit' : '') . '" href="' . hr_e(hr_self(array_filter(['type' => $value, 'closed' => $showClosed ? '1' : '']))) . '">' . hr_e($label) . '</a>';

require APP_ROOT . '/resources/views/adm/administrative/legal.php';
