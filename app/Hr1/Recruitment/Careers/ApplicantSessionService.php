<?php

namespace App\Hr1\Recruitment\Careers;

use App\Models\Applicant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;

/** Applicant authentication uses its own opaque ATIERA_CAREERS cookie, separate from staff login. */
final class ApplicantSessionService
{
    public const COOKIE = 'ATIERA_CAREERS';

    public const IDLE_SECONDS = 900;

    public function resolve(?string $token): ?Applicant
    {
        if (! is_string($token) || strlen($token) !== 64 || ! ctype_xdigit($token)) {
            return null;
        }

        $cacheKey = $this->cacheKey($token);
        $applicantId = Cache::get($cacheKey);
        if (! is_string($applicantId) || $applicantId === '') {
            return null;
        }

        $applicant = Applicant::query()->find($applicantId);
        if (! $applicant) {
            Cache::forget($cacheKey);
        }

        return $applicant;
    }

    public function touch(Request $request): ?Applicant
    {
        $token = $request->cookie(self::COOKIE);
        $applicant = $this->resolve(is_string($token) ? $token : null);
        if ($applicant && is_string($token)) {
            Cache::put($this->cacheKey($token), $applicant->applicant_id, self::IDLE_SECONDS);
            Cookie::queue(cookie(self::COOKIE, $token, 15, '/careers', null, $request->isSecure(), true, false, 'lax'));
        } elseif ($token) {
            Cookie::queue(Cookie::forget(self::COOKIE, '/careers'));
        }

        return $applicant;
    }

    public function start(Request $request, Applicant $applicant): void
    {
        $this->end($request);
        $token = bin2hex(random_bytes(32));
        Cache::put($this->cacheKey($token), $applicant->applicant_id, self::IDLE_SECONDS);
        Cookie::queue(cookie(self::COOKIE, $token, 15, '/careers', null, $request->isSecure(), true, false, 'lax'));
    }

    public function end(Request $request): void
    {
        $token = $request->cookie(self::COOKIE);
        if (is_string($token) && strlen($token) === 64 && ctype_xdigit($token)) {
            Cache::forget($this->cacheKey($token));
        }
        Cookie::queue(Cookie::forget(self::COOKIE, '/careers'));
    }

    private function cacheKey(string $token): string
    {
        return 'applicant-session:'.hash('sha256', $token);
    }
}
