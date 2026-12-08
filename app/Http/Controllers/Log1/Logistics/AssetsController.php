<?php

/**
 * LOG1 Assets and maintenance.
 *   asset.view (own / department / all): see assets issued to me, my department's, or all.
 *   asset.manage:        register assets, issue them to employees and take them back. Assets still issued to
 *                        an employee block their HR4 Logistics clearance until returned.
 *   maintenance.request: report a broken asset or room item (work order).
 *   maintenance.manage:  assign, work on and complete work orders; use parts from a storeroom
 *                        (FIN: Dr 5300 Repairs and maintenance, Cr inventory); preventive maintenance.
 * (/log1/logistics/assets.php through public/router.php, which signs the user in first.)
 * The rules are in app/Log1/Logistics/AssetService.php; the page is resources/views/log1/logistics/assets.php.
 */

use Atiera\Log1\Logistics\AssetService;

require_once APP_ROOT . '/app/Hr3/Staffing/workforce.php'; // LOG1 helpers + HR3 leave and shift check for technicians
hr_require_any('asset.view', 'asset.manage', 'maintenance.request', 'maintenance.manage');

const ASSET_STATUSES = AssetService::STATUSES;
const WO_PRIORITIES = AssetService::PRIORITIES;
$me = hr_me();
$canManage = hr_can('asset.manage');
$canMaintain = hr_can('maintenance.manage');

$assetService = new AssetService();

function asset_load(?string $id): ?array
{
    return (new AssetService())->find($id);
}

function wo_load(?string $id): ?array
{
    return (new AssetService())->workOrder($id);
}

/** May the user see this asset? */
function asset_visible(array $asset): bool
{
    return hr_can('asset.manage') || hr_can('asset.view', ['employee_id' => $asset['employee_id'], 'department_id' => $asset['department_id']]) || hr_can('maintenance.manage');
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'register'];
    try {
        if ($action === 'asset_save') {
            hr_require('asset.manage');
            $id = $assetService->save(hr_in('asset_id'), [
                'name' => hr_in('name'), 'category' => hr_in('category'), 'serial_no' => hr_in('serial_no'), 'location' => hr_in('location'),
                'department_id' => hr_in('department_id'), 'supplier_id' => hr_in('supplier_id'), 'po_id' => hr_in('po_id'),
                'purchase_date' => hr_date_in('purchase_date'), 'cost' => hr_num('cost'), 'useful_life_months' => hr_in('useful_life_months'),
                'item_condition' => hr_in('item_condition'), 'maintenance_every_days' => hr_in('maintenance_every_days'),
                'next_maintenance' => hr_date_in('next_maintenance'), 'notes' => hr_in('notes'), 'status' => hr_in('status'),
            ]);
            hr_flash('success', 'Asset saved.');
            $back = ['tab' => 'register', 'id' => $id];
        }

        if (in_array($action, ['issue', 'return'], true)) {
            hr_require('asset.manage');
            $back = ['tab' => 'register', 'id' => hr_in('asset_id')];
            $asset = $assetService->active(hr_in('asset_id'));
            if ($action === 'issue') {
                $name = $assetService->issue($asset, hr_in('employee_id'), hr_in('note'), $me);
                hr_flash('success', $asset['asset_tag'] . ' issued to ' . $name . '.');
            } else {
                $condition = $assetService->takeBack($asset, hr_in('return_condition'), hr_in('note'), $me);
                hr_flash($condition === 'Lost' ? 'warning' : 'success', $asset['asset_tag'] . ($condition === 'Lost'
                    ? ' recorded as lost. Add the value to the employee\'s final pay deductions in Separation if it applies.' : ' returned by ' . $asset['holder'] . '.'));
            }
        }

        if ($action === 'wo_create') {
            hr_require('maintenance.request');
            [$id, $no] = $assetService->createWorkOrder(hr_in('asset_id'), hr_in('issue'), hr_in('location'), hr_in('type'), hr_in('priority'), $canMaintain, $_SESSION['department_id'] ?? null, $me);
            hr_flash('success', "$no sent to maintenance.");
            $back = ['tab' => 'maintenance', 'id' => $id];
        }

        if (in_array($action, ['wo_update', 'wo_parts', 'wo_done', 'wo_cancel'], true)) {
            hr_require('maintenance.manage');
            $back = ['tab' => 'maintenance', 'id' => hr_in('wo_id')];
            $wo = $assetService->openWorkOrder(hr_in('wo_id'));
            if ($action === 'wo_update') {
                $warning = $assetService->assign($wo, hr_in('assigned_to'), hr_in('priority'));
                if ($warning) {
                    hr_flash('warning', $warning);
                }
                hr_flash('success', $wo['wo_no'] . ' is in progress.');
            }
            if ($action === 'wo_parts') {
                $qty = erp_number(hr_in('qty'));
                [$item, $value] = $assetService->useParts($wo, hr_in('item_id'), hr_in('storeroom_id'), $qty, $_SESSION['department_id'] ?? null);
                hr_flash('success', log_qty($qty) . ' ' . $item['unit'] . ' of ' . $item['name'] . ' used (' . hr_money($value) . ', charged to repairs).');
            }
            if ($action === 'wo_done' || $action === 'wo_cancel') {
                $assetService->close($wo, $action === 'wo_done', hr_in('resolution'));
                hr_flash('success', $wo['wo_no'] . ($action === 'wo_done' ? ' completed.' : ' cancelled.'));
            }
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$tabs = [];
if (hr_can('asset.view') || $canManage) {
    $tabs['register'] = [hr_scope('asset.view') === 'own' && !$canManage ? 'My assets' : 'Assets', null];
}
if (hr_can('maintenance.request') || $canMaintain) {
    $tabs['maintenance'] = ['Work orders', $canMaintain ? $assetService->openWorkOrderCount() : null];
}
if ($canMaintain) {
    $tabs['preventive'] = ['Preventive maintenance', $assetService->dueCount()];
}
$tab = erp_current_tab($tabs);
$editing = $canManage && hr_get('edit') !== '' ? (hr_get('edit') === 'new' ? ['po_id' => hr_get('po')] : $assetService->find(hr_get('edit'))) : null;
if ($editing && !empty($editing['po_id']) && empty($editing['asset_id'])) {
    $po = $assetService->orderDefaults($editing['po_id']);
    $editing += $po ? ['supplier_id' => $po['supplier_id'], 'department_id' => $po['department_id'], 'purchase_date' => $po['order_date']] : [];
}
$employeeOptions = static fn () => hr_employee_options();
$assetPick = static fn ($selected = null) => hr_options_map($assetService->pickList(), $selected, true, 'No specific asset');

require APP_ROOT . '/resources/views/log1/logistics/assets.php';
