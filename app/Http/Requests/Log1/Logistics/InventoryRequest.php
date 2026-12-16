<?php

namespace App\Http\Requests\Log1\Logistics;

use App\Log1\Logistics\InventoryService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class InventoryRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return match ($this->route()?->getActionMethod()) {
            'request' => [
                'department_id' => ['nullable', 'string', 'max:36'],
                'helpdesk_ticket_id' => ['nullable', 'string', 'max:36'],
                'storeroom_id' => ['required', 'string', 'max:36', Rule::exists('storerooms', 'storeroom_id')->where('is_active', 1)],
                'purpose' => ['required', 'string', 'max:255'],
                'lines' => ['required', 'array', 'min:1', 'max:15'],
                'lines.*' => ['array:item_id,qty'],
                'lines.*.item_id' => ['nullable', 'required_with:lines.*.qty', 'string', 'max:36', Rule::exists('inventory_items', 'item_id')->where('is_active', 1)],
                'lines.*.qty' => ['nullable', 'required_with:lines.*.item_id', 'numeric', 'min:0.001', 'max:999999999.999'],
            ],
            'reject' => [
                'note' => ['required', 'string', 'max:500'],
            ],
            'issue' => [
                'issue' => ['required', 'array'],
                'issue.*' => ['nullable', 'numeric', 'min:0', 'max:999999999.999'],
                'close' => ['nullable', 'boolean'],
            ],
            'saveItem' => [
                'item_id' => ['nullable', 'string', 'max:36'],
                'name' => ['required', 'string', 'max:160'],
                'sku' => ['nullable', 'string', 'max:32'],
                'category' => ['nullable', Rule::in(InventoryService::CATEGORIES)],
                'unit' => ['nullable', 'string', 'max:16'],
                'reorder_level' => ['nullable', 'numeric', 'min:0', 'max:999999999.999'],
                'is_active' => ['nullable', 'boolean'],
            ],
            'adjust' => [
                'item_id' => ['required', 'string', 'max:36', Rule::exists('inventory_items', 'item_id')->where('is_active', 1)],
                'storeroom_id' => ['required', 'string', 'max:36', Rule::exists('storerooms', 'storeroom_id')->where('is_active', 1)],
                'kind' => ['required', 'in:count,opening,writeoff,transfer'],
                'reason' => ['required', 'string', 'max:255'],
                'qty' => ['exclude_if:kind,count', 'required', 'numeric', 'min:0.001', 'max:999999999.999'],
                'unit_cost' => ['exclude_unless:kind,opening', 'required', 'numeric', 'min:0.01', 'max:999999999999.99'],
                'counted' => ['exclude_unless:kind,count', 'required', 'numeric', 'min:0', 'max:999999999.999'],
                'to_storeroom_id' => ['exclude_unless:kind,transfer', 'required', 'different:storeroom_id', 'string', 'max:36', Rule::exists('storerooms', 'storeroom_id')->where('is_active', 1)],
            ],
            default => [],
        };
    }
}
