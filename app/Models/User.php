<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

final class User extends Authenticatable
{
    protected $table = 'users';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $authPasswordName = 'password_hash';

    protected $hidden = [
        'password_hash',
        'remember_token',
        'two_factor_secret',
        'face_token',
    ];

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class, 'user_id', 'user_id');
    }

    public function displayName(): string
    {
        $employee = $this->employee;

        return $employee
            ? trim($employee->first_name . ' ' . $employee->last_name)
            : $this->username;
    }
}
