<?php

/**
 * CORE2 Point of sale.
 *   pos.use:       open orders (dine-in at a table, take-out, room service), add dishes, send them to the
 *                  kitchen, mark them served, and close the bill: cash (with change), card, e-wallet, or charge
 *                  to an in-house guest's room (CORE1 folio). Closing posts revenue and cost of sales to FIN and
 *                  takes the recipe ingredients out of the outlet's LOG1 storeroom (app/Support/core2/core2.php).
 *   pos.supervise: discounts, voiding dishes already sent and whole orders (with a reason), sales report.
 * Guests' QR orders (core2/restaurant/qr.php) are added to the same bills once a server accepts them; their dishes
 * are marked "QR" and the bill shows "QR order" when the guest's order opened it.
 * (/core2/restaurant/pos.php through public/router.php, which signs the user in first.)
 * The rules are in app/Core2/Restaurant/PosService.php; the page is resources/views/core2/restaurant/pos.php.
 */

use Atiera\Core2\Restaurant\PosService;

require_once APP_ROOT . '/app/Support/core1/site.php'; // CORE2 helpers + dish photos
require_once APP_ROOT . '/app/Support/system/manager-approval.php';
hr_require_any('pos.use', 'pos.supervise');

$me = hr_me();
$canSupervise = hr_can('pos.supervise');

/** Used by the view's manager action report. */
function rest_manager_action_report(string $day): array
{
    return PosService::managerActionReport($day);
}

$pos = new PosService();
$outlets = $pos->outlets();
$outletId = hr_in('outlet') ?: ($outlets[0]['outlet_id'] ?? '');

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('pos.use');
    $action = hr_in('action');
    $back = ['outlet' => $outletId];
    $managerApproval = static fn (): array => hr_manager_override_require('pos.supervise');
    try {
        if ($action === 'open') {
            [$id, $isNew] = $pos->open($outletId, ['order_type' => hr_in('order_type'), 'table_id' => hr_in('table_id'), 'reservation_id' => hr_in('reservation_id'),
                'guest_name' => hr_in('guest_name'), 'covers' => hr_in('covers', '1')], $me);
            if (!$isNew) {
                hr_redirect(hr_self(['outlet' => $outletId, 'order' => $id]));
            }
            $back['order'] = $id;
        } else {
            $order = $pos->order(hr_in('order_id'));
            if (!$order) {
                throw new RuntimeException('Order not found.');
            }
            $back['order'] = $order['order_id'];
            if ($order['status'] !== 'Open') {
                throw new RuntimeException('This order is closed.');
            }
            $reason = mb_substr(hr_in('reason'), 0, 255);
            switch ($action) {
                case 'add':
                    $pos->add($order, hr_in('menu_item_id'), hr_in('qty', '1'), hr_in('notes'));
                    break;
                case 'remove':
                    $pos->remove($order, hr_in('line_id'));
                    break;
                case 'send':
                    $sent = $pos->send($order);
                    hr_flash($sent ? 'success' : 'info', $sent ? "$sent dish(es) sent to the kitchen." : 'Nothing new to send.');
                    break;
                case 'served':
                    $pos->served($order);
                    break;
                case 'void_line':
                    $pos->voidLine($order, hr_in('line_id'), $reason, $me['user_id'], $managerApproval);
                    break;
                case 'discount':
                    $amount = $pos->discount($order, hr_in('kind'), hr_in('value'), $reason, $me['user_id'], $managerApproval);
                    hr_flash('success', 'Discount of ' . hr_money($amount) . ' applied.');
                    break;
                case 'pay':
                    $closed = $pos->close($order, 'pay', ['method' => hr_in('method'), 'tendered' => erp_number(hr_in('tendered')), 'reference' => hr_in('reference'), 'cash_account' => hr_in('cash_account') ?: null]);
                    hr_flash('success', $closed['order_no'] . ' paid: ' . hr_money($closed['total']) . ($closed['payment_method'] === 'Cash' ? ' · change ' . hr_money((float) $closed['amount_tendered'] - (float) $closed['total']) : '') . '.');
                    if ($closed['stock_note']) {
                        hr_flash('warning', $closed['stock_note'] . '. The storekeeper was told.');
                    }
                    break;
                case 'room':
                    $closed = $pos->close($order, 'room', ['reservation_id' => hr_in('reservation_id') ?: $order['reservation_id']]);
                    hr_flash('success', $closed['order_no'] . ' charged to room ' . $closed['room_no'] . ': ' . hr_money($closed['total']) . '.');
                    break;
                case 'void_order':
                    $pos->voidOrder($order, $reason, $me['user_id'], $managerApproval);
                    hr_flash('info', $order['order_no'] . ' voided.');
                    unset($back['order']);
                    break;
            }
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$tabs = ['floor' => ['Tables and orders', $pos->openCount($outletId)]];
if ($canSupervise) {
    $tabs['sales'] = ['Sales', null];
}
$tab = erp_current_tab($tabs);
$order = hr_get('order') !== '' ? rest_order(hr_get('order')) : null;
$menu = $pos->menu();
$photos = site_menu_photo_urls(array_column($menu, 'menu_item_id'));
$menuOptions = '';
$group = null;
foreach ($menu as $m) {
    if ($m['category'] !== $group) {
        $menuOptions .= ($group !== null ? '</optgroup>' : '') . '<optgroup label="' . hr_e($m['category']) . '">';
        $group = $m['category'];
    }
    $menuOptions .= '<option value="' . hr_e($m['menu_item_id']) . '" data-photo="' . hr_e($photos[$m['menu_item_id']] ?? '') . '">' . hr_e($m['name'] . ' · ' . hr_money($m['price'])) . '</option>';
}
$menuOptions .= $group !== null ? '</optgroup>' : '';
$lines = $order ? rest_lines($order['order_id']) : [];

require APP_ROOT . '/resources/views/core2/restaurant/pos.php';
