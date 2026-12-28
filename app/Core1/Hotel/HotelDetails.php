<?php

namespace App\Core1\Hotel;

use App\Support\Settings;

/** The hotel's name, address and TIN on the papers a guest gets, as HR4 → Remittances has them. */
final class HotelDetails
{
    public function __construct(private Settings $settings) {}

    /** @return array{name: string, address: string, tin: string} */
    public function forPaper(): array
    {
        return [
            'name' => (string) $this->settings->get('employer_name', 'ATIERA Hotel & Restaurant'),
            'address' => (string) $this->settings->get('employer_address', ''),
            'tin' => (string) $this->settings->get('employer_tin', ''),
        ];
    }
}
