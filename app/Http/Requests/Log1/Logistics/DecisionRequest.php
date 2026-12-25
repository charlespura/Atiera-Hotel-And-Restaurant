<?php

namespace App\Http\Requests\Log1\Logistics;

use Illuminate\Foundation\Http\FormRequest;

final class DecisionRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
