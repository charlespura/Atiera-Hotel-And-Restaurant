<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class LegalPagesTest extends TestCase
{
    public function test_terms_and_privacy_open_as_react_pages_without_signing_in(): void
    {
        $this->withoutVite();

        foreach (['terms.php' => 'auth/terms', 'privacy-policy.php' => 'auth/privacy-policy'] as $file => $component) {
            $this->get('/shared/user/'.$file)
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->component($component));
        }
    }
}
