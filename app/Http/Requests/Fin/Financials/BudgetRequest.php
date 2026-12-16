<?php

namespace App\Http\Requests\Fin\Financials;

use Illuminate\Foundation\Http\FormRequest;

final class BudgetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('budget.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return match ($this->route()?->getActionMethod()) {
            'store' => [
                'year' => ['nullable', 'integer', 'between:2020,2100'],
                'department_id' => ['required', 'string', 'max:36'],
                'account_code' => ['required', 'string', 'max:10'],
                'amount' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
                'notes' => ['nullable', 'string', 'max:255'],
            ],
            'copy' => [
                'year' => ['nullable', 'integer', 'between:2020,2100'],
            ],
            default => [],
        };
    }
}
