<?php

namespace App\Http\Requests\Hr4\Loans;

use Illuminate\Foundation\Http\FormRequest;

final class LoanRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        if (! $this->isMethod('post')) {
            return [];
        }

        if ($this->routeIs('hr4.loans.my-loans')) {
            return [
                'action' => ['required', 'in:request,cancel'],
                'loan_id' => ['nullable', 'required_if:action,cancel', 'string', 'max:36'],
                'loan_type' => ['nullable', 'required_if:action,request', 'string', 'max:128'],
                'amount' => ['nullable', 'required_if:action,request', 'numeric', 'min:0.01', 'max:999999999999.99'],
                'installments' => ['nullable', 'required_if:action,request', 'integer', 'min:1'],
                'reason' => ['nullable', 'required_if:action,request', 'string', 'max:500'],
            ];
        }

        return [
            'action' => ['required', 'in:approve,reject,cancel,stop,add_government'],
            'loan_id' => ['nullable', 'required_unless:action,add_government', 'string', 'max:36'],
            'note' => ['nullable', 'required_if:action,stop', 'string', 'max:500'],
            'employee_id' => ['nullable', 'required_if:action,add_government', 'string', 'max:36'],
            'loan_type' => ['nullable', 'required_if:action,add_government', 'string', 'max:128'],
            'monthly_amortization' => ['nullable', 'required_if:action,add_government', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'months' => ['nullable', 'required_if:action,add_government', 'integer', 'between:1,60'],
            'start_date' => ['nullable', 'required_if:action,add_government', 'date_format:Y-m-d'],
            'reference_no' => ['nullable', 'required_if:action,add_government', 'string', 'max:128'],
        ];
    }
}
