<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

final class Applicant extends Authenticatable
{
    protected $table = 'applicants';

    protected $primaryKey = 'applicant_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $hidden = ['password_hash', 'verify_token_hash', 'reset_token_hash'];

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
