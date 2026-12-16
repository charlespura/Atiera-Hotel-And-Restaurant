<?php

namespace App\Http\Requests\Log1\Logistics;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class OrderRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return match ($this->route()?->getActionMethod()) {
            'saveQuote' => [
                'supplier_id' => ['required', 'string', 'max:36'],
                'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
                'delivery_days' => ['nullable', 'integer', 'between:0,65535'],
                'notes' => ['nullable', 'string', 'max:255'],
            ],
            'store' => [
                'supplier_id' => ['required', 'string', 'max:36'],
                'expected_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
                'notes' => ['nullable', 'string', 'max:500'],
                'qty' => ['required', 'array'],
                'qty.*' => ['nullable', 'numeric', 'min:0', 'max:999999999.999'],
                'price' => ['required', 'array'],
                'price.*' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            ],
            'review' => [
                'decision' => ['required', 'in:approve,reject'],
                'note' => ['nullable', 'required_if:decision,reject', 'string', 'max:500'],
            ],
            'cancel' => ['note' => ['required', 'string', 'max:500']],
            'receive' => [
                'storeroom_id' => ['required', 'string', 'max:36', Rule::exists('storerooms', 'storeroom_id')->where('is_active', 1)],
                'received_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
                'receive' => ['required', 'array'],
                'receive.*' => ['nullable', 'numeric', 'min:0', 'max:999999999.999'],
                'delivery_receipt_no' => ['nullable', 'string', 'max:64'],
                'quality_rating' => ['nullable', 'integer', 'between:1,5'],
                'notes' => ['nullable', 'string', 'max:255'],
            ],
            default => [],
        };
    }
}
