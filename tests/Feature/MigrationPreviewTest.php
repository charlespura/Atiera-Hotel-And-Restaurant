<?php

test('migration preview is served by Inertia', function () {
    $this->get('/_migration/preview')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('migration-preview'));
});
