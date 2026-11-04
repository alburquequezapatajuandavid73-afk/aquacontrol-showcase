<?php

use App\Models\Empresa;
use App\Models\MedioPagoEmpresa;
use App\Models\Sede;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function administradorMediosCobro(): User
{
    Permission::findOrCreate('modulo empresa', 'web');
    $usuario = User::factory()->create(['estado' => true]);
    $usuario->givePermissionTo('modulo empresa');

    return $usuario;
}

function empresaParaMediosCobro(): Empresa
{
    return empresaPrueba([
        'razon_social' => 'AquaVida S.A.C.',
        'nombre_comercial' => 'AquaVida',
        'ruc' => '20123456789',
        'direccion' => 'Av. Principal 123',
        'serie_nota_venta' => 'NV01',
        'serie_boleta' => 'B001',
        'serie_factura' => 'F001',
    ]);
}

it('guarda medios de cobro generales y protege su código QR', function (): void {
    Storage::fake('local');
    $usuario = administradorMediosCobro();
    $empresa = empresaParaMediosCobro();

    $this->actingAs($usuario)->put(route('empresa.medios-cobro.update'), [
        'medios' => [
            MedioPagoEmpresa::YAPE => [
                'activo' => '1',
                'titular' => 'AquaVida S.A.C.',
                'numero_celular' => '987654321',
                'instrucciones' => 'Realiza el pago antes de enviar tu pedido.',
                'qr' => UploadedFile::fake()->image('yape-qr.png', 400, 400),
            ],
            MedioPagoEmpresa::PLIN => ['activo' => '0'],
            MedioPagoEmpresa::TRANSFERENCIA_BANCARIA => ['activo' => '0'],
        ],
    ])->assertRedirect(route('empresa.medios-cobro.edit'));

    $medio = MedioPagoEmpresa::query()->where([
        'empresa_id' => $empresa->id,
        'tipo' => MedioPagoEmpresa::YAPE,
        'alcance_clave' => 'GENERAL',
    ])->firstOrFail();

    expect($medio->activo)->toBeTrue()
        ->and($medio->titular)->toBe('AquaVida S.A.C.')
        ->and($medio->actualizado_por_user_id)->toBe($usuario->id)
        ->and($medio->qr_path)->toStartWith('medios-cobro/qr/');
    Storage::disk('local')->assertExists($medio->qr_path);

    $this->actingAs($usuario)->get(route('empresa.medios-cobro.qr', $medio))
        ->assertOk()
        ->assertHeader('content-disposition');
});

it('guarda siempre la configuración en el alcance general e ignora la sede enviada', function (): void {
    $usuario = administradorMediosCobro();
    $empresa = empresaParaMediosCobro();
    $sede = Sede::create(['codigo' => 'SEDE-CENTRO', 'nombre' => 'Sede Centro', 'activo' => true]);

    $this->actingAs($usuario)->put(route('empresa.medios-cobro.update'), [
        'sede_id' => $sede->id,
        'medios' => [
            MedioPagoEmpresa::YAPE => [
                'activo' => '1',
                'titular' => 'AquaVida S.A.C.',
                'numero_celular' => '987654321',
            ],
            MedioPagoEmpresa::PLIN => ['activo' => '0'],
            MedioPagoEmpresa::TRANSFERENCIA_BANCARIA => [
                'activo' => '1',
                'titular' => 'AquaVida S.A.C.',
                'banco' => 'BCP',
                'cci' => '002-123-456789012345-67',
            ],
        ],
    ])->assertRedirect(route('empresa.medios-cobro.edit'));

    $this->assertDatabaseHas('medios_pago_empresa', [
        'empresa_id' => $empresa->id,
        'alcance_clave' => 'GENERAL',
        'sede_id' => null,
        'tipo' => MedioPagoEmpresa::YAPE,
        'activo' => true,
        'numero_celular' => '987654321',
    ]);

    $this->assertDatabaseHas('medios_pago_empresa', [
        'empresa_id' => $empresa->id,
        'alcance_clave' => 'GENERAL',
        'sede_id' => null,
        'tipo' => MedioPagoEmpresa::TRANSFERENCIA_BANCARIA,
        'activo' => true,
        'banco' => 'BCP',
    ]);

    $this->assertDatabaseMissing('medios_pago_empresa', [
        'empresa_id' => $empresa->id,
        'alcance_clave' => "SEDE:{$sede->id}",
    ]);
});

it('presenta la pantalla como configuración general sin selector de sede', function (): void {
    $usuario = administradorMediosCobro();
    empresaParaMediosCobro();
    Sede::create(['codigo' => 'SEDE-UNO', 'nombre' => 'Sede Uno', 'activo' => true]);

    $this->actingAs($usuario)->get(route('empresa.medios-cobro.edit'))
        ->assertOk()
        ->assertSee('Configuración general de la empresa')
        ->assertSee('todos los clientes')
        ->assertDontSee('Configurar para')
        ->assertDontSee('Sede Uno');
});
