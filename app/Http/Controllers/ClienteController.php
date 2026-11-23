<?php

namespace App\Http\Controllers;

use App\Http\Requests\GuardarClienteDireccionRequest;
use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\ClienteDireccion;
use App\Models\Sede;
use App\Models\User;
use App\Models\Venta;
use App\Models\ZonaReparto;
use App\Services\ClasificacionTerritorialService;
use App\Services\ClienteActivationService;
use App\Services\DeliveryService;
use App\Services\SedeOperativaService;
use App\Support\ReglaEmpresa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClienteController extends Controller
{
    public function __construct(
        private readonly ClasificacionTerritorialService $territorios,
        private readonly ClienteActivationService $activacionClientes,
        private readonly SedeOperativaService $sedesOperativas,
    ) {}

    /**
     * Muestra la lista de clientes con filtros y paginación.
     */
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'tipo' => ['nullable', 'in:Persona,Empresa'],
            'estado' => ['nullable', 'boolean'],
        ]);
        $search = trim($filtros['search'] ?? '');
        $query = Cliente::query()->buscar($search);

        if ($request->user() instanceof User) {
            $query = $this->sedesOperativas->aplicarAlcance($query, $request->user());
        }

        // 2. Filtro por Tipo de Cliente (Persona/Empresa)
        $query->when(isset($filtros['tipo']), fn ($query) => $query->where('tipo_cliente', $filtros['tipo']));

        // 3. Control de Estado Protegido (Por defecto activos)
        if (array_key_exists('estado', $filtros)) {
            $query->where('estado', (bool) $filtros['estado']);
        } else {
            $query->activos();
        }

        // 4. Ordenar por los más recientes y paginar
        $clientes = $query->with(['direccionPredeterminada.sede', 'direccionPredeterminada.zonaReparto'])
            ->withCount([
                'direcciones as direcciones_activas_count' => fn ($query) => $query->where('activo', true),
                'direcciones as direcciones_sin_clasificar_count' => fn ($query) => $query->where('activo', true)->where('estado_clasificacion', ClienteDireccion::SIN_CLASIFICAR),
            ])->latest()->paginate(10)->withQueryString();

        $sedesQuery = Sede::query()->where('activo', true);
        if ($request->user() instanceof User) {
            $sedesQuery = $this->sedesOperativas->limitarSedes($sedesQuery, $request->user());
        }
        $sedes = $sedesQuery->with(['zonas' => fn ($q) => $q->where('activo', true)->orderBy('nombre')])->orderBy('nombre')->get();

        $erroresCliente = request()->session()->get('errors', new \Illuminate\Support\MessageBag)->toArray();
        $erroresCliente = array_map(
            fn ($mensajes) => implode(' ', is_array($mensajes) ? $mensajes : [$mensajes]),
            $erroresCliente,
        );

        return view('clientes.index', compact('clientes', 'search', 'sedes', 'erroresCliente'));
    }

    /**
     * Almacena un nuevo cliente en la base de datos.
     */
    public function store(Request $request)
    {
        $validated = $request->validate($this->reglasValidacion($request), $this->mensajesValidacion());
        $validated = $this->normalizarTelefonoWhatsapp($validated);
        // La cuenta comercial se crea sin una contraseña conocida por el operador.
        // El cliente definirá la suya mediante un enlace temporal de activación.
        $validated['password'] = Str::random(64);
        $validated['acceso_app_estado'] = Cliente::ACCESO_PENDIENTE;
        $validated['acceso_app_activado_at'] = null;
        $validated['creado_como_express'] = true;
        $validated['estado'] = true;
        $territorio = $this->territorios->clasificar(isset($validated['zona_reparto_id']) ? (int) $validated['zona_reparto_id'] : null);
        $territorio = $this->restringirTerritorio($request, $territorio);
        $aliasDireccion = trim((string) ($validated['direccion_alias'] ?? ''));
        unset($validated['direccion_alias']);
        $validated = $this->aplicarTerritorioDerivado($validated, $territorio);

        $cliente = DB::transaction(function () use ($validated, $aliasDireccion): Cliente {
            $cliente = Cliente::create($validated);
            if (filled($validated['direccion'] ?? null)) {
                $this->territorios->crearDireccion($cliente, [
                    'alias' => $aliasDireccion,
                    'direccion' => $validated['direccion'],
                    'referencia' => $validated['referencia'] ?? null,
                    'zona_reparto_id' => $validated['zona_reparto_id'] ?? null,
                    'zona_sugerida' => $validated['zona_reparto_id'] ? null : ($validated['sector'] ?? null),
                    'es_predeterminada' => true,
                ]);
            }

            return $cliente;
        }, 3);

        Actividad::registrar(
            'cliente',
            'Nuevo cliente registrado',
            "{$cliente->nombre} ({$cliente->tipo_cliente}) se unió al sistema"
        );

        $invitacionEnviada = $this->activacionClientes->enviarInvitacion(
            $cliente,
            $request->user(),
            $request->ip(),
        );

        return redirect()->route('clientes.index')->with(
            'success',
            $invitacionEnviada
                ? 'Cliente registrado. Enviamos a su correo un enlace temporal para que cree su contraseña.'
                : 'Cliente registrado. Su acceso móvil queda pendiente hasta registrar un correo y enviar la activación.',
        );
    }

    /**
     * Muestra el perfil del cliente, su mora y su historial de despachos.
     */
    public function show(Cliente $cliente, ?Request $request = null)
    {
        $request ??= request();
        $this->autorizarCliente($request, $cliente);
        $cliente->load(['envasesPorTipo.tipoEnvase', 'direcciones.sede', 'direcciones.zonaReparto']);
        $sedesQuery = Sede::query()->where('activo', true);
        if ($request->user() instanceof User) {
            $sedesQuery = $this->sedesOperativas->limitarSedes($sedesQuery, $request->user());
        }
        $sedes = $sedesQuery
            ->with(['zonas' => fn ($query) => $query->where('activo', true)->orderBy('nombre')])
            ->orderBy('nombre')->get();
        // La cuenta por cobrar es la fuente de verdad: refleja abonos parciales y pagos totales.
        $montoMoraCliente = (float) $cliente->deudas()
            ->conSaldo()
            ->sum('saldo');

        $historialDespachos = Venta::where('cliente_id', $cliente->id)
            ->with(['detalles.producto'])
            ->orderBy('id', 'desc')
            ->get();

        return view('clientes.show', compact('cliente', 'montoMoraCliente', 'historialDespachos', 'sedes'));
    }

    /**
     * Actualiza los datos de un cliente existente.
     */
    public function update(Request $request, Cliente $cliente)
    {
        $this->autorizarCliente($request, $cliente);
        $validated = $request->validate($this->reglasValidacion($request, $cliente->id), $this->mensajesValidacion());
        $validated = $this->normalizarTelefonoWhatsapp($validated);
        $emailAnterior = mb_strtolower(trim((string) $cliente->email));
        $emailNuevo = mb_strtolower(trim((string) ($validated['email'] ?? '')));
        $emailCambio = $emailAnterior !== $emailNuevo;
        $territorio = $this->territorios->clasificar(isset($validated['zona_reparto_id']) ? (int) $validated['zona_reparto_id'] : null);
        $territorio = $this->restringirTerritorio($request, $territorio);
        $aliasDireccion = trim((string) ($validated['direccion_alias'] ?? ''));
        unset($validated['direccion_alias']);
        $validated = $this->aplicarTerritorioDerivado($validated, $territorio);

        DB::transaction(function () use ($cliente, $validated, $aliasDireccion, $emailCambio): void {
            $cliente->update($validated);
            if ($emailCambio && $cliente->acceso_app_estado === Cliente::ACCESO_PENDIENTE) {
                $this->activacionClientes->invalidarInvitaciones($cliente);
            }
            if (! filled($validated['direccion'] ?? null)) {
                return;
            }
            $datosDireccion = [
                'alias' => $aliasDireccion,
                'direccion' => $validated['direccion'],
                'referencia' => $validated['referencia'] ?? null,
                'zona_reparto_id' => $validated['zona_reparto_id'] ?? null,
                'zona_sugerida' => $validated['zona_reparto_id'] ? null : ($validated['sector'] ?? null),
                'es_predeterminada' => true,
            ];
            $direccion = $cliente->direccionPredeterminada()->first();
            $direccion
                ? $this->territorios->actualizarDireccion($direccion, $datosDireccion)
                : $this->territorios->crearDireccion($cliente, $datosDireccion);
        }, 3);

        Actividad::registrar(
            'cliente',
            'Cliente actualizado',
            "Se actualizaron los datos de {$cliente->nombre}"
        );

        if ($emailCambio && $cliente->acceso_app_estado === Cliente::ACCESO_PENDIENTE && filled($cliente->email)) {
            $this->activacionClientes->enviarInvitacion($cliente->fresh(), $request->user(), $request->ip());
        }

        return redirect()->route('clientes.index')->with('success', 'Cliente actualizado exitosamente.');
    }

    /**
     * Cambia el estado (Activo/Inactivo) de un cliente.
     */
    public function destroy(Request $request, Cliente $cliente)
    {
        $this->autorizarCliente($request, $cliente);
        $resultado = DB::transaction(function () use ($cliente): array {
            $bloqueado = Cliente::query()->lockForUpdate()->findOrFail($cliente->id);
            if ($bloqueado->estado && $bloqueado->pedidos()->whereIn('estado_entrega', [
                DeliveryService::PENDIENTE,
                DeliveryService::ASIGNADO,
                DeliveryService::EN_RUTA,
                DeliveryService::REPROGRAMACION_PENDIENTE,
            ])->exists()) {
                return ['error' => 'No se puede desactivar al cliente porque conserva pedidos abiertos o en reparto.'];
            }

            $bloqueado->update(['estado' => ! $bloqueado->estado]);
            if (! $bloqueado->estado) {
                $bloqueado->tokens()->delete();
                $this->activacionClientes->invalidarInvitaciones($bloqueado);
            }

            return ['cliente' => $bloqueado];
        }, 3);

        if (isset($resultado['error'])) {
            return back()->with('error', $resultado['error']);
        }

        /** @var Cliente $clienteActualizado */
        $clienteActualizado = $resultado['cliente'];

        $estadoTexto = $clienteActualizado->estado ? 'activado' : 'desactivado';
        $mensaje = "Cliente {$estadoTexto} con éxito.";

        Actividad::registrar(
            'cliente',
            "Cliente {$estadoTexto}",
            "El cliente {$clienteActualizado->nombre} fue {$estadoTexto} en el sistema",
            (int) $request->user()->getKey(),
        );

        return redirect()->route('clientes.index')->with('success', $mensaje);
    }

    public function storeDireccion(GuardarClienteDireccionRequest $request, Cliente $cliente)
    {
        $this->autorizarCliente($request, $cliente);
        $datos = $this->restringirZonaDeDireccion($request, $request->validated());
        $this->territorios->crearDireccion($cliente, $datos, (int) $request->user()->getKey());

        return back()->with('success', 'Dirección registrada correctamente.');
    }

    public function updateDireccion(GuardarClienteDireccionRequest $request, Cliente $cliente, ClienteDireccion $direccion)
    {
        $this->autorizarCliente($request, $cliente);
        abort_unless((int) $direccion->cliente_id === (int) $cliente->id, 404);
        $datos = $this->restringirZonaDeDireccion($request, $request->validated());
        $this->territorios->actualizarDireccion($direccion, $datos, (int) $request->user()->getKey());

        return back()->with('success', 'Dirección actualizada correctamente.');
    }

    public function predeterminarDireccion(Request $request, Cliente $cliente, ClienteDireccion $direccion)
    {
        $this->autorizarCliente($request, $cliente);
        abort_unless((int) $direccion->cliente_id === (int) $cliente->id, 404);
        $this->territorios->marcarPredeterminada($direccion, (int) $request->user()->getKey());

        return back()->with('success', 'Dirección predeterminada actualizada.');
    }

    public function destroyDireccion(Request $request, Cliente $cliente, ClienteDireccion $direccion)
    {
        $this->autorizarCliente($request, $cliente);
        abort_unless((int) $direccion->cliente_id === (int) $cliente->id, 404);
        $this->territorios->desactivarDireccion($direccion, (int) $request->user()->getKey());

        return back()->with('success', 'Dirección desactivada sin eliminar su historial.');
    }

    public function activarDireccion(Request $request, Cliente $cliente, ClienteDireccion $direccion)
    {
        $this->autorizarCliente($request, $cliente);
        abort_unless((int) $direccion->cliente_id === (int) $cliente->id, 404);
        $reactivada = $this->territorios->activarDireccion($direccion, (int) $request->user()->getKey());

        return back()->with(
            'success',
            $reactivada->estado_clasificacion === ClienteDireccion::CLASIFICADA
                ? 'Dirección reactivada y lista para reparto.'
                : 'Dirección reactivada. Debe clasificarse antes de asignarla a un reparto.',
        );
    }

    public function reenviarActivacion(Request $request, Cliente $cliente)
    {
        $this->autorizarCliente($request, $cliente);
        if ($cliente->acceso_app_estado !== Cliente::ACCESO_PENDIENTE) {
            return back()->with('error', 'La cuenta móvil de este cliente no está pendiente de activación.');
        }

        if (! filled($cliente->email)) {
            return back()->with('error', 'Registra primero un correo válido para enviar la activación.');
        }

        $enviada = $this->activacionClientes->enviarInvitacion($cliente, $request->user(), $request->ip());

        return back()->with(
            $enviada ? 'success' : 'error',
            $enviada
                ? 'Enviamos un nuevo enlace de activación al correo del cliente.'
                : 'Ya se envió un enlace recientemente. Espera un minuto antes de solicitar otro.',
        );
    }

    /**
     * API para buscar clientes activos rápidamente (ej. desde el módulo de ventas).
     */
    public function buscarActivosApi(Request $request)
    {
        $search = $request->input('search');

        if (empty($search)) {
            return response()->json([]);
        }

        $clientes = Cliente::query()
            ->activos()
            ->buscar($search)
            ->with(['direcciones' => fn ($query) => $query->where('activo', true)->with(['sede', 'zonaReparto'])])
            ->select('id', 'nombre', 'documento', 'tipo_cliente', 'condicion_pago', 'comprobante_predeterminado', 'telefono', 'telefono_whatsapp', 'email', 'direccion', 'referencia', 'sede_id', 'zona_reparto_id', 'distrito', 'sector', 'estado', 'envases_en_poder');

        if ($request->user() instanceof User) {
            $clientes = $this->sedesOperativas->aplicarAlcance($clientes, $request->user());
        }

        $clientes = $clientes->take(10)->get();

        return response()->json($clientes);
    }

    /**
     * Fuerza la sede propia en el territorio del cliente cuando el usuario
     * tiene alcance de sucursal y rechaza zonas de otra sucursal.
     *
     * @param  array{zona_reparto_id:?int,sede_id:?int,estado_clasificacion:string,distrito:?string,sector:?string}  $territorio
     * @return array{zona_reparto_id:?int,sede_id:?int,estado_clasificacion:string,distrito:?string,sector:?string}
     */
    private function restringirTerritorio(Request $request, array $territorio): array
    {
        $actor = $request->user();
        if (! $actor instanceof User || ! $this->sedesOperativas->limitadoASuSede($actor)) {
            return $territorio;
        }

        $sede = $this->sedesOperativas->sedeLimite($actor);
        if ($sede === null) {
            throw ValidationException::withMessages([
                'zona_reparto_id' => 'Su cuenta no tiene una sucursal activa asignada.',
            ]);
        }

        $sedeTerritorio = $territorio['sede_id'] ?? null;
        if ($sedeTerritorio !== null && (int) $sedeTerritorio !== (int) $sede->getKey()) {
            throw ValidationException::withMessages([
                'zona_reparto_id' => 'La zona seleccionada pertenece a otra sucursal.',
            ]);
        }

        $territorio['sede_id'] = (int) $sede->getKey();

        return $territorio;
    }

    /**
     * Impide que un operador con alcance de sucursal registre direcciones que
     * apunten a zonas de otra sucursal. La sede de la dirección se deriva de la
     * zona, por lo que esta validación cierra la escritura cruzada de territorio.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function restringirZonaDeDireccion(Request $request, array $datos): array
    {
        $actor = $request->user();
        if (! $actor instanceof User || ! $this->sedesOperativas->limitadoASuSede($actor)) {
            return $datos;
        }

        $sede = $this->sedesOperativas->sedeLimite($actor);
        if ($sede === null) {
            throw ValidationException::withMessages([
                'zona_reparto_id' => 'Su cuenta no tiene una sucursal activa asignada.',
            ]);
        }

        $zonaId = isset($datos['zona_reparto_id']) && $datos['zona_reparto_id'] !== null
            ? (int) $datos['zona_reparto_id']
            : null;

        if ($zonaId !== null) {
            $zona = ZonaReparto::query()->find($zonaId);
            if (! $zona || (int) $zona->sede_id !== (int) $sede->getKey()) {
                throw ValidationException::withMessages([
                    'zona_reparto_id' => 'La zona seleccionada pertenece a otra sucursal.',
                ]);
            }
        }

        return $datos;
    }

    private function autorizarCliente(Request $request, Cliente $cliente): void
    {
        $actor = $request->user();
        if ($actor instanceof User) {
            $this->sedesOperativas->autorizarSedeDe($actor, $cliente->sede_id);
        }
    }

    /**
     * Reglas de validación centralizadas para evitar duplicidad.
     */
    private function reglasValidacion(Request $request, $clienteId = null)
    {
        $longitudRegla = $request->input('tipo_cliente') === 'Persona' ? 'digits:8' : 'digits:11';
        $uniqueRule = ReglaEmpresa::unica('clientes', 'documento')->ignore($clienteId);
        $emailUniqueRule = ReglaEmpresa::unica('clientes', 'email');
        if ($clienteId) {
            $emailUniqueRule->ignore($clienteId);
        }

        $reglas = [
            'tipo_cliente' => 'required|in:Persona,Empresa',
            'nombre' => 'required|string|max:255',
            'documento' => ['required', 'numeric', $longitudRegla, $uniqueRule],
            'telefono' => ['nullable', 'digits:9'],
            'telefono_whatsapp' => ['nullable', 'digits:9'],
            'email' => ['nullable', 'email:rfc', 'max:255', $emailUniqueRule],
            'direccion' => 'nullable|string|max:255',
            'referencia' => 'nullable|string|max:255',
            'direccion_alias' => 'nullable|required_with:direccion|string|max:50',
            'zona_reparto_id' => ['nullable', 'integer', Rule::exists('zonas_reparto', 'id')->where('activo', true)],
            'zona_sugerida' => ['nullable', Rule::requiredIf(fn (): bool => $request->filled('direccion') && ! $request->filled('zona_reparto_id')), 'string', 'max:150'],
            'condicion_pago' => 'required|in:Contado,Semanal,Mensual,Credito',
            'comprobante_predeterminado' => 'required|in:Boleta,Factura',
            'observaciones' => 'nullable|string',
        ];

        if ($clienteId) {
            $reglas['estado'] = 'required|boolean';
        }

        return $reglas;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  array{zona_reparto_id:?int,sede_id:?int,estado_clasificacion:string,distrito:?string,sector:?string}  $territorio
     * @return array<string, mixed>
     */
    private function aplicarTerritorioDerivado(array $datos, array $territorio): array
    {
        $datos['zona_reparto_id'] = $territorio['zona_reparto_id'];
        $datos['sede_id'] = $territorio['sede_id'];
        $datos['distrito'] = $territorio['distrito'];
        $datos['sector'] = $territorio['sector'] ?? ($datos['zona_sugerida'] ?? null);
        unset($datos['zona_sugerida']);

        return $datos;
    }

    /**
     * Guarda null cuando el cliente usa el mismo número para llamadas y
     * WhatsApp, de modo que la app y la web apliquen el respaldo automático.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function normalizarTelefonoWhatsapp(array $datos): array
    {
        $whatsapp = $datos['telefono_whatsapp'] ?? null;

        if (! filled($whatsapp) || $whatsapp === ($datos['telefono'] ?? null)) {
            $datos['telefono_whatsapp'] = null;
        }

        return $datos;
    }

    /**
     * Mensajes personalizados de validación.
     */
    private function mensajesValidacion()
    {
        return [
            'documento.numeric' => 'El documento debe contener únicamente números.',
            'documento.digits' => 'El documento debe tener exactamente :digits dígitos.',
            'documento.unique' => 'Este número de documento ya se encuentra registrado en el sistema.',
            'email.unique' => 'Este correo electrónico ya pertenece a otro cliente.',
            'telefono.digits' => 'El teléfono debe contener exactamente 9 dígitos.',
            'telefono_whatsapp.digits' => 'El número de WhatsApp debe contener exactamente 9 dígitos.',
        ];
    }
}
