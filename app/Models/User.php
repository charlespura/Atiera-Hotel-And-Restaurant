<?php

namespace App\Models;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\Request;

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

    /** The staff member of this request. Without one it answers like the auth middleware: go and sign in. */
    public static function signedIn(Request $request): self
    {
        $user = $request->user();
        if (! $user instanceof self) {
            throw new AuthenticationException;
        }

        return $user;
    }

    /** @return HasOne<Employee, $this> */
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
