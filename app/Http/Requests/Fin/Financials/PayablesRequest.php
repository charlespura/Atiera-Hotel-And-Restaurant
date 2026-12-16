<?php

namespace App\Http\Requests\Fin\Financials;

use App\Fin\Financials\VoucherRelease;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PayablesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ability = match ($this->route()?->getActionMethod()) {
            'billPurchaseOrder' => 'payables.manage',
            'billDirect' => 'payables.manage',
            'voidBill' => 'payables.manage',
            'reject' => 'disbursement.approve',
            'resubmit' => 'payables.manage',
            'release' => 'disbursement.release',
            default => null,
        };

        return $ability === null || ($this->user()?->can($ability) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return match ($this->route()?->getActionMethod()) {
            'billPurchaseOrder' => [
                'po_id' => ['required', 'string', 'max:36'],
                'supplier_invoice_no' => ['required', 'string', 'max:64'],
                'invoice_date' => ['required', 'date_format:Y-m-d'],
                'net_amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            ],
            'billDirect' => [
                'supplier_id' => ['required', 'string', 'max:36'],
                'department_id' => ['required', 'string', 'max:36'],
                'account_code' => ['required', 'string', 'max:10'],
                'supplier_invoice_no' => ['required', 'string', 'max:64'],
                'invoice_date' => ['required', 'date_format:Y-m-d'],
                'net_amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
                'description' => ['required', 'string', 'max:255'],
                'training_session_id' => ['nullable', 'string', 'max:36'],
                'override_reason' => ['nullable', 'string', 'max:500'],
                'vat' => ['nullable', 'boolean'],
            ],
            'voidBill' => [
                'reason' => ['required', 'string', 'max:200'],
            ],
            'reject' => [
                'note' => ['required', 'string', 'max:500'],
            ],
            'resubmit' => [
                'note' => ['nullable', 'string', 'max:500'],
            ],
            'release' => [
                'method' => ['nullable', Rule::in(VoucherRelease::METHODS)],
                'cash_account' => ['nullable', 'string', 'max:10'],
                'reference_no' => ['nullable', Rule::requiredIf($this->input('method') !== 'Cash'), 'string', 'max:64'],
            ],
            default => [],
        };
    }
}
