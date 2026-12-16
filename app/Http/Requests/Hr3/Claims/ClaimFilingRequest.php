<?php

namespace App\Http\Requests\Hr3\Claims;

use App\Hr3\Claims\ClaimsLock;
use Illuminate\Foundation\Http\FormRequest;

final class ClaimFilingRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(ClaimsLock $lock): array
    {
        if (! $this->isMethod('post') || $this->boolean('reset')) {
            return [];
        }

        if ($this->has('verify_password')) {
            return ['user_password' => ['nullable', 'string', 'max:1024']];
        }

        if (! $lock->open($this)) {
            return [];
        }

        if ($this->has('amounts')) {
            return [
                'amounts' => ['required', 'in:reveal,hide'],
                'money_password' => ['nullable', 'string', 'max:1024'],
            ];
        }

        return [
            'action' => ['required', 'in:create,add_expense,add_attachment,submit,endorse,approve,return,reject,cancel'],
            'claim_id' => ['nullable', 'required_unless:action,create', 'string', 'max:64'],
            'employee_id' => ['nullable', 'string', 'max:36'],
            'event_type_id' => ['nullable', 'string', 'max:36'],
            'currency_code' => ['nullable', 'regex:/^[A-Za-z]{3}$/'],
            'remarks' => ['nullable', 'string', 'max:5000'],
            'expense_type_id' => ['nullable', 'required_if:action,add_expense', 'string', 'max:36'],
            'expense_date' => ['nullable', 'required_if:action,add_expense', 'date_format:Y-m-d'],
            'amount' => ['nullable', 'required_if:action,add_expense', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'file' => ['exclude_unless:action,add_attachment', 'required', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png'],
            'description' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'required_if:action,return,reject,cancel', 'string', 'max:1000'],
        ];
    }
}
