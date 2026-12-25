<?php

namespace App\Http\Requests\Log1\Logistics;

use Illuminate\Foundation\Http\FormRequest;

final class StorePurchaseRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'department_id' => ['nullable', 'string', 'max:36'],
            'purpose' => ['required', 'string', 'max:255'],
            'needed_by' => ['nullable', 'date'],
            'helpdesk_ticket_id' => ['nullable', 'string', 'max:36'],
            'lines' => ['required', 'array', 'min:1', 'max:20'],
            'lines.*.item_id' => ['nullable', 'string', 'max:36'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.unit' => ['nullable', 'string', 'max:16'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0', 'max:10000000'],
            'lines.*.cost' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'lines.*.account' => ['nullable', 'string', 'max:10'],
        ];
    }
}
