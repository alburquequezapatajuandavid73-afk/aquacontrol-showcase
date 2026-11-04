<?php

use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\ConfiguracionPrecio;
use App\Models\Empresa;
use App\Models\HistorialInventario;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Sede;
use App\Models\TarifaProducto;
use App\Models\User;
use App\Services\KardexService;
use App\Support\EmpresaActual;
use Illuminate\Database\QueryException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function segundaEmpresa(): Empresa
{
    return Empresa::create([
        'codigo' => 'agua-sur', 'razon_social' => 'Agua del Sur S.A.C.', 'nombre_comercial' => 'Agua Sur',
        'ruc' => '20999888777', 'direccion' => 'Planta Sur',
    ]);
}

/** Crea datos dentro de una empresa, como lo haría una solicitud de esa empresa. */
function enEmpresa(Empresa $empresa, Closure $operacion): mixed
{
    return app(EmpresaActual::class)->ejecutarComo($empresa->id, $operacion);
}

function operadorDeEmpresa(Empresa $empresa, string $dni, array $permisos): User
{
    return enEmpresa($empresa, function () use ($empresa, $dni, $permisos): User {
        $sede = Sede::create(['codigo' => 'SEDE-'.$dni, 'nombre' => 'Sede '.$empresa->codigo, 'activo' => true, 'es_principal' => true]);
        $rol = Role::findOrCreate('Operador multiempresa', 'web');
        $rol->givePermissionTo(collect($permisos)->map(fn (string $permiso) => Permission::findOrCreate($permiso, 'web')));
        $usuario = User::factory()->create(['dni' => $dni, 'sede_id' => $sede->id, 'estado' => true]);
        $usuario->assignRole($rol);

        return $usuario;
    });
}

function clienteDeEmpresa(Empresa $empresa, string $nombre, string $documento = '71112222'): Cliente
{
    return enEmpresa($empresa, fn () => Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => $nombre, 'documento' => $documento,
        'email' => strtolower(str_replace(' ', '.', $nombre)).'@example.test',
        'password' => 'ClaveSegura123', 'estado' => true,
    ]));
}

function productoPublicado(Empresa $empresa, string $nombre): Producto
{
    return enEmpresa($empresa, function () use ($nombre): Producto {
        $categoria = Categoria::create(['nombre' => 'Agua '.$nombre, 'estado' => true]);
        $producto = Producto::create([
            'nombreProducto' => $nombre, 'estado' => true, 'unidad_medida' => 'UND', 'stock' => 10,
            'stock_minimo' => 1, 'tipoProducto' => 'botella_descartable', 'categoria_id' => $categoria->id,
        ]);
        $tarifa = ConfiguracionPrecio::create(['nombre_version' => 'Vigente', 'limite_unidades' => 10, 'activo' => true]);
        TarifaProducto::create([
            'configuracion_precio_id' => $tarifa->id, 'producto_id' => $producto->id,
            'precio_planta' => 8, 'precio_delivery' => 10, 'precio_mayor_planta' => 7, 'precio_mayor_delivery' => 9,
        ]);

        return $producto;
    });
}

it('asigna los datos existentes y nuevos a la empresa principal', function (): void {
    $principal = empresaPrueba(['razon_social' => 'Agua Norte S.A.C.', 'ruc' => '20123456789', 'direccion' => 'Planta Norte']);
    $cliente = Cliente::create(['tipo_cliente' => 'Persona', 'nombre' => 'Sin contexto', 'documento' => '70000099', 'password' => 'ClaveSegura123', 'estado' => true]);

    expect($cliente->empresa_id)->toBe($principal->id)
        ->and(app(EmpresaActual::class)->id())->toBeNull();
});

it('impide que una empresa vea o abra clientes de otra', function (): void {
    $norte = empresaPrueba(['razon_social' => 'Agua Norte S.A.C.', 'ruc' => '20123456789', 'direccion' => 'Planta Norte']);
    $sur = segundaEmpresa();
    $clienteNorte = clienteDeEmpresa($norte, 'Cliente Norte');
    clienteDeEmpresa($sur, 'Cliente Sur');
    $operadorSur = operadorDeEmpresa($sur, '72220001', ['modulo clientes']);

    $this->actingAs($operadorSur)->get(route('clientes.index'))
        ->assertOk()
        ->assertSee('Cliente Sur')
        ->assertDontSee('Cliente Norte');

    $this->actingAs($operadorSur)->get(route('clientes.show', $clienteNorte))->assertNotFound();
    expect(app(EmpresaActual::class)->id())->toBeNull();
});

it('permite repetir documentos y códigos entre empresas pero no dentro de la misma', function (): void {
    $norte = empresaPrueba(['razon_social' => 'Agua Norte S.A.C.', 'ruc' => '20123456789', 'direccion' => 'Planta Norte']);
    $sur = segundaEmpresa();

    clienteDeEmpresa($norte, 'Cliente Norte', '75556666');
    clienteDeEmpresa($sur, 'Cliente Sur', '75556666');
    enEmpresa($norte, fn () => Proveedor::create(['ruc_dni' => '20555444333', 'razon_social' => 'Tapas Norte', 'categoria_insumo' => 'envases']));
    enEmpresa($sur, fn () => Proveedor::create(['ruc_dni' => '20555444333', 'razon_social' => 'Tapas Sur', 'categoria_insumo' => 'envases']));

    expect(Cliente::entreEmpresas()->where('documento', '75556666')->count())->toBe(2)
        ->and(Proveedor::entreEmpresas()->where('ruc_dni', '20555444333')->count())->toBe(2);

    expect(fn () => clienteDeEmpresa($sur, 'Duplicado Sur', '75556666'))
        ->toThrow(QueryException::class);
});

