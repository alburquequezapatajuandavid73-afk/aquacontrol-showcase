<?php

use App\Models\Empresa;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

it('permite actualizar el icono de marca desde el módulo empresa', function (): void {
    Storage::fake('public');
    Permission::findOrCreate('modulo empresa', 'web');

    $usuario = User::factory()->create(['estado' => true]);
    $usuario->givePermissionTo('modulo empresa');
    $empresa = empresaPrueba([
        'razon_social' => 'AquaVida S.A.C.',
        'nombre_comercial' => 'AquaVida',
        'ruc' => '20123456789',
        'direccion' => 'Av. Principal 123',
        'serie_nota_venta' => 'NV01',
        'serie_boleta' => 'B001',
        'serie_factura' => 'F001',
    ]);

    $response = $this->actingAs($usuario)->post(route('empresa.update'), [
        '_method' => 'PUT',
        'razon_social' => $empresa->razon_social,
        'nombre_comercial' => $empresa->nombre_comercial,
        'ruc' => $empresa->ruc,
        'direccion' => $empresa->direccion,
        'serie_nota_venta' => $empresa->serie_nota_venta,
        'serie_boleta' => $empresa->serie_boleta,
        'serie_factura' => $empresa->serie_factura,
        'icono_marca' => UploadedFile::fake()->image('marca.png', 512, 512),
    ]);

    $response->assertRedirect(route('empresa.edit'));
    $ruta = $empresa->fresh()->icono_marca;

    expect($ruta)->not->toBeNull()->toStartWith('identidad/');
    Storage::disk('public')->assertExists($ruta);
});

it('rechaza iconos de marca que no sean cuadrados', function (): void {
    Storage::fake('public');
    Permission::findOrCreate('modulo empresa', 'web');

    $usuario = User::factory()->create(['estado' => true]);
    $usuario->givePermissionTo('modulo empresa');
    empresaPrueba([
        'razon_social' => 'AquaVida S.A.C.',
        'nombre_comercial' => 'AquaVida',
        'ruc' => '20123456789',
        'direccion' => 'Av. Principal 123',
    ]);

    $this->actingAs($usuario)->from(route('empresa.edit'))->post(route('empresa.update'), [
        '_method' => 'PUT',
        'razon_social' => 'AquaVida S.A.C.',
        'nombre_comercial' => 'AquaVida',
        'ruc' => '20123456789',
        'direccion' => 'Av. Principal 123',
        'serie_nota_venta' => 'NV01',
        'serie_boleta' => 'B001',
        'serie_factura' => 'F001',
        'icono_marca' => UploadedFile::fake()->image('rectangular.png', 512, 256),
    ])->assertRedirect(route('empresa.edit'))
        ->assertSessionHasErrors('icono_marca');
});
