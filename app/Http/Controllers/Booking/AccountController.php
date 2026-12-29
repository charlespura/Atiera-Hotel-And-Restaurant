<?php

namespace App\Http\Controllers\Booking;

use App\Core1\Booking\BookingSite;
use App\Core1\Booking\GuestAccounts;
use App\Core1\Booking\GuestLoyalty;
use App\Exceptions\RuleViolation;
use App\Support\Format;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The optional guest account (legacy public/booking/account.php): sign-up with a verified email, sign-in, password
 * reset, and a private page with the room and table requests made with that email and the guest's loyalty points.
 * Separate from staff accounts.
 */
final class AccountController
{
    private const BASE = '/booking/account.php';

    private const TITLES = ['dashboard' => 'My bookings', 'register' => 'Create an account', 'verify-pending' => 'Verify your email', 'verify' => 'Verify your email',
        'verify-invalid' => 'Verification link expired', 'forgot' => 'Reset password', 'reset' => 'Choose a new password', 'reset-invalid' => 'Reset link expired', 'login' => 'Sign in'];

    public function __construct(private GuestAccounts $accounts, private GuestLoyalty $loyalty) {}

    public function __invoke(Request $request, BookingSite $site): Response|RedirectResponse
    {
        $in = fn (string $key): string => is_string($value = $request->input($key)) ? $value : '';
        $action = trim($in('action'));
        $customer = $site->customer();
        $now = now()->format('Y-m-d H:i:s');

        if ($request->isMethod('post')) {
            $response = match ($action) {
                'register' => $this->register($request, $site, $in, $now),
                'login' => $this->login($site, $in),
                'logout' => $this->logout($request, $site),
                'verify' => $this->verify($site, $in, $now),
                'forgot' => $this->forgot($site, $in, $now),
                'reset' => $this->reset($site, $in, $now),
                'loyalty-join', 'loyalty-birthday' => $this->loyalty($action, $request, $site, $customer, $in),
                default => null,
            };
            if ($response) {
                return $this->private($response);
            }
        }

        $view = 'login';
        $verifyToken = '';
        $resetToken = '';
        if ($customer) {
            $view = 'dashboard';
        } elseif ($action === 'verify-pending') {
            $view = 'verify-pending';
        } elseif ($action === 'verify') {
            $verifyToken = (string) $request->query('token', '');
            $view = $this->accounts->tokenIsValid('verify', $verifyToken, $now) ? 'verify' : 'verify-invalid';
        } elseif ($action === 'forgot') {
            $view = 'forgot';
        } elseif ($action === 'reset') {
            $resetToken = (string) $request->query('token', '');
            $view = $this->accounts->tokenIsValid('reset', $resetToken, $now) ? 'reset' : 'reset-invalid';
        } elseif ($request->query('tab') === 'register') {
            $view = 'register';
        }

        return $this->private(BookingPage::render('account', [
            'view' => $view,
            'title' => self::TITLES[$view],
            'customer' => $customer ? ['first_name' => $customer['first_name'], 'email' => $customer['email']] : null,
            'rows' => $view === 'dashboard' ? array_map($this->row(...), $this->bookings((string) $customer['email'])) : [],
            'loyalty' => $customer ? $this->loyalty->panel($customer) : null,
            'verifyToken' => $verifyToken,
            'resetToken' => $resetToken,
            'mobileHint' => BookingSite::MOBILE_HINT,
        ]));
    }

    /**
     * One request of the signed-in guest, with the words the page shows.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function row(array $row): array
    {
        $status = (string) $row['status'];
        $table = $row['kind'] === 'Table';

        return [
            'kind' => $row['kind'], 'ref' => $row['ref'], 'place' => $row['place'],
            'when' => $table
                ? date('D, M j, Y · g:i A', (int) strtotime((string) $row['reserved_at'])).' · '.(int) $row['party_size'].' guest(s)'
                : Format::date($row['arrival'], 'D, M j, Y').' to '.Format::date($row['departure'], 'D, M j, Y').' · ₱'.number_format((float) $row['stay_total'], 2),
            'note' => $table && $status === 'Cancelled' && ! empty($row['review_note']) ? $row['review_note'] : null,
            'label' => match ($status) {
                'Request', 'Requested' => 'Waiting for confirmation',
                'Confirmed', 'Booked' => 'Confirmed',
                'Checked in' => 'In house',
                'Checked out', 'Seated' => 'Completed',
                'Cancelled' => $table ? 'Not available' : 'Cancelled',
                default => $status,
            },
            'chip' => in_array($status, ['Cancelled', 'No-show'], true) ? 'site-chip-off' : (in_array($status, ['Request', 'Requested'], true) ? 'site-chip-warn' : 'site-chip-ok'),
        ];
    }

    /**
     * Join the loyalty program, or save the birthday, from the signed-in guest's own page.
     *
     * @param  array<string, mixed>|null  $customer
     */
    private function loyalty(string $action, Request $request, BookingSite $site, ?array $customer, callable $in): RedirectResponse
    {
        if ($customer === null) {
            return redirect(self::BASE); // signed out in the meantime
        }
        try {
            if ($action === 'loyalty-birthday') {
                $this->loyalty->saveBirthday($customer, $in('birth_month'), $in('birth_day'));
                $site->flash('success', __('Birthday saved.'));
            } elseif (! $request->filled('consent')) {
                $site->flash('danger', __('Please agree to how ATIERA uses your points and email.'));
            } else {
                $no = $this->loyalty->join($customer, $in('birth_month'), $in('birth_day'));
                $site->flash('success', __('Welcome to ATIERA Loyalty. Your member number is :no.', ['no' => $no]));
            }
        } catch (RuleViolation $error) {
            $site->flash('danger', $error->getMessage());
        }

        return redirect(self::BASE.'#loyalty');
    }

