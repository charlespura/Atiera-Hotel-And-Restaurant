<?php

namespace App\Http\Requests\Log1\Logistics;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Checks the shape of the supplier forms (type and length). SupplierService still checks the name, email,
 * category, TIN and status rules and returns those as the page message.
 */
final class SupplierRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return match ($this->route()?->getActionMethod()) {
            'store' => [
                'supplier_id' => ['nullable', 'string', 'max:36'],
                'name' => ['nullable', 'string', 'max:160'],
                'email' => ['nullable', 'string', 'max:128'],
                'category' => ['nullable', 'string', 'max:64'],
                'tin' => ['nullable', 'string', 'max:32'],
                'contact_person' => ['nullable', 'string', 'max:128'],
                'phone' => ['nullable', 'string', 'max:40'],
                'address' => ['nullable', 'string', 'max:255'],
                'vat_registered' => ['nullable', 'in:0,1'],
                'ewt_rate' => ['nullable', 'numeric', 'min:0', 'max:1'],
                'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:3650'], // the service keeps it to 0-180 days, as before,
            ],
            'review' => [
                'status' => ['nullable', 'string', 'max:32'],
                'status_note' => ['nullable', 'string', 'max:500'],
            ],
            default => [],
        };
    }
}
