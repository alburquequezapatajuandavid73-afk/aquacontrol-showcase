<?php

use App\Support\EtiquetaOperacion;
use Illuminate\Support\Facades\Validator;

it('utiliza español como idioma predeterminado del sistema', function () {
    expect(app()->getLocale())->toBe('es')
        ->and(__('auth.failed'))->toBe('Las credenciales ingresadas no son correctas.')
        ->and(__('passwords.sent'))->toBe('Te enviamos el enlace para restablecer tu contraseña.');
});

it('muestra en español las validaciones automáticas y sus atributos', function () {
    $validator = Validator::make(
        ['email' => '', 'password' => 'corta'],
        ['email' => ['required', 'email'], 'password' => ['required', 'min:8']],
    );

    expect($validator->errors()->first('email'))
        ->toBe('El campo correo electrónico es obligatorio.')
        ->and($validator->errors()->first('password'))
        ->toBe('El campo contraseña debe tener al menos 8 caracteres.');
});

it('presenta en español la recuperación de contraseña', function () {
    $this->get(route('password.request'))
        ->assertOk()
        ->assertSee('¿Olvidaste tu contraseña?')
        ->assertSee('Correo electrónico')
        ->assertSee('Enviar enlace de recuperación')
        ->assertDontSee('Forgot your password?');
});

it('presenta en español las páginas de error del panel', function () {
    $this->get('/ruta-que-no-existe')
        ->assertNotFound()
        ->assertSee('Página no encontrada')
        ->assertDontSee('Not Found');
});

it('convierte valores técnicos en etiquetas operativas en español', function () {
    expect(EtiquetaOperacion::de('delivery'))->toBe('Reparto')
        ->and(EtiquetaOperacion::de('EN_RUTA'))->toBe('En ruta')
        ->and(EtiquetaOperacion::de('NOTA_VENTA'))->toBe('Nota de venta interna')
        ->and(EtiquetaOperacion::de('CREDITO'))->toBe('Crédito')
        ->and(EtiquetaOperacion::de(null))->toBe('No definido');
});
