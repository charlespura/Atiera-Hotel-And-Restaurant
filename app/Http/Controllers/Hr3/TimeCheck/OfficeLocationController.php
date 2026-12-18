<?php

namespace App\Http\Controllers\Hr3\TimeCheck;

use App\Exceptions\RuleViolation;
use App\Hr3\TimeCheck\OfficeLocationService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class OfficeLocationController
{
    private const BASE = '/hr3/time-check/set-office-location';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, OfficeLocationService $locations, Access $access): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless($access->scope($user, 'user.manage') === 'all', 403);

        if ($request->isMethod('post')) {
            $action = $request->validate([
                'action' => ['required', 'in:save,delete,register_kiosk,revoke_kiosk,save_office_ips'],
            ])['action'];
            $back = self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : '');
            $cookie = null;
            try {
                if ($action === 'register_kiosk') {
                    $data = $request->validate([
                        'kiosk_name' => ['required', 'string', 'max:100'],
                        'kiosk_office_id' => ['nullable', 'integer', 'min:1'],
                    ]);
                    $device = $locations->registerKiosk(
                        $data['kiosk_name'],
                        isset($data['kiosk_office_id']) ? (int) $data['kiosk_office_id'] : null,
                        (string) $user->user_id,
                    );
                    $cookie = cookie('atiera_kiosk', $device['token'], 2 * 365 * 24 * 60, '/', null, $request->isSecure(), true, false, 'strict');
                    $message = 'This browser is now a registered kiosk. From now on, clock-in works only on registered kiosks.';
                } else {
                    $message = match ($action) {
                        'save' => $this->saveLocation($request, $locations),
                        'delete' => $this->deleteLocation($request, $locations),
                        'revoke_kiosk' => $this->revokeKiosk($request, $locations),
                        'save_office_ips' => $this->saveNetwork($request, $locations),
                        default => throw new RuleViolation(__('Choose a valid office location action.')),
                    };
                }

                $response = redirect($back)->with('success', $message);

                return $cookie ? $response->withCookie($cookie) : $response;
            } catch (RuleViolation $exception) {
                return redirect($back)->withInput()->with('danger', $exception->getMessage());
            }
        }

        $all = $locations->all();
        $edit = $request->query('edit');
        $editing = $edit === 'new' ? ['id' => null] : (is_string($edit) && ctype_digit($edit) ? $locations->find((int) $edit) : null);
        $mapPoint = $editing !== null && isset($editing['latitude'], $editing['longitude'])
            ? $editing
            : ($all[0] ?? OfficeLocationService::DEFAULT_POINT);
        $token = $request->cookie('atiera_kiosk', '');
        $clientIp = $request->server('REMOTE_ADDR', '');
        $token = is_string($token) ? $token : '';
        $clientIp = is_string($clientIp) ? $clientIp : '';
        $current = $locations->currentKiosk(
            $token,
            $clientIp,
        );

        return Inertia::render('hr3/time-check/office-locations', [
            'locations' => $all,
            'editing' => $editing,
            'mapPoint' => $mapPoint,
            'kiosks' => $locations->kiosks(),
            'thisKiosk' => $current ? ['device_id' => $current['device_id'], 'name' => $current['name']] : null,
            'officeIps' => $locations->officeIps(),
            'clientIp' => $clientIp,
        ]);
    }

    private function saveLocation(Request $request, OfficeLocationService $locations): string
    {
        $data = $request->validate([
            'id' => ['nullable', 'integer', 'min:0'],
            'office_name' => ['required', 'string', 'max:100'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'allowed_radius' => ['required', 'integer', 'min:1'],
        ]);
        $officeName = $data['office_name'];
        $latitude = $data['latitude'];
        $longitude = $data['longitude'];
        $radius = $data['allowed_radius'];
        if (! is_string($officeName)
            || (! is_string($latitude) && ! is_int($latitude) && ! is_float($latitude))
            || (! is_string($longitude) && ! is_int($longitude) && ! is_float($longitude))
            || (! is_string($radius) && ! is_int($radius))) {
            throw new RuleViolation(__('Enter an office name and valid GPS coordinates.'));
        }

        return $locations->save((int) ($data['id'] ?? 0), [
            'office_name' => $officeName,
            'latitude' => (string) $latitude,
            'longitude' => (string) $longitude,
            'allowed_radius' => (string) $radius,
        ]);
    }

    private function deleteLocation(Request $request, OfficeLocationService $locations): string
    {
        $data = $request->validate(['id' => ['required', 'integer', 'min:1']]);

        return $locations->delete((int) $data['id']) ? 'Office location deleted.' : 'Office location not found.';
    }

    private function revokeKiosk(Request $request, OfficeLocationService $locations): string
    {
        $data = $request->validate(['device_id' => ['required', 'string', 'max:36']]);

        return $locations->revokeKiosk($data['device_id']) ? 'Kiosk removed: it can no longer clock anyone in.' : 'Kiosk not found.';
    }

    private function saveNetwork(Request $request, OfficeLocationService $locations): string
    {
        $data = $request->validate(['office_ips' => ['nullable', 'string', 'max:2000']]);
        $locations->saveNetwork((string) ($data['office_ips'] ?? ''));

        return 'Office network saved.';
    }
}
