<?php

namespace Tests\Feature\Booking;

use Illuminate\Testing\TestResponse;

/** The guest website pages are React: the tests read the props Laravel sends instead of looking for HTML. */
trait ReadsGuestPages
{
    /** @return array<string, mixed> */
    protected function props(TestResponse $response): array
    {
        $this->withoutVite();

        return $response->viewData('page')['props'];
    }

    /** @return list<string> */
    protected function flashes(TestResponse $response): array
    {
        return array_column($this->props($response)['site']['flashes'], 'message');
    }
}
