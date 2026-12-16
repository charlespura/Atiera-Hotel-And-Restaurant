<?php

namespace App\Http\Requests\Hr4\Payroll;

use App\Hr4\Payroll\PayrollPeriodService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PayrollPeriodRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        if (! $this->isMethod('post')) {
            return [];
        }

        return match ($this->route()?->getActionMethod()) {
            'approve' => [
                'id' => ['required', 'string', 'max:36'],
                'confirm_unscheduled' => ['nullable', 'boolean'],
            ],
            'reopen' => ['id' => ['required', 'string', 'max:36']],
            default => [
                'action' => ['required', 'in:create,compute,release'],
                'id' => ['nullable', 'required_unless:action,create', 'string', 'max:36'],
                'run_type' => ['nullable', Rule::in([PayrollPeriodService::REGULAR, PayrollPeriodService::THIRTEENTH_MONTH])],
                'name' => ['nullable', 'string', 'max:128'],
                'year' => ['nullable', 'required_if:run_type,'.PayrollPeriodService::THIRTEENTH_MONTH, 'integer', 'min:2000', 'max:'.((int) date('Y') + 1)],
                'start_date' => ['exclude_if:run_type,'.PayrollPeriodService::THIRTEENTH_MONTH, 'nullable', 'required_if:action,create', 'date_format:Y-m-d'],
                'end_date' => ['exclude_if:run_type,'.PayrollPeriodService::THIRTEENTH_MONTH, 'nullable', 'required_if:action,create', 'date_format:Y-m-d', 'after_or_equal:start_date'],
                'pay_date' => ['nullable', 'required_if:action,create', 'date_format:Y-m-d'],
            ],
        };
    }
}
