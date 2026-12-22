<?php

namespace App\Http\Requests\Shared\User;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class PrivacyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Each question can be answered on its own; a request with neither is refused for both.
        return [
            'acknowledge' => [$this->has('face') ? 'sometimes' : 'required', 'accepted'],
            'face' => [$this->has('acknowledge') ? 'sometimes' : 'required', 'in:yes,no'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'acknowledge.*' => __('Please confirm that you have read the privacy notice.'),
            'face.*' => __('Please choose yes or no for face recognition.'),
        ];
    }
}