    private function register(Request $request, BookingSite $site, callable $in, string $now): RedirectResponse
    {
        if ($site->rateLimited('customer_register', 5, 900)) {
            $site->flash('danger', 'Too many attempts. Please wait a few minutes.');

            return redirect(self::BASE.'?tab=register');
        }
        $first = mb_substr(trim($in('first_name')), 0, 80);
        $last = mb_substr(trim($in('last_name')), 0, 80);
        $email = mb_strtolower(trim($in('email')));
        $phoneInput = trim($in('phone'));
        $phone = $phoneInput === '' ? null : BookingSite::mobile($phoneInput);
        $password = $in('password');
        $errors = [];
        if ($first === '' || $last === '') {
            $errors[] = 'Enter your first and last name.';
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 128) {
            $errors[] = 'Enter a valid email address.';
        }
        if ($phoneInput !== '' && $phone === null) {
            $errors[] = 'Enter a mobile number such as 09171234567 or +639171234567 (+ and the country code if abroad), or leave it blank.';
        }
        if (strlen($password) < 8 || strlen($password) > 72) {
            $errors[] = 'Use a password between 8 and 72 bytes.';
        }
        if ($password !== $in('password_confirm')) {
            $errors[] = 'The two passwords do not match.';
        }
        if (! $request->filled('consent')) {
            $errors[] = 'Please agree to how ATIERA uses your account and booking details.';
        }
        if (! $errors && $this->accounts->emailTaken($email)) {
            $errors[] = 'An account may already use that email. Sign in or reset its password.';
        }
        if ($errors) {
            foreach ($errors as $error) {
                $site->flash('danger', $error);
            }

            return redirect(self::BASE.'?tab=register');
        }
        $id = (string) Str::uuid();
        try {
            $this->accounts->create($id, $email, password_hash($password, PASSWORD_DEFAULT), $first, $last, $phone, $now);
        } catch (QueryException $error) {
            if (($error->errorInfo[0] ?? '') !== '23000') {
                throw $error;
            }
            $site->flash('danger', 'An account may already use that email. Sign in or reset its password.');

            return redirect(self::BASE.'?tab=register');
        }
        $site->sendVerification(['customer_id' => $id, 'email' => $email, 'first_name' => $first]);
        $site->flash('success', 'Your account is ready. Confirm your email address to open your booking dashboard.');

        return redirect(self::BASE.'?action=verify-pending');
    }

    private function login(BookingSite $site, callable $in): RedirectResponse
    {
        if ($site->rateLimited('customer_login', 8, 600)) {
            $site->flash('danger', 'Too many sign-in attempts. Please wait a few minutes.');

            return redirect(self::BASE);
        }
        $account = $this->accounts->byEmail(mb_strtolower(trim($in('email'))));
        if (! $account || ! password_verify($in('password'), (string) $account['password_hash'])) {
            $site->flash('danger', 'Email or password is incorrect.');

            return redirect(self::BASE);
        }
        if (empty($account['email_verified_at'])) {
            $site->sendVerification(['customer_id' => (string) $account['customer_id'], 'email' => (string) $account['email'], 'first_name' => (string) $account['first_name']]);
            $site->flash('warning', 'Confirm your email address before opening your booking dashboard. We sent a new verification link.');

            return redirect(self::BASE.'?action=verify-pending');
        }
        $site->signIn((string) $account['customer_id']);

        return redirect(self::BASE);
    }

