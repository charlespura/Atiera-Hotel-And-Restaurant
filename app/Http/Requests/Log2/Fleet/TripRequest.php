<?php

namespace App\Http\Requests\Log2\Fleet;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Checks the shape of the vehicle request and trip forms (type and length). TripService still checks the
 * trip type, the times, the vehicle and driver, and the odometer, and returns those as the page message.
 */
final class TripRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return match ($this->route()?->getActionMethod()) {
            'store' => [
                'trip_type' => ['nullable', 'string', 'max:64'],
                'purpose' => ['nullable', 'string', 'max:255'],
                'reservation_id' => ['nullable', 'string', 'max:36'],
                'po_id' => ['nullable', 'string', 'max:36'],
                'depart_date' => ['nullable', 'string', 'max:10'],
                'depart_time' => ['nullable', 'string', 'max:8'],
                'return_date' => ['nullable', 'string', 'max:10'],
                'return_time' => ['nullable', 'string', 'max:8'],
                'pickup' => ['nullable', 'string', 'max:160'],
                'destination' => ['nullable', 'string', 'max:160'],
                'passengers' => ['nullable', 'integer', 'min:0', 'max:999'], // the service keeps it to 1-60, as before,
                'charge_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
                'department_id' => ['nullable', 'string', 'max:36'],
            ],
            'approve' => [
                'vehicle_id' => ['nullable', 'string', 'max:36'],
                'driver_id' => ['nullable', 'string', 'max:36'],
                'note' => ['nullable', 'string', 'max:255'],
            ],
            'reject', 'cancel' => [
                'note' => ['nullable', 'string', 'max:255'],
            ],
            'start' => [
                'odometer_start' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            ],
            'finish' => [
                'odometer_end' => ['nullable', 'integer', 'min:0', 'max:9999999'],
                'liters' => ['nullable', 'numeric', 'min:0', 'max:9999.99'],
                'fuel_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
                'station' => ['nullable', 'string', 'max:128'],
                'receipt_no' => ['nullable', 'string', 'max:64'],
                'paid_from' => ['nullable', 'string', 'max:10'],
            ],
            default => [],
        };
    }
}
