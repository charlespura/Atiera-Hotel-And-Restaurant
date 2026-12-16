<?php

namespace App\Http\Requests\Log1\Logistics;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Checks the shape of the asset and work order forms (type and length). The business rules (active category,
 * active employee, enough stock, an open work order) stay in AssetService and come back as the page message.
 */
final class AssetRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return match ($this->route()?->getActionMethod()) {
            'save' => [
                'asset_id' => ['nullable', 'string', 'max:36'],
                'name' => ['nullable', 'string', 'max:160'],
                'category' => ['nullable', 'string', 'max:64'],
                'serial_no' => ['nullable', 'string', 'max:64'],
                'location' => ['nullable', 'string', 'max:128'],
                'department_id' => ['nullable', 'string', 'max:36'],
                'supplier_id' => ['nullable', 'string', 'max:36'],
                'po_id' => ['nullable', 'string', 'max:36'],
                'purchase_date' => ['nullable', 'string', 'max:10'],
                'cost' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
                'useful_life_months' => ['nullable', 'integer', 'min:1', 'max:1200'],
                'item_condition' => ['nullable', 'string', 'max:16'],
                'maintenance_every_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
                'next_maintenance' => ['nullable', 'string', 'max:10'],
                'notes' => ['nullable', 'string', 'max:500'],
                'status' => ['nullable', 'string', 'max:32'],
            ],
            'issue' => [
                'employee_id' => ['nullable', 'string', 'max:36'],
                'note' => ['nullable', 'string', 'max:255'],
            ],
            'takeBack' => [
                'return_condition' => ['nullable', 'string', 'max:16'],
                'note' => ['nullable', 'string', 'max:255'],
            ],
            'report' => [
                'asset_id' => ['nullable', 'string', 'max:36'],
                'issue' => ['nullable', 'string', 'max:500'],
                'location' => ['nullable', 'string', 'max:128'],
                'type' => ['nullable', 'string', 'max:32'],
                'priority' => ['nullable', 'string', 'max:16'],
            ],
            'assign' => [
                'assigned_to' => ['nullable', 'string', 'max:36'],
                'priority' => ['nullable', 'string', 'max:16'],
            ],
            'parts' => [
                'item_id' => ['nullable', 'string', 'max:36'],
                'storeroom_id' => ['nullable', 'string', 'max:36'],
                'qty' => ['nullable', 'numeric', 'min:0', 'max:999999999.999'],
            ],
            'close' => [
                'decision' => ['nullable', 'string', 'max:16'],
                'resolution' => ['nullable', 'string', 'max:500'],
            ],
            default => [],
        };
    }
}
