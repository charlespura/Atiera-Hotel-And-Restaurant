<?php

use App\Support\RateLimit;
use Illuminate\Support\Facades\RateLimiter;

test('the rate limit allows max attempts per address, then blocks until the window ends', function () {
    foreach (range(1, 3) as $attempt) {
        expect(RateLimit::hit('demo', 3, 60, '10.0.0.1'))->toBeFalse();
    }

    expect(RateLimit::hit('demo', 3, 60, '10.0.0.1'))->toBeTrue()
        ->and(RateLimit::hit('demo', 3, 60, '10.0.0.2'))->toBeFalse()
        ->and(RateLimit::hit('other', 3, 60, '10.0.0.1'))->toBeFalse();

    $this->travel(61)->seconds();

    expect(RateLimit::hit('demo', 3, 60, '10.0.0.1'))->toBeFalse();
});

test('the rate limit counts a missing address as one shared address', function () {
    expect(RateLimit::hit('demo', 1, 60, ''))->toBeFalse()
        ->and(RateLimit::hit('demo', 1, 60, ''))->toBeTrue();
});

test('the rate limit lets the request through when the counter breaks', function () {
    RateLimiter::shouldReceive('tooManyAttempts')->andThrow(new RuntimeException('cache down'));

    expect(RateLimit::hit('demo', 1, 60, '10.0.0.1'))->toBeFalse();
});
