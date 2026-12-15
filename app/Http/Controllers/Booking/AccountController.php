<?php

namespace App\Http\Controllers\Booking;

use App\Core1\Booking\BookingSite;
use App\Support\Db;
use App\Support\Format;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The optional guest account (legacy public/booking/account.php): sign-up with a verified email, sign-in, password
 * reset, and a private list of the room and table requests made with that email. Separate from staff accounts.
 */
final class AccountController
{
    private const BASE = '/booking/account.php';

    private const TITLES = ['dashboard' => 'My bookings', 'register' => 'Create an account', 'verify-pending' => 'Verify your email', 'verify' => 'Verify your email',
        'verify-invalid' => 'Verification link expired', 'forgot' => 'Reset password', 'reset' => 'Choose a new password', 'reset-invalid' => 'Reset link expired', 'login' => 'Sign in'];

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
                default => null,
            };
            if ($response) {
                return $this->private($response);
            }
        }

        $view = 'login';
        $verifyToken = '';
        $resetToken = '';
        $tokenValid = static fn (string $column, string $token) => $token !== ''
            && (bool) Db::val("SELECT 1 FROM booking_customers WHERE {$column}_token_hash = ? AND {$column}_expires_at > ?", [hash('sha256', $token), $now]);
        if ($customer) {
            $view = 'dashboard';
        } elseif ($action === 'verify-pending') {
            $view = 'verify-pending';
        } elseif ($action === 'verify') {
            $verifyToken = (string) $request->query('token', '');
            $view = $tokenValid('verify', $verifyToken) ? 'verify' : 'verify-invalid';
        } elseif ($action === 'forgot') {
            $view = 'forgot';
        } elseif ($action === 'reset') {
            $resetToken = (string) $request->query('token', '');
            $view = $tokenValid('reset', $resetToken) ? 'reset' : 'reset-invalid';
        } elseif ($request->query('tab') === 'register') {
            $view = 'register';
        }

        return $this->private(BookingPage::render('account', [
            'view' => $view,
            'title' => self::TITLES[$view],
            'customer' => $customer ? ['first_name' => $customer['first_name'], 'email' => $customer['email']] : null,
            'rows' => $view === 'dashboard' && $customer ? array_map($this->row(...), $this->bookings((string) $customer['email'])) : [],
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
        if (! $errors && Db::val('SELECT 1 FROM booking_customers WHERE email = ?', [$email])) {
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
            Db::exec('INSERT INTO booking_customers (customer_id, email, password_hash, first_name, last_name, phone, consent_accepted_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$id, $email, password_hash($password, PASSWORD_DEFAULT), $first, $last, $phone, $now]);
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
        $account = Db::one('SELECT * FROM booking_customers WHERE email = ?', [mb_strtolower(trim($in('email')))]);
        if (! $account || ! password_verify($in('password'), (string) $account['password_hash'])) {
            $site->flash('danger', 'Email or password is incorrect.');

            return redirect(self::BASE);
        }
        if (empty($account['email_verified_at'])) {
            $site->sendVerification($account);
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
        $account = Db::one('SELECT customer_id FROM booking_customers WHERE verify_token_hash = ? AND verify_expires_at > ?', [$hash, $now]);
        if (! $account || Db::exec('UPDATE booking_customers SET email_verified_at = ?, verify_token_hash = NULL, verify_expires_at = NULL
                                     WHERE customer_id = ? AND verify_token_hash = ? AND verify_expires_at > ?', [$now, $account['customer_id'], $hash, $now]) !== 1) {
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
        $account = filter_var($email, FILTER_VALIDATE_EMAIL) ? Db::one('SELECT * FROM booking_customers WHERE email = ?', [$email]) : null;
        // Unverified accounts get a reset link too: whoever set their password may not own the email, so the owner
        // chooses a new one here.
        if ($account) {
            $token = bin2hex(random_bytes(32));
            Db::exec('UPDATE booking_customers SET reset_token_hash = ?, reset_expires_at = ? WHERE customer_id = ?',
                [hash('sha256', $token), now()->addHour()->format('Y-m-d H:i:s'), $account['customer_id']]);
            $site->sendLink($email, 'Reset your ATIERA guest account password', 'Use this link within one hour to choose a new password. If you did not ask for this, ignore this email.',
                'Reset password', url('/booking/account.php?action=reset&token='.$token));
        }
        $site->flash('success', 'If an account uses that email, we sent a password reset link. It works for one hour.');

        return redirect(self::BASE.'?action=forgot');
    }

    private function reset(BookingSite $site, callable $in, string $now): RedirectResponse
    {
        $token = $in('token');
        $hash = hash('sha256', $token);
        $account = Db::one('SELECT customer_id FROM booking_customers WHERE reset_token_hash = ? AND reset_expires_at > ?', [$hash, $now]);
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
        if (Db::exec('UPDATE booking_customers SET password_hash = ?, reset_token_hash = NULL, reset_expires_at = NULL,
                             email_verified_at = COALESCE(email_verified_at, ?), verify_token_hash = NULL, verify_expires_at = NULL
                       WHERE customer_id = ? AND reset_token_hash = ? AND reset_expires_at > ?',
            [password_hash($password, PASSWORD_DEFAULT), $now, $account['customer_id'], $hash, $now]) !== 1) {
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
        foreach (Db::all('SELECT r.res_no AS ref, r.status, r.arrival, r.departure, r.stay_total, r.created_at, t.name AS place
                            FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id
                            JOIN hotel_room_types t ON t.type_id = r.type_id WHERE g.email = ?', [$email]) as $row) {
            $rows[] = $row + ['kind' => 'Room', 'when' => $row['arrival'], 'sort_time' => strtotime((string) $row['arrival']),
                'end_time' => strtotime((string) $row['departure'])]; // a stay in progress still counts as upcoming
        }
        foreach (Db::all('SELECT b.booking_no AS ref, b.status, b.reserved_at, b.party_size, b.review_note, b.created_at, o.name AS place
                            FROM rest_table_bookings b JOIN rest_outlets o ON o.outlet_id = b.outlet_id WHERE b.email = ?', [$email]) as $row) {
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
