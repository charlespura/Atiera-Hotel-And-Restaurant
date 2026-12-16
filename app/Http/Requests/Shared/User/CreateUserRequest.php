<?php

namespace App\Http\Requests\Shared\User;

use App\Models\User;
use App\Shared\User\UserAccounts;
use Illuminate\Foundation\Http\FormRequest;

final class CreateUserRequest extends FormRequest
{
    public function authorize(UserAccounts $accounts): bool
    {
        $user = $this->user();

        return $user instanceof User && $accounts->creatorScope($user) !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'action' => ['nullable', 'in:create,bulk'],
            'employee_id' => ['exclude_if:action,bulk', 'required', 'string', 'max:64'],
            'employee_ids' => ['exclude_unless:action,bulk', 'required', 'array', 'max:50'],
            'employee_ids.*' => ['required', 'string', 'max:64'],
            'username' => ['exclude_if:action,bulk', 'required', 'regex:/^[a-zA-Z0-9._-]{3,32}$/'],
            'email' => ['exclude_if:action,bulk', 'nullable', 'email:rfc', 'max:255'],
            'role_ids' => ['required', 'array'],
            'role_ids.*' => ['required', 'string', 'max:64'],
            'method' => ['nullable', 'in:invite,otp'],
        ];
    }

    protected function getRedirectUrl(): string
    {
        return route('shared.user.create-user', $this->input('action') === 'bulk' ? ['mode' => 'bulk'] : []);
    }
}
