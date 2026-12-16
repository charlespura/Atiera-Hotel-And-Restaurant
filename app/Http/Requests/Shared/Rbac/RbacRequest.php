<?php

namespace App\Http\Requests\Shared\Rbac;

use App\Shared\Rbac\RbacService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RbacRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (! $this->isMethod('post')) {
            return true;
        }

        $ability = match ($this->route()?->getActionMethod()) {
            'roles' => 'rbac.manage',
            'matrix' => 'rbac.manage',
            default => null,
        };

        return $ability === null || ($this->user()?->can($ability) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        if (! $this->isMethod('post')) {
            return [];
        }

        return match ($this->route()?->getActionMethod()) {
            'roles' => [
                'action' => ['required', 'in:create,rename,describe,delete'],
                'role_id' => ['nullable', 'required_unless:action,create', 'string', 'max:64'],
                'name' => ['nullable', 'required_if:action,create,rename', 'string', 'max:64'],
                'description' => ['nullable', 'string', 'max:255'],
            ],
            'matrix' => [
                'role_id' => ['required', 'string', 'max:64'],
                'scope' => ['present', 'array'],
                'scope.*' => ['nullable', Rule::in(RbacService::SCOPES)],
            ],
            'assignments' => [
                'action' => ['required', 'in:add,remove'],
                'user_id' => ['required', 'string', 'max:64'],
                'role_id' => ['required', 'string', 'max:64'],
            ],
            default => [],
        };
    }
}
