<?php

use App\Models\User;
use App\Notifications\SecurePasswordResetLink;
use Illuminate\Support\Facades\Notification;

test('reset password link screen can be rendered', function () {
    $response = $this->get('/forgot-password');

    $response->assertStatus(200);
});

test('reset password link can be requested', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, SecurePasswordResetLink::class);
});

test('password reset request does not reveal whether an email exists', function () {
    Notification::fake();

    $this->post('/forgot-password', ['email' => 'inexistente@example.test'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Si el correo pertenece a una cuenta, recibirás un enlace de recuperación.');

    Notification::assertNothingSent();
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, SecurePasswordResetLink::class, function ($notification) {
        $token = (new ReflectionProperty($notification, 'token'))->getValue($notification);
        $response = $this->get('/reset-password/'.$token);

        $response->assertStatus(200);

        return true;
    });
});

test('password can be reset with valid token', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, SecurePasswordResetLink::class, function ($notification) use ($user) {
        $token = (new ReflectionProperty($notification, 'token'))->getValue($notification);
        $response = $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NuevaClave123',
            'password_confirmation' => 'NuevaClave123',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));
        $this->assertDatabaseHas('actividades', [
            'tipo' => 'seguridad',
            'titulo' => 'Contraseña web restablecida',
            'user_id' => $user->id,
        ]);

        return true;
    });
});
