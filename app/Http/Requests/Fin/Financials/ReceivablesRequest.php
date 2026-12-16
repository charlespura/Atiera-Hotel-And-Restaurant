<?php

namespace App\Http\Requests\Fin\Financials;

use App\Fin\Financials\ReceivablesService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReceivablesRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return match ($this->route()?->getActionMethod()) {
            'saveCustomer' => [
                'customer_id' => ['nullable', 'string', 'max:36'],
                'name' => ['required', 'string', 'max:160'],
                'type' => ['required', 'string', 'max:64'],
                'contact_person' => ['nullable', 'string', 'max:128'],
                'email' => ['nullable', 'email:rfc', 'max:128'],
                'phone' => ['nullable', 'string', 'max:40'],
                'address' => ['nullable', 'string', 'max:255'],
                'tin' => ['nullable', 'string', 'max:20'],
                'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
                'terms_days' => ['nullable', 'integer', 'between:0,180'],
                'is_active' => ['nullable', 'boolean'],
            ],
            'storeInvoice' => [
                'customer_id' => ['required', 'string', 'max:36'],
                'invoice_date' => ['required', 'date_format:Y-m-d'],
                'due_date' => ['nullable', 'date_format:Y-m-d'],
                'description' => ['required', 'string', 'max:255'],
                'vat' => ['nullable', 'boolean'],
                'lines' => ['required', 'array', 'min:1', 'max:10'],
                'lines.*' => ['array:description,account,department_id,amount'],
                'lines.*.description' => ['nullable', 'required_with:lines.*.amount', 'string', 'max:255'],
                'lines.*.amount' => ['nullable', 'required_with:lines.*.description', 'numeric', 'min:0.01', 'max:999999999999.99'],
                'lines.*.account' => ['nullable', 'required_with:lines.*.description,lines.*.amount', 'string', 'max:10'],
                'lines.*.department_id' => ['nullable', 'string', 'max:36'],
            ],
            'voidInvoice' => [
                'reason' => ['required', 'string', 'max:200'],
            ],
            'collect' => [
                'invoice_id' => ['nullable', 'string', 'max:36', 'exists:fin_invoices,invoice_id'],
                'customer_id' => ['nullable', 'required_without:invoice_id', 'string', 'max:36'],
                'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
                'method' => ['nullable', Rule::in(ReceivablesService::COLLECTION_METHODS)],
                'received_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
                'reference_no' => ['nullable', 'required_if:method,Check,Bank transfer,Card,E-wallet', 'string', 'max:64'],
                'deposit_account' => ['nullable', 'string', 'max:10'],
                'notes' => ['nullable', 'string', 'max:255'],
            ],
            default => [],
        };
    }
}
