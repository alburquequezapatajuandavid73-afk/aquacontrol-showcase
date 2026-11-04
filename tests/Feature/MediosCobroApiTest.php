<?php

use App\Models\Cliente;
use App\Models\ClienteDireccion;
use App\Models\Empresa;
use App\Models\MedioPagoEmpresa;
use App\Models\Sede;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function clienteMediosCobro(string $documento): Cliente
{
    return Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => "Cliente {$documento}",
        'documento' => $documento,
        'email' => "{$documento}@medios.test",
        'password' => 'ClaveSegura123',
        'estado' => true,
    ]);
}

function empresaMediosCobroApi(): Empresa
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

function medioApi(Empresa $empresa, string $tipo, array $atributos = []): MedioPagoEmpresa
{
    return MedioPagoEmpresa::create(array_merge([
        'empresa_id' => $empresa->id,
        'alcance_clave' => 'GENERAL',
        'tipo' => $tipo,
        'activo' => true,
        'titular' => 'AquaVida S.A.C.',
    ], $atributos));
}

it('publica los medios generales activos para cualquier dirección e ignora la configuración por sede', function (): void {
    $empresa = empresaMediosCobroApi();
    $sede = Sede::create(['codigo' => 'SEDE-COBRO', 'nombre' => 'Sede Cobro', 'activo' => true]);
    $cliente = clienteMediosCobro('78100001');
    $direccion = ClienteDireccion::create([
        'cliente_id' => $cliente->id,
        'alias' => 'Casa',
        'direccion' => 'Av. Agua 123',
        'sede_id' => $sede->id,
        'estado_clasificacion' => ClienteDireccion::CLASIFICADA,
        'es_predeterminada' => true,
        'activo' => true,
    ]);

    $yape = medioApi($empresa, MedioPagoEmpresa::YAPE, ['numero_celular' => '987654321']);
    medioApi($empresa, MedioPagoEmpresa::PLIN, ['numero_celular' => '999111222']);
    medioApi($empresa, MedioPagoEmpresa::TRANSFERENCIA_BANCARIA, [
        'banco' => 'BCP',
        'cci' => '00212345678901234567',
    ]);

    // La configuración por sede queda reservada para una etapa futura: la API
    // debe ignorarla y nunca duplicar un medio ya configurado en general.
    medioApi($empresa, MedioPagoEmpresa::YAPE, [
        'sede_id' => $sede->id,
        'alcance_clave' => "SEDE:{$sede->id}",
        'numero_celular' => '900000000',
    ]);

    $token = $cliente->createToken('test', ['role:cliente'])->plainTextToken;

    $this->withToken($token)->getJson("/api/medios-cobro?direccion_id={$direccion->id}")
        ->assertOk()
        ->assertJsonPath('data.sede.id', $sede->id)
        ->assertJsonPath('data.direccion_id', $direccion->id)
        ->assertJsonCount(3, 'data.medios')
        ->assertJsonPath('data.medios.0.codigo', MedioPagoEmpresa::YAPE)
        ->assertJsonPath('data.medios.0.id', $yape->id)
        ->assertJsonPath('data.medios.0.numero_celular', '987654321')
        ->assertJsonPath('data.medios.1.codigo', MedioPagoEmpresa::PLIN)
        ->assertJsonPath('data.medios.2.codigo', MedioPagoEmpresa::TRANSFERENCIA_BANCARIA)
        ->assertJsonPath('data.medios.2.banco', 'BCP');
});

it('entrega el QR privado solo al cliente y para un medio resuelto en su destino', function (): void {
    Storage::fake('local');
    $empresa = empresaMediosCobroApi();
    $cliente = clienteMediosCobro('78100002');
    $direccion = ClienteDireccion::create([
        'cliente_id' => $cliente->id,
        'alias' => 'Casa', 'direccion' => 'Calle Uno 1',
        'estado_clasificacion' => ClienteDireccion::SIN_CLASIFICAR,
        'es_predeterminada' => true, 'activo' => true,
    ]);
    $rutaQr = 'medios-cobro/qr/yape-test.png';
    Storage::disk('local')->put($rutaQr, 'contenido qr de prueba');
    $medio = medioApi($empresa, MedioPagoEmpresa::YAPE, [
        'numero_celular' => '987654321',
        'qr_path' => $rutaQr,
    ]);

    $token = $cliente->createToken('test', ['role:cliente'])->plainTextToken;
    $this->withToken($token)->getJson("/api/medios-cobro/{$medio->id}/qr?direccion_id={$direccion->id}")
        ->assertOk()
        ->assertHeader('content-disposition');
});

it('rechaza una dirección que pertenece a otro cliente', function (): void {
    $empresa = empresaMediosCobroApi();
    $cliente = clienteMediosCobro('78100004');
    $otroCliente = clienteMediosCobro('78100003');
    $direccion = ClienteDireccion::create([
        'cliente_id' => $cliente->id,
        'alias' => 'Casa', 'direccion' => 'Calle Dos 2',
        'estado_clasificacion' => ClienteDireccion::SIN_CLASIFICAR,
        'es_predeterminada' => true, 'activo' => true,
    ]);
    medioApi($empresa, MedioPagoEmpresa::YAPE, ['numero_celular' => '987654321']);

    $tokenAjeno = $otroCliente->createToken('test', ['role:cliente'])->plainTextToken;
    $this->withToken($tokenAjeno)->getJson("/api/medios-cobro?direccion_id={$direccion->id}")
        ->assertUnprocessable()
        ->assertJsonPath('data.errors.direccion_id.0', 'La dirección seleccionada no está disponible para tu cuenta.');
});
