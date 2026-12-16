<?php

namespace App\Hr1\Recruitment\Careers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Applicant accounts on the careers site: sign-up, email verification and password reset tokens. */
final class ApplicantAccountService
{
    public function emailTaken(string $email): bool
    {
        return DB::table('applicants')->where('email', $email)->exists();
    }

    /** @param array{first_name: string, middle_name?: ?string, last_name: string, phone?: ?string, password: string} $data */
    public function register(string $email, array $data): string
    {
        $id = (string) Str::uuid();
        DB::table('applicants')->insert(['applicant_id' => $id, 'email' => $email, 'password_hash' => Hash::make($data['password']),
            'first_name' => trim($data['first_name']), 'middle_name' => trim((string) ($data['middle_name'] ?? '')) ?: null, 'last_name' => trim($data['last_name']),
            'phone' => trim((string) ($data['phone'] ?? '')) ?: null, 'consent_accepted_at' => now(), 'created_at' => now()]);

        return $id;
    }

    /** Stores a new 24-hour verification token and returns it for the email link. */
    public function issueVerificationToken(string $applicantId): string
    {
        $token = bin2hex(random_bytes(32));
        DB::table('applicants')->where('applicant_id', $applicantId)->update([
            'verify_token_hash' => hash('sha256', $token), 'verify_expires_at' => now()->addDay()]);

        return $token;
    }

    /** Marks the email verified and uses the token up. Returns the applicant id, or null when the link is invalid or expired. */
    public function verifyEmail(string $token): ?string
    {
        $row = DB::table('applicants')->where('verify_token_hash', hash('sha256', $token))->where('verify_expires_at', '>', now())->first();
        if (! $row) {
            return null;
        }
        DB::table('applicants')->where('applicant_id', $row->applicant_id)->update(['email_verified_at' => now(), 'verify_token_hash' => null, 'verify_expires_at' => null]);

        return (string) $row->applicant_id;
    }

    /** Stores a new one-hour password reset token and returns it for the email link. */
    public function issueResetToken(string $applicantId): string
    {
        $token = bin2hex(random_bytes(32));
        DB::table('applicants')->where('applicant_id', $applicantId)->update(['reset_token_hash' => hash('sha256', $token), 'reset_expires_at' => now()->addHour()]);

        return $token;
    }

    public function resetTokenValid(string $token): bool
    {
        return $token !== '' && DB::table('applicants')->where('reset_token_hash', hash('sha256', $token))->where('reset_expires_at', '>', now())->exists();
    }

    /** Sets the new password, uses the token up and counts the email as verified. Returns the applicant id, or null when the link is invalid or expired. */
    public function resetPassword(string $token, string $password): ?string
    {
        $row = DB::table('applicants')->where('reset_token_hash', hash('sha256', $token))->where('reset_expires_at', '>', now())->first();
        if (! $row) {
            return null;
        }
        DB::table('applicants')->where('applicant_id', $row->applicant_id)->update(['password_hash' => Hash::make($password), 'reset_token_hash' => null, 'reset_expires_at' => null, 'email_verified_at' => $row->email_verified_at ?: now()]);

        return (string) $row->applicant_id;
    }
}
