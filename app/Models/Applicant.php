<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A person with an account on the careers site.
 *
 * @property string $applicant_id
 * @property string $email
 * @property string $password_hash
 * @property \Illuminate\Support\Carbon|null $email_verified_at
 * @property string $first_name
 * @property string|null $middle_name
 * @property string $last_name
 * @property string|null $phone
 * @property string|null $dob
 * @property string|null $gender
 * @property string|null $address
 * @property string|null $resume_path
 * @property string|null $resume_name
 * @property string|null $resume_updated_at
 * @property string|null $cover_letter_path
 * @property string|null $cover_letter_name
 * @property string|null $cover_letter_text
 * @property string|null $saved_answers
 */
final class Applicant extends Authenticatable
{
    protected $table = 'applicants';

    protected $primaryKey = 'applicant_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $hidden = ['password_hash', 'verify_token_hash', 'reset_token_hash'];

    /** The applicant signed in on this request, or null. */
    public static function current(): ?self
    {
        $applicant = auth('applicant')->user();

        return $applicant instanceof self ? $applicant : null;
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'consent_accepted_at' => 'datetime',
        ];
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function getAuthPassword(): string
    {
        return (string) $this->password_hash;
    }
}
