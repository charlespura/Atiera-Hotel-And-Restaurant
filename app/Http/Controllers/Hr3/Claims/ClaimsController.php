<?php

/**
 * HR3 File a claim (/hr3/claims/claims.php through public/router.php, which signs the user in first): create a claim (draft), add its expenses and receipts, submit it, and, for approvers, endorse,
 * approve, return or reject it. Every rule is in app/Support/hr3/claims.php (hr3c_handle_post()): only drafts
 * change, submitting checks the expenses and receipts, the department manager endorses, Finance / Admin approves
 * (never their own claim or one they endorsed), FIN pays. The page opens after a password check and hides
 * amounts until the password is entered again (app/Support/hr3/claims-lock.php).
 *
 * The claim being worked on: ?claim_id= (or the one just created, kept in the session); ?reset=1 starts a new one.
 * Data: app/Hr3/Claims/ClaimService.php; page: resources/views/hr3/claims/claims.php.
 */

use Atiera\Hr3\Claims\ClaimService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/hr3/claims.php';
require_once APP_ROOT . '/app/Support/hr3/claims-lock.php';

if (isset($_GET['reset']) && $_GET['reset'] == 1) {
    unset($_SESSION['created_claim_id']);
    hr_redirect(hr_self());
}

$lock = hr3c_lock();
if ($lock['open'] && hr3c_amounts_post()) {
    hr_redirect(hr_self(array_filter(['claim_id' => (string) ($_SESSION['created_claim_id'] ?? '')])));
}

// The claim being worked on: from the form, the address, or the one just created (in that order). Opening another
// claim from the address forgets the one in the session.
$claimIdFromUrl = $_GET['claim_id'] ?? null;
$claimIdFromSession = $_SESSION['created_claim_id'] ?? null;
if ($claimIdFromUrl && $claimIdFromSession && $claimIdFromUrl !== $claimIdFromSession) {
    unset($_SESSION['created_claim_id']);
}
$claimId = $_POST['claim_id'] ?? $claimIdFromUrl ?? ($_SESSION['created_claim_id'] ?? null);
if ($claimId && !isset($_SESSION['created_claim_id'])) {
    $_SESSION['created_claim_id'] = $claimId;
}

// Create, add expenses and receipts, submit, endorse, approve, return, reject and cancel.
$claimAction = hr3c_handle_post((string) ($_SESSION['employee_id'] ?? ''));
if ($claimAction) {
    hr_flash($claimAction['ok'] ? 'success' : 'danger', $claimAction['message']);
    if (!empty($claimAction['redirect'])) {
        hr_redirect($claimAction['redirect']);
    }
    $back = (string) ($claimAction['claim_id'] ?? $claimId ?? '');
    hr_redirect(hr_self(array_filter(['claim_id' => $back])));
}
if (hr_is_post() && !$lock['open'] && !isset($_POST['verify_password'])) {
    hr_redirect(hr_self(array_filter(['claim_id' => (string) $claimId])));
}

// The claim as it is now, and only for someone allowed to see it.
$claimRules = $claimId ? hr3c_claim((string) $claimId) : null;
if ($claimId && (!$claimRules || !hr3c_can_view($claimRules))) {
    unset($_SESSION['created_claim_id']);
    $claimId = null;
    $claimRules = null;
}
$claims = new ClaimService();
$claim = $claimRules ? $claims->find((string) $claimId) : null;
$claimEditable = $claimRules ? hr3c_can_edit($claimRules) : false;
$claimButtons = $claimRules ? hr3c_actions($claimRules) : [];
$accessScope = hr_view_scope('claims.approve'); // 'all' may file for any employee

$myEmployeeId = (string) ($_SESSION['employee_id'] ?? '');
if ($lock['open']) {
    if ($claim) {
        $expenseRows = $claims->expenses((string) $claimId);
        $attachmentRows = $claims->attachments((string) $claimId);
        $names = $claims->deciderNames($claim);
        $expenseTypes = $claims->activeExpenseTypes();
    } else {
        $myClaims = $claims->claimsOf($myEmployeeId);
        $events = $claims->activeEvents();
        $currencies = $claims->activeCurrencies();
    }
}
$employeeOptions = $lock['open'] && !$claim && $accessScope === 'all' ? hr_employee_options('claims.approve', $_SESSION['employee_id'] ?? null) : '';
$verifiedByPassword = isset($_SESSION['verification_method']);
$filingDays = (int) hr_setting('claim_filing_days', 60);

require APP_ROOT . '/resources/views/hr3/claims/claims.php';
