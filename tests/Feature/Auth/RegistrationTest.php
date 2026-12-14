<?php

test('public account registration is disabled', function () {
    $this->get('/register')->assertNotFound();

    $this->post('/register', [
        'name' => 'Uninvited User',
        'email' => 'uninvited@example.com',
        'password' => 'test-password',
        'password_confirmation' => 'test-password',
    ])->assertNotFound();

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => 'uninvited@example.com']);
});
