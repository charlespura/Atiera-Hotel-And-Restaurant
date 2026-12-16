<?php

namespace App\Http\Requests\Fin\Financials;

use App\Fin\Financials\LedgerService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class LedgerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ability = match ($this->route()?->getActionMethod()) {
            'store' => 'ledger.post',
            'saveAccount' => 'ledger.approve',
            'reverse' => 'ledger.approve',
            default => null,
        };

        return $ability === null || ($this->user()?->can($ability) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return match ($this->route()?->getActionMethod()) {
            'store' => [
                'entry_date' => ['required', 'date_format:Y-m-d'],
                'description' => ['required', 'string', 'max:255'],
                'lines' => ['required', 'array', 'min:2', 'max:20'],
                'lines.*' => ['array:account,department_id,debit,credit,memo'],
                'lines.*.account' => ['nullable', 'required_with:lines.*.debit,lines.*.credit', 'string', 'max:10'],
                'lines.*.department_id' => ['nullable', 'string', 'max:36'],
                'lines.*.debit' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
                'lines.*.credit' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
                'lines.*.memo' => ['nullable', 'string', 'max:255'],
            ],
            'saveAccount' => [
                'account_code' => ['required', 'regex:/^\d{4,10}$/'],
                'name' => ['required', 'string', 'max:128'],
                'type' => ['required', Rule::in(LedgerService::ACCOUNT_TYPES)],
                'is_cash' => ['nullable', 'boolean'],
                'is_active' => ['nullable', 'boolean'],
                'description' => ['nullable', 'string', 'max:255'],
            ],
            'reverse' => [
                'reason' => ['required', 'string', 'max:200'],
            ],
            default => [],
        };
    }
}
