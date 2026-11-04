<?php

test('public staff registration is disabled', function () {
    $response = $this->get('/register');

    $response->assertNotFound();
});

test('public requests cannot register staff users', function () {
    $response = $this->post('/register', [
        'usuario' => 'Test User',
        'dni' => '12345678',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertNotFound();
    $this->assertGuest();
});
