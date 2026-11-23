<?php

use App\Models\Cliente;
use App\Models\Sede;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function operadorModalClientes(string $dni = '79345678'): User
{
    $sede = Sede::create([
        'codigo' => 'MOD-'.$dni,
        'nombre' => 'Sede modal '.$dni,
        'activo' => true,
        'es_principal' => true,
    ]);

    $rol = Role::findOrCreate('Rol modal clientes', 'web');
    $rol->syncPermissions([Permission::findOrCreate('modulo clientes', 'web')]);

    $usuario = User::factory()->create([
        'dni' => $dni,
        'usuario' => 'modal'.$dni,
        'sede_id' => $sede->id,
        'estado' => true,
    ]);
    $usuario->assignRole($rol);

    return $usuario;
}

it('renderiza el asistente de alta de clientes con sus tres pasos y restricciones', function (): void {
    $operador = operadorModalClientes();

    $respuesta = $this->actingAs($operador)->get(route('clientes.index'))->assertOk();

    $respuesta
        ->assertSee('data-testid="modal-cliente"', false)
        ->assertSee('data-testid="paso-cliente-1"', false)
        ->assertSee('data-testid="paso-cliente-2"', false)
        ->assertSee('data-testid="paso-cliente-3"', false)
        ->assertSee('data-testid="resumen-errores-cliente"', false)
        ->assertSee('data-testid="boton-continuar-cliente"', false)
        ->assertSee('data-testid="boton-guardar-cliente"', false)
        ->assertSee('pasoValidoCliente', false)
        ->assertSee('pasoDesbloqueadoCliente', false)
        ->assertSee('abrirModalNuevo', false)
        ->assertSee('abrirModalEdicion', false)
        ->assertSee('cerrarModalCliente', false)
        ->assertSee("x-data='{", false)
        ->assertSee('cliente: {', false)
        ->assertDontSee('JSON.parse(', false)
        ->assertSee('name="telefono_whatsapp"', false)
        ->assertSee('Usar el mismo número para WhatsApp', false)
        ->assertSee('whatsapp_mismo_telefono', false)
        ->assertSee('novalidate', false);
});

it('reabre el asistente en el paso con error cuando el servidor rechaza el alta', function (): void {
    $operador = operadorModalClientes('79345679');

    // Se sigue el redirect en la misma petición para validar el flujo real: el modal debe
    // reabrirse en el paso 1 con los mensajes del servidor y el documento ya escrito.
    $this->followingRedirects()
        ->actingAs($operador)
        ->from(route('clientes.index'))
        ->post(route('clientes.store'), [
            'tipo_cliente' => 'Persona',
            'documento' => '123',
            'nombre' => '',
            'condicion_pago' => 'Contado',
            'comprobante_predeterminado' => 'Boleta',
        ])
        ->assertOk()
        ->assertSee('openModal: true', false)
        ->assertSee('pasoCliente: 1', false)
        ->assertSee('El documento debe tener exactamente 8', false)
        ->assertSee('El campo nombre es obligatorio.', false)
        ->assertSee('&quot;documento&quot;:&quot;123&quot;', false)
        ->assertSee('&quot;nombre&quot;:&quot;&quot;', false);
});

it('registra un número de WhatsApp distinto al teléfono de llamadas', function (): void {
    $operador = operadorModalClientes('79345680');

    $this->actingAs($operador)
        ->post(route('clientes.store'), [
            'tipo_cliente' => 'Persona',
            'nombre' => 'Cliente Dos Números',
            'documento' => '71234567',
            'telefono' => '987654321',
            'telefono_whatsapp' => '912345678',
            'condicion_pago' => 'Contado',
            'comprobante_predeterminado' => 'Boleta',
        ])
        ->assertRedirect(route('clientes.index'));

    $cliente = Cliente::where('documento', '71234567')->firstOrFail();

    expect($cliente->telefono)->toBe('987654321')
        ->and($cliente->telefono_whatsapp)->toBe('912345678')
        ->and($cliente->telefonoParaLlamar())->toBe('987654321')
        ->and($cliente->telefonoParaWhatsapp())->toBe('912345678')
        ->and($cliente->whatsappInternacional())->toBe('51912345678');
});

it('usa el teléfono de llamadas como respaldo cuando no se registra WhatsApp', function (): void {
    $operador = operadorModalClientes('79345681');

    $this->actingAs($operador)
        ->post(route('clientes.store'), [
            'tipo_cliente' => 'Persona',
            'nombre' => 'Cliente Un Solo Número',
            'documento' => '71234568',
            'telefono' => '987654322',
            'telefono_whatsapp' => '',
            'condicion_pago' => 'Contado',
            'comprobante_predeterminado' => 'Boleta',
        ])
        ->assertRedirect(route('clientes.index'));

    $cliente = Cliente::where('documento', '71234568')->firstOrFail();

    expect($cliente->telefono_whatsapp)->toBeNull()
        ->and($cliente->telefonoParaWhatsapp())->toBe('987654322')
        ->and($cliente->whatsappInternacional())->toBe('51987654322');
});

it('rechaza un número de WhatsApp con formato inválido', function (): void {
    $operador = operadorModalClientes('79345682');

    $this->followingRedirects()
        ->actingAs($operador)
        ->from(route('clientes.index'))
        ->post(route('clientes.store'), [
            'tipo_cliente' => 'Persona',
            'nombre' => 'Cliente WhatsApp Inválido',
            'documento' => '71234569',
            'telefono' => '987654323',
            'telefono_whatsapp' => '12345',
            'condicion_pago' => 'Contado',
            'comprobante_predeterminado' => 'Boleta',
        ])
        ->assertOk()
        ->assertSee('openModal: true', false)
        ->assertSee('pasoCliente: 2', false)
        ->assertSee('El número de WhatsApp debe contener exactamente 9 dígitos.');

    expect(Cliente::where('documento', '71234569')->exists())->toBeFalse();
});

it('limpia el WhatsApp almacenado cuando se elige usar el teléfono de llamadas', function (): void {
    $operador = operadorModalClientes('79345683');
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente WhatsApp Previo',
        'documento' => '71234570',
        'telefono' => '987654324',
        'telefono_whatsapp' => '912345679',
        'sede_id' => $operador->sede_id,
        'password' => 'secret123',
        'estado' => true,
    ]);

    $this->actingAs($operador)
        ->put(route('clientes.update', $cliente), [
            'tipo_cliente' => 'Persona',
            'nombre' => 'Cliente WhatsApp Previo',
            'documento' => '71234570',
            'telefono' => '987654324',
            'condicion_pago' => 'Contado',
            'comprobante_predeterminado' => 'Boleta',
            'estado' => '1',
        ])
        ->assertRedirect(route('clientes.index'));

    expect($cliente->fresh()->telefono_whatsapp)->toBeNull()
        ->and($cliente->fresh()->telefonoParaWhatsapp())->toBe('987654324');
});