    private function logout(Request $request, BookingSite $site): RedirectResponse
    {
        $request->session()->forget(['booking_customer_id', 'booking_customer_last_activity']);
        $request->session()->regenerate(true);
        $site->flash('info', 'You are signed out. You can still book as a guest.');

        return redirect(self::BASE);
    }

    private function verify(BookingSite $site, callable $in, string $now): RedirectResponse
    {
        $hash = hash('sha256', $in('token'));
        $account = $this->accounts->byVerifyHash($hash, $now);
        if (! $account || ! $this->accounts->markVerified((string) $account['customer_id'], $hash, $now)) {
            $site->flash('danger', 'This verification link is invalid or expired. Sign in to request another one.');

            return redirect(self::BASE);
        }
        $site->signIn((string) $account['customer_id']);
        $site->flash('success', 'Your email is verified. Your bookings are ready to view.');

        return redirect(self::BASE);
    }

    private function forgot(BookingSite $site, callable $in, string $now): RedirectResponse
    {
        if ($site->rateLimited('customer_forgot', 3, 900)) {
            $site->flash('danger', 'Too many reset requests. Please wait a few minutes.');

            return redirect(self::BASE.'?action=forgot');
        }
        $email = mb_strtolower(trim($in('email')));
        $account = filter_var($email, FILTER_VALIDATE_EMAIL) ? $this->accounts->byEmail($email) : null;
        // Unverified accounts get a reset link too: whoever set their password may not own the email, so the owner
        // chooses a new one here.
        if ($account) {
            $token = bin2hex(random_bytes(32));
            $this->accounts->startReset((string) $account['customer_id'], hash('sha256', $token), now()->addHour()->format('Y-m-d H:i:s'));
            $site->sendLink($email, 'Reset your ATIERA guest account password', 'Use this link within one hour to choose a new password. If you did not ask for this, ignore this email.',
                'Reset password', url('/booking/account.php?action=reset&token='.$token), 'booking-reset:'.$account['customer_id']);
        }
        $site->flash('success', 'If an account uses that email, we sent a password reset link. It works for one hour.');

        return redirect(self::BASE.'?action=forgot');
    }

    private function reset(BookingSite $site, callable $in, string $now): RedirectResponse
    {
        $token = $in('token');
        $hash = hash('sha256', $token);
        $account = $this->accounts->byResetHash($hash, $now);
        $password = $in('password');
        if (! $account) {
            $site->flash('danger', 'This reset link is invalid or expired. Request a new one.');

            return redirect(self::BASE.'?action=forgot');
        }
        if (strlen($password) < 8 || strlen($password) > 72 || $password !== $in('password_confirm')) {
            $site->flash('danger', strlen($password) < 8 || strlen($password) > 72 ? 'Use a password between 8 and 72 bytes.' : 'The two passwords do not match.');

            return redirect(self::BASE.'?action=reset&token='.rawurlencode($token));
        }
        // The emailed link proves the guest owns the address, so it also verifies an unverified account.
        if (! $this->accounts->finishReset((string) $account['customer_id'], $hash, password_hash($password, PASSWORD_DEFAULT), $now)) {
            $site->flash('danger', 'This reset link is invalid or expired. Request a new one.');

            return redirect(self::BASE.'?action=forgot');
        }
        $site->signIn((string) $account['customer_id']);
        $site->flash('success', 'Your password was changed and you are signed in.');

        return redirect(self::BASE);
    }

    /** @return list<array<string, mixed>> room and table requests made with this email: upcoming first (soonest), then past (newest) */
    private function bookings(string $email): array
    {
        $rows = [];
        foreach ($this->accounts->roomRequests($email) as $row) {
            $rows[] = $row + ['kind' => 'Room', 'when' => $row['arrival'], 'sort_time' => strtotime((string) $row['arrival']),
                'end_time' => strtotime((string) $row['departure'])]; // a stay in progress still counts as upcoming
        }
        foreach ($this->accounts->tableRequests($email) as $row) {
            $time = strtotime((string) $row['reserved_at']);
            $rows[] = $row + ['kind' => 'Table', 'when' => $row['reserved_at'], 'sort_time' => $time, 'end_time' => $time];
        }
        $todayStart = strtotime(date('Y-m-d'));
        usort($rows, static function (array $a, array $b) use ($todayStart): int {
            $aPast = $a['end_time'] < $todayStart;
            $bPast = $b['end_time'] < $todayStart;
            if ($aPast !== $bPast) {
                return $aPast <=> $bPast;
            }

            return $aPast ? $b['sort_time'] <=> $a['sort_time'] : $a['sort_time'] <=> $b['sort_time'];
        });

        return $rows;
    }

    private function private(Response|RedirectResponse $response): Response|RedirectResponse
    {
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'same-origin');

        return $response;
    }
}
