<?php

namespace App\Http\Requests\Core1\Hotel;

use App\Core1\Hotel\SeniorPwdDiscount;
use Illuminate\Validation\Rule;

/** What the senior citizen / PWD form sends, for a stay (front desk) and a restaurant bill (POS). */
final class SeniorPwdPeople
{
    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'sharing' => ['required', 'integer', 'min:1', 'max:60'],
            'people' => ['nullable', 'array', 'max:20'],
            'people.*.person_id' => ['nullable', 'string', 'max:36'],
            'people.*.kind' => ['required', Rule::in(SeniorPwdDiscount::KINDS)],
            'people.*.full_name' => ['required', 'string', 'max:160'],
            'people.*.id_no' => ['nullable', 'required_without:people.*.person_id', 'string', 'max:60'],
        ];
    }
}
