<?php

/** One scenario, run unchanged against the legacy workflow and the Laravel workflow. */
return static function ($workflow, $types, callable $actor, array $people, string $name): array {
    $actor('owner');
    $types->save('', $types::clean(['expense_name' => $name, 'is_active' => '1', 'receipt_required' => '', 'max_amount' => '1000']));
    $type = array_values(array_filter($types->all(), static fn ($t) => $t['expense_name'] === $name))[0];
    $out = [];
    $result = $workflow->hr3c_create($people['owner']['employee_id'], null, 'PHP', 'Migration parity');
    $id = $result['claim_id'];
    $reference = $workflow->hr3c_claim($id)['reference_id'];
    $out[] = $workflow->hr3c_submit($id);
    $out[] = $workflow->hr3c_add_expense($id, $type['expense_type_id'], date('Y-m-d'), 'Travel', 17.23);
    $out[] = $workflow->hr3c_add_expense($id, $type['expense_type_id'], date('Y-m-d'), 'Duplicate', 17.23);
    $out[] = $workflow->hr3c_add_expense($id, $type['expense_type_id'], date('Y-m-d'), 'Over limit', 1001);
    $out[] = $workflow->hr3c_submit($id);
    $out[] = $workflow->hr3c_decide($id, 'approve');
    $actor('manager');
    $out[] = $workflow->hr3c_decide($id, 'approve');
    $out[] = $workflow->hr3c_decide($id, 'return', '');
    $out[] = $workflow->hr3c_decide($id, 'return', 'Fix detail');
    $actor('owner');
    $out[] = $workflow->hr3c_submit($id);
    $actor('manager');
    $out[] = $workflow->hr3c_decide($id, 'endorse');
    $out[] = $workflow->hr3c_decide($id, 'approve');
    $actor('finance');
    $out[] = $workflow->hr3c_decide($id, 'approve');
    $out[] = $workflow->hr3c_cancel($id, 'No');
    $claim = $workflow->hr3c_claim($id);
    $out[] = array_intersect_key($claim, array_flip(['status', 'employee_id', 'total_amount', 'endorsed_by', 'approved_by', 'return_note', 'currency_code']));
    $out[] = $types->delete($type['expense_type_id']);
    $out[] = $types->find($type['expense_type_id'])['is_active'];
    $normalize = static function ($value) use (&$normalize, $reference) {
        if (is_array($value)) {
            return array_map($normalize, $value);
        }
        return is_string($value) ? str_replace($reference, '<reference>', $value) : $value;
    };
    return $normalize($out);
};
