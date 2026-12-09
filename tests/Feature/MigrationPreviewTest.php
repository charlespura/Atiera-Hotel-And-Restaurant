<?php

test('migration preview is served by Inertia', function () {
    $this->get('/_migration/preview')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('migration-preview'));
});

test('staff authentication and settings use the legacy pages', function () {
    $this->get('/login')->assertRedirect('/index.php');
    $this->post('/login')->assertMethodNotAllowed();
    $this->get('/register')->assertNotFound();
    $this->get('/settings/profile')->assertRedirect('/shared/user/profile.php');
    $this->get('/settings/security')->assertRedirect('/shared/user/security.php');
});