it('valida documentos únicos solo dentro de la empresa del operador', function (): void {
    $norte = empresaPrueba(['razon_social' => 'Agua Norte S.A.C.', 'ruc' => '20123456789', 'direccion' => 'Planta Norte']);
    $sur = segundaEmpresa();
    clienteDeEmpresa($norte, 'Cliente Norte', '76667777');
    $operadorSur = operadorDeEmpresa($sur, '72220002', ['modulo clientes']);

    $this->actingAs($operadorSur)->post(route('clientes.store'), [
        'tipo_cliente' => 'Persona', 'documento' => '76667777', 'nombre' => 'Cliente Sur Nuevo',
        'condicion_pago' => 'Contado', 'comprobante_predeterminado' => 'Boleta',
    ])->assertSessionDoesntHaveErrors('documento');
});

it('publica en la app solo el catálogo de la empresa solicitada', function (): void {
    $norte = empresaPrueba(['codigo' => 'agua-norte', 'razon_social' => 'Agua Norte S.A.C.', 'ruc' => '20123456789', 'direccion' => 'Planta Norte']);
    $sur = segundaEmpresa();
    productoPublicado($norte, 'Bidón Norte');
    productoPublicado($sur, 'Bidón Sur');

    $nombres = fn (string $empresa) => collect($this->getJson('/api/catalogo', ['X-Empresa' => $empresa])->assertOk()->json('data'))
        ->pluck('productos')->flatten(1)->pluck('nombreProducto')->all();

    expect($nombres('agua-sur'))->toBe(['Bidón Sur'])
        ->and($nombres('agua-norte'))->toBe(['Bidón Norte']);

    $this->getJson('/api/catalogo')
        ->assertStatus(422)
        ->assertJsonPath('message', 'Indica la empresa con la que deseas operar.');
    $this->getJson('/api/catalogo', ['X-Empresa' => 'no-existe'])->assertNotFound();
});

it('autentica clientes de la app dentro de su propia empresa', function (): void {
    $norte = empresaPrueba(['codigo' => 'agua-norte', 'razon_social' => 'Agua Norte S.A.C.', 'ruc' => '20123456789', 'direccion' => 'Planta Norte']);
    $sur = segundaEmpresa();
    clienteDeEmpresa($sur, 'Cliente Sur', '78889999');

    $this->postJson('/api/login', ['perfil' => 'cliente', 'documento' => '78889999', 'password' => 'ClaveSegura123'], ['X-Empresa' => 'agua-norte'])
        ->assertUnauthorized();

    $token = $this->postJson('/api/login', ['perfil' => 'cliente', 'documento' => '78889999', 'password' => 'ClaveSegura123'], ['X-Empresa' => 'agua-sur'])
        ->assertOk()
        ->json('data.token');

    productoPublicado($norte, 'Bidón Norte');
    productoPublicado($sur, 'Bidón Sur');
    $nombres = collect($this->withToken($token)->getJson('/api/catalogo', ['X-Empresa' => 'agua-norte'])->assertOk()->json('data'))
        ->pluck('productos')->flatten(1)->pluck('nombreProducto')->all();

    // La cabecera pública no aplica en rutas autenticadas: el catálogo es público, pero el
    // perfil autenticado siempre resuelve la empresa del cliente.
    expect($nombres)->toBe(['Bidón Norte']);
    $this->withToken($token)->getJson('/api/perfil')->assertOk()->assertJsonPath('data.usuario.nombre', 'Cliente Sur');
});

it('lleva una cadena de kardex independiente e íntegra por empresa', function (): void {
    $norte = empresaPrueba(['razon_social' => 'Agua Norte S.A.C.', 'ruc' => '20123456789', 'direccion' => 'Planta Norte']);
    $sur = segundaEmpresa();
    $kardex = app(KardexService::class);

    foreach ([$norte, $sur, $norte] as $indice => $empresa) {
        enEmpresa($empresa, function () use ($kardex, $empresa, $indice): void {
            $operador = User::factory()->create(['dni' => '7333000'.$indice]);
            $producto = Producto::create([
                'nombreProducto' => 'Bidón '.$empresa->codigo.' '.$indice, 'estado' => true, 'unidad_medida' => 'UND',
                'stock' => 0, 'stock_minimo' => 1, 'tipoProducto' => 'botella_descartable',
            ]);
            $kardex->registrarIngreso($producto, 5, 'Producción de prueba', userId: $operador->id);
        });
    }

    $secuencias = fn (Empresa $empresa) => enEmpresa($empresa, fn () => HistorialInventario::query()->orderBy('secuencia')->pluck('secuencia')->all());

    expect($secuencias($norte))->toBe([1, 2])
        ->and($secuencias($sur))->toBe([1])
        ->and(enEmpresa($norte, fn () => $kardex->verificarIntegridad()['valido']))->toBeTrue()
        ->and(enEmpresa($sur, fn () => $kardex->verificarIntegridad()['valido']))->toBeTrue()
        ->and(enEmpresa($norte, fn () => $kardex->estadoIntegridad()))->toBeTrue();
});
