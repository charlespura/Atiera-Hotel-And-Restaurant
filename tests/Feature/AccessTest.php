<?php

use App\Models\User;
use App\Support\Access;

test('access scope filters reject unsafe SQL aliases', function () {
    expect(fn () => app(Access::class)->scopeWhere(new User(), 'leave.approve', 'e; DROP TABLE users'))
        ->toThrow(InvalidArgumentException::class);
});