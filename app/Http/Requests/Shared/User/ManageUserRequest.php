<?php

namespace App\Http\Requests\Shared\User;

use App\Shared\User\ProfileService;
use App\Support\Access;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ManageUserRequest extends FormRequest
{
    public function authorize(Access $access): bool
    {
        return $access->scope($this->user(), 'user.manage') === 'all';
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'in:invite,otp,disable,enable,update,delete'],
            'user_id' => ['required', 'string', 'max:64'],
            'first_name' => ['exclude_unless:action,update', 'nullable', 'string', 'max:100'],
            'last_name' => ['exclude_unless:action,update', 'nullable', 'string', 'max:100'],
            'phone' => ['exclude_unless:action,update', 'nullable', 'regex:/^\d{11}$/'],
            'address' => ['exclude_unless:action,update', 'nullable', 'string', 'max:500'],
            'timezone' => ['exclude_unless:action,update', 'nullable', Rule::in(ProfileService::timezones())],
            'locale' => ['exclude_unless:action,update', 'nullable', 'string', 'max:10'],
            'reference_image' => ['exclude_unless:action,update', 'nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp'],
        ];
    }

    public function messages(): array
    {
        return ['phone.regex' => 'Enter an 11-digit phone number, such as 09171234567.'];
    }
}
