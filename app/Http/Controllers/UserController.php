<?php

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Models\CierreCaja;
use App\Models\RepartoLote;
use App\Models\Sede;
use App\Models\User;
use App\Models\ZonaReparto;
use App\Services\AprovisionamientoEmpresaService;
use App\Services\SedeOperativaService;
use App\Support\ReglaEmpresa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    /** Roles que un Administrador de sucursal puede asignar a su personal. */
    private const ROLES_OPERATIVOS_ASIGNABLES = [
        'Jefe de Planta',
        'Almacenero',
        'Cajero/Vendedor',
        'Repartidor',
    ];

    /** El administrador de empresa puede administrar sucursales, no crear pares con su mismo nivel. */
    private const ROLES_ADMIN_EMPRESA_ASIGNABLES = [
        'Administrador de sucursal',
        'Jefe de Planta',
        'Almacenero',
        'Cajero/Vendedor',
        'Repartidor',
    ];

    private readonly SedeOperativaService $sedesOperativas;

    public function __construct(SedeOperativaService $sedesOperativas)
    {
        $this->sedesOperativas = $sedesOperativas;
    }

    /**
     * Muestra el listado de usuarios con filtros dinámicos.
     */
    public function index(Request $request)
    {
        $actor = $request->user();
        $esGlobal = $actor instanceof User && $actor->tieneAlcanceGlobal();
        $puedeCambiarSede = $actor instanceof User && $this->sedesOperativas->puedeCambiarContexto($actor);
        $sedeContexto = $actor instanceof User ? $this->sedesOperativas->resolverDesdeRequest($request) : null;
        $sedes = Sede::query()->activas()
            ->when(! $puedeCambiarSede && $actor instanceof User, fn ($query) => $query->whereKey($actor->sede_id))
            ->withCount('usuarios')
            ->orderByDesc('es_principal')->orderBy('nombre')->get();

        $sedeSolicitada = $request->input('sede_id');
        $vistaSolicitada = (string) $request->input('vista', '');
        if ($sedeSolicitada === 'todas') {
            $vistaSolicitada = 'todas';
        } elseif (is_numeric($sedeSolicitada)) {
            $vistaSolicitada = 'sede';
        }
        if (! $puedeCambiarSede) {
            $vistaSolicitada = 'mi_sede';
        } elseif ($vistaSolicitada === '') {
            $vistaSolicitada = 'todas';
        }
        if (! in_array($vistaSolicitada, ['todas', 'mi_sede', 'sede', 'sin_sede', 'globales'], true)) {
            throw ValidationException::withMessages(['vista' => 'La vista de usuarios seleccionada no es válida.']);
        }

        $vistaActual = $vistaSolicitada;
        $mostrarTodas = $vistaActual === 'todas';
        $sedeSeleccionada = null;
        if (in_array($vistaActual, ['sede', 'mi_sede'], true)) {
            $idSolicitado = is_numeric($sedeSolicitada) ? (int) $sedeSolicitada : null;
            if ($vistaActual === 'sede' && $idSolicitado !== null) {
                $sedeSeleccionada = $sedes->firstWhere('id', $idSolicitado);
                if (! $sedeSeleccionada) {
                    throw ValidationException::withMessages(['sede_id' => 'La sede seleccionada debe estar activa y disponible para tu cuenta.']);
                }
            } else {
                $sedeSeleccionada = $sedeContexto
                    ? $sedes->firstWhere('id', $sedeContexto->id)
                    : ($actor instanceof User ? $sedes->firstWhere('id', $actor->sede_id) : null);
            }
        }

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'rol' => ['nullable', 'string', Rule::exists('roles', 'name')],
            'estado' => ['nullable', Rule::in(['0', '1'])],
        ]);

        $roles_lista = $this->rolesAsignables($actor, false);

        // El personal de soporte de la plataforma no forma parte del directorio de la empresa.
        $consultaBase = User::query()->deEmpresa()
            ->with(['roles', 'sede:id,nombre,codigo,activo'])
            ->when($vistaActual === 'todas', fn ($query) => $query->whereHas('sede', fn ($sedes) => $sedes->activas()))
            ->when(in_array($vistaActual, ['sede', 'mi_sede'], true) && $sedeSeleccionada, fn ($query) => $query->where('sede_id', $sedeSeleccionada->id))
            ->when(in_array($vistaActual, ['sede', 'mi_sede'], true) && ! $sedeSeleccionada, fn ($query) => $query->whereRaw('1 = 0'))
            ->when($vistaActual === 'sin_sede', fn ($query) => $query->sinSede())
            ->when($vistaActual === 'globales', fn ($query) => $query->globales());

        $conteosResumen = [
            'todas' => User::query()->deEmpresa()->whereHas('sede', fn ($query) => $query->activas())->count(),
            'sin_sede' => User::query()->deEmpresa()->sinSede()->count(),
            'globales' => User::query()->deEmpresa()->globales()->count(),
        ];

        $metricas = [
            'total' => (clone $consultaBase)->count(),
            'activos' => (clone $consultaBase)->where('estado', true)->count(),
            'inactivos' => (clone $consultaBase)->where('estado', false)->count(),
            'repartidores' => (clone $consultaBase)
                ->whereHas('roles', fn ($roles) => $roles->where('name', 'Repartidor'))
                ->count(),
        ];

        $usuarios = $consultaBase
            ->when(filled($filtros['buscar'] ?? null), function ($query) use ($filtros) {
                $buscar = trim($filtros['buscar']);

                return $query->where(function ($q) use ($buscar) {
                    $q->where('usuario', 'LIKE', "%{$buscar}%")
                        ->orWhere('email', 'LIKE', "%{$buscar}%")
                        ->orWhere('dni', 'LIKE', "%{$buscar}%");
                });
            })
            ->when(filled($filtros['rol'] ?? null), fn ($query) => $query->role($filtros['rol']))
            ->when(array_key_exists('estado', $filtros) && $filtros['estado'] !== null && $filtros['estado'] !== '', fn ($query) => $query->where('estado', $filtros['estado']))
            ->orderBy('usuario')
            ->paginate(12)
            ->withQueryString();

        $sedeAlta = $sedeSeleccionada
            ?? ($sedeContexto ? $sedes->firstWhere('id', $sedeContexto->id) : null)
            ?? $sedes->firstWhere('es_principal', true)
            ?? $sedes->first();

        return view('usuarios.index', compact(
            'usuarios', 'roles_lista', 'sedes', 'sedeSeleccionada', 'mostrarTodas', 'esGlobal', 'metricas',
            'vistaActual', 'conteosResumen', 'sedeAlta', 'puedeCambiarSede'
        ));
    }

    public function create(Request $request)
    {
        $actor = $request->user();
        $roles = $this->rolesAsignables($actor);
        $puedeCambiarSede = $actor instanceof User && $this->sedesOperativas->puedeCambiarContexto($actor);
        $sedes = Sede::query()->where('activo', true)
            ->when(! $puedeCambiarSede && $actor instanceof User, fn ($query) => $query->whereKey($actor->sede_id))
            ->with(['zonas' => fn ($q) => $q->where('activo', true)->orderBy('nombre')])
            ->orderByDesc('es_principal')->orderBy('nombre')->get();
        $sedePreseleccionadaId = is_numeric($request->input('sede_id'))
            ? (int) $request->input('sede_id')
            : ($this->sedesOperativas->resolverDesdeRequest($request)?->id ?? $sedes->firstWhere('es_principal', true)?->id);
        if (! $sedes->contains('id', $sedePreseleccionadaId)) {
            $sedePreseleccionadaId = $sedes->first()?->id;
        }

        return view('usuarios.create', compact('roles', 'sedes', 'sedePreseleccionadaId'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'usuario' => 'required|string|max:255|unique:users',
            'email' => 'required|string|email|max:255|unique:users',
            'dni' => 'required|numeric|digits:8|unique:users',
            'telefono' => ['nullable', 'string', 'regex:/^\d{9}$/'],
            'password' => 'required|string|min:8|confirmed',
            'rol' => ['required', Rule::exists('roles', 'name')->where('estado', true)->whereNot('name', User::ROL_PLATAFORMA)],
            'sede_id' => ['required', 'integer', ReglaEmpresa::existe('sedes', 'id')->where('activo', true)],
            'zonas_reparto' => [Rule::requiredIf($request->input('rol') === 'Repartidor'), 'nullable', 'array', 'min:1'],
            'zonas_reparto.*' => ['integer', 'distinct', ReglaEmpresa::existe('zonas_reparto', 'id')->where('activo', true)],
            'zona_principal_id' => [Rule::requiredIf($request->input('rol') === 'Repartidor'), 'nullable', 'integer', ReglaEmpresa::existe('zonas_reparto', 'id')->where('activo', true)],
            'vehiculo_placa_predeterminada' => ['nullable', 'string', 'max:15', 'regex:/^[A-Za-z0-9\- ]+$/'],
            'capacidad_vehiculo_unidades' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'disponible_reparto' => ['nullable', 'boolean'],
        ]);

        $rolAsignado = Role::findByName((string) $data['rol'], 'web');
        $this->autorizarRolAsignable($request, $rolAsignado);

        $this->sedesOperativas->autorizarOperacion($request->user(), (int) $data['sede_id']);
        $this->validarCobertura($data);

        $user = DB::transaction(function () use ($request, $data) {
            $esRepartidor = $data['rol'] === 'Repartidor';
            $user = User::create([
                'usuario' => $request->usuario,
                'email' => $request->email,
                'dni' => $request->dni,
                'telefono' => $data['telefono'] ?? null,
                'password' => Hash::make($request->password),
                'estado' => $request->has('estado') ? 1 : 0,
                'sede_id' => $data['sede_id'],
                'vehiculo_placa_predeterminada' => $esRepartidor ? strtoupper((string) ($data['vehiculo_placa_predeterminada'] ?? '')) ?: null : null,
                'capacidad_vehiculo_unidades' => $esRepartidor ? ($data['capacidad_vehiculo_unidades'] ?? null) : null,
                'disponible_reparto' => $esRepartidor && $request->boolean('disponible_reparto'),
            ]);

            $user->assignRole($request->rol);
            $this->sincronizarCobertura($user, $data);

            return $user;
        });

        Actividad::registrar(
            'Usuario',
            'Nuevo usuario creado',
            "Se creó la cuenta para '{$user->usuario}' con el rol de {$request->rol}",
            sedeId: $user->sede_id !== null ? (int) $user->sede_id : null,
            sujetoType: User::class,
            sujetoId: (int) $user->id,
            nuevos: ['rol' => $request->rol, 'sede_id' => $user->sede_id, 'estado' => (bool) $user->estado],
        );

        return redirect()->route('usuarios.index')->with('success', 'Usuario creado correctamente.');
    }

    public function edit(Request $request, string $id)
    {
        $usuario = User::findOrFail($id);
        $this->autorizarUsuario($request, $usuario);
        $usuario->load('zonasReparto');
        $actor = $request->user();
        $roles = $this->rolesAsignables($actor, true, $usuario);
        $puedeCambiarSede = $actor instanceof User && $this->sedesOperativas->puedeCambiarContexto($actor);
        $sedes = Sede::query()->where('activo', true)
            ->when(! $puedeCambiarSede, fn ($query) => $query->whereKey($actor->sede_id))
            ->with(['zonas' => fn ($q) => $q->where('activo', true)->orderBy('nombre')])
            ->orderByDesc('es_principal')->orderBy('nombre')->get();

        return view('usuarios.edit', compact('usuario', 'roles', 'sedes'));
    }

    public function update(Request $request, string $id)
    {
        $user = User::findOrFail($id);
        $this->autorizarUsuario($request, $user);

        $data = $request->validate([
            'usuario' => 'required|string|max:255|unique:users,usuario,'.$user->id,
            'email' => 'required|string|email|max:255|unique:users,email,'.$user->id,
            'dni' => 'required|numeric|digits:8|unique:users,dni,'.$user->id,
            'telefono' => ['nullable', 'string', 'regex:/^\d{9}$/'],
            'password' => 'nullable|string|min:8|confirmed',
            'rol' => ['required', Rule::exists('roles', 'name')->where('estado', true)->whereNot('name', User::ROL_PLATAFORMA)],
            'sede_id' => ['required', 'integer', ReglaEmpresa::existe('sedes', 'id')->where('activo', true)],
            'zonas_reparto' => [Rule::requiredIf($request->input('rol') === 'Repartidor'), 'nullable', 'array', 'min:1'],
            'zonas_reparto.*' => ['integer', 'distinct', ReglaEmpresa::existe('zonas_reparto', 'id')->where('activo', true)],
            'zona_principal_id' => [Rule::requiredIf($request->input('rol') === 'Repartidor'), 'nullable', 'integer', ReglaEmpresa::existe('zonas_reparto', 'id')->where('activo', true)],
            'vehiculo_placa_predeterminada' => ['nullable', 'string', 'max:15', 'regex:/^[A-Za-z0-9\- ]+$/'],
            'capacidad_vehiculo_unidades' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'disponible_reparto' => ['nullable', 'boolean'],
        ]);
        $rolAsignadoActual = Role::findByName((string) $data['rol'], 'web');
        $this->autorizarRolAsignable($request, $rolAsignadoActual, $user);

        $this->sedesOperativas->autorizarOperacion($request->user(), (int) $data['sede_id']);
        $this->validarCobertura($data);
        // Procesamos el estado: si viene marcado es 1, si no viene en el request es 0
        $estadoReal = $request->has('estado') ? 1 : 0;
        $anterior = [
            'rol' => $user->roles()->value('name'),
            'sede_id' => $user->sede_id,
            'estado' => $user->estado,
        ];

        DB::transaction(function () use ($request, $data, $estadoReal, $user): void {
            $usuarioBloqueado = User::query()->lockForUpdate()->findOrFail($user->id);
            $this->validarCambioOperativo($usuarioBloqueado, $data, (bool) $estadoReal);

            $usuarioBloqueado->update([
                'usuario' => $request->usuario,
                'email' => $request->email,
                'dni' => $request->dni,
                'telefono' => $data['telefono'] ?? null,
                'estado' => $estadoReal,
                'sede_id' => $data['sede_id'],
                'vehiculo_placa_predeterminada' => $data['rol'] === 'Repartidor' ? strtoupper((string) ($data['vehiculo_placa_predeterminada'] ?? '')) ?: null : null,
                'capacidad_vehiculo_unidades' => $data['rol'] === 'Repartidor' ? ($data['capacidad_vehiculo_unidades'] ?? null) : null,
                'disponible_reparto' => $data['rol'] === 'Repartidor' && $request->boolean('disponible_reparto'),
            ]);

            if ($request->filled('password')) {
                $usuarioBloqueado->update(['password' => Hash::make($request->password)]);
            }

            $usuarioBloqueado->syncRoles($request->rol);
            $this->sincronizarCobertura($usuarioBloqueado, $data);
        });

        Actividad::registrar(
            'Usuario',
            'Usuario actualizado',
            "Se actualizó '{$user->usuario}'. Rol: {$anterior['rol']} → {$data['rol']}; sede: ".($anterior['sede_id'] ?? 'sin sede')." → {$data['sede_id']}; estado: ".($anterior['estado'] ? 'activo' : 'inactivo').' → '.($estadoReal ? 'activo' : 'inactivo').'.',
            sedeId: (int) $data['sede_id'],
            sujetoType: User::class,
            sujetoId: (int) $user->id,
            anteriores: $anterior,
            nuevos: ['rol' => $data['rol'], 'sede_id' => (int) $data['sede_id'], 'estado' => (bool) $estadoReal],
        );

        return redirect()->route('usuarios.index')->with('success', 'Usuario actualizado correctamente.');
    }

    public function destroy(Request $request, string $id)
    {
        $objetivo = User::query()->findOrFail($id);
        $this->autorizarUsuario($request, $objetivo);

        // Buscamos al usuario usando el modelo correcto (User)
        $user = DB::transaction(function () use ($id): User {
            $user = User::query()->lockForUpdate()->findOrFail($id);

            if ($user->estado) {
                $this->validarSinRutaAbierta($user, 'estado', 'No se puede deshabilitar al repartidor mientras tenga una ruta asignada o en curso.');
            }

            $user->estado = ! $user->estado;
            $user->save();

            return $user;
        });

        Actividad::registrar(
            'Usuario',
            $user->estado ? 'Usuario habilitado' : 'Usuario deshabilitado',
            "La cuenta '{$user->usuario}' cambió a estado ".($user->estado ? 'activo.' : 'inactivo.'),
            sedeId: $user->sede_id !== null ? (int) $user->sede_id : null,
            sujetoType: User::class,
            sujetoId: (int) $user->id,
            anteriores: ['estado' => ! $user->estado],
            nuevos: ['estado' => (bool) $user->estado],
        );

        $mensaje = $user->estado ? 'Usuario habilitado correctamente.' : 'Usuario deshabilitado del sistema.';

        return redirect()->route('usuarios.index')->with('success', $mensaje);
    }

    /**
     * Devuelve los roles que el actor puede visualizar/asignar desde el módulo.
     * El rol actual de un administrador solo se conserva al editar su propia cuenta;
     * nunca se ofrece para crear otra cuenta del mismo nivel.
     */
    private function rolesAsignables(?User $actor, bool $soloActivos = true, ?User $objetivo = null)
    {
        $nombresPermitidos = $this->nombresRolesAsignables($actor, $objetivo);

        $consulta = Role::query()
            ->whereIn('name', $nombresPermitidos)
            ->with('permissions')
            ->orderBy('name');

        if ($soloActivos) {
            $consulta->where('estado', true);
        }

        return $consulta->get();
    }

    /**
     * Lista blanca centralizada de roles asignables según el actor.
     * SuperAdmin puede asignar roles empresariales (nunca otro SuperAdmin) dentro
     * del contexto de empresa; el administrador de empresa no puede crear otro
     * administrador de empresa; el administrador de sucursal solo asigna roles
     * operativos de su sede.
     *
     * @return list<string>
     */
    private function nombresRolesAsignables(?User $actor, ?User $objetivo = null): array
    {
        abort_unless($actor instanceof User, 403, 'No tiene autorización para gestionar usuarios.');

        if ($actor->tieneAlcanceGlobal()) {
            return Role::query()
                ->where('name', '!=', User::ROL_PLATAFORMA)
                ->pluck('name')
                ->all();
        }

        if ($actor->hasRole(AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_EMPRESA)) {
            $permitidos = self::ROLES_ADMIN_EMPRESA_ASIGNABLES;

            // Permite conservar el rol propio al editar la cuenta del administrador,
            // pero no asignarlo a una segunda cuenta.
            if ($objetivo !== null
                && $objetivo->is($actor)
                && $objetivo->hasRole(AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_EMPRESA)) {
                $permitidos[] = AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_EMPRESA;
            }

            return $permitidos;
        }

        if ($this->sedesOperativas->esAdministradorSucursal($actor)) {
            $permitidos = self::ROLES_OPERATIVOS_ASIGNABLES;

            // Evita que el formulario de edición del propio administrador de sucursal
            // lo obligue a degradar su rol para guardar otros datos de su cuenta.
            if ($objetivo !== null
                && $objetivo->is($actor)
                && $objetivo->hasRole(AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_SUCURSAL)) {
                $permitidos[] = AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_SUCURSAL;
            }

            return $permitidos;
        }

        // El actor puede consultar el directorio (permiso de módulo) sin tener
        // capacidad de asignar roles. En ese caso la lista queda vacía; las
        // operaciones de escritura siguen protegidas por la lista blanca.
        return [];
    }

    /** Impide asignar un rol que no esté en la lista blanca del actor. */
    private function autorizarRolAsignable(Request $request, Role $rol, ?User $objetivo = null): void
    {
        $actor = $request->user();
        $permitidos = $this->nombresRolesAsignables($actor instanceof User ? $actor : null, $objetivo);

        abort_unless(
            in_array($rol->name, $permitidos, true),
            403,
            'No tiene autorización para asignar el rol seleccionado.'
        );
    }

    private function autorizarUsuario(Request $request, User $usuario): void
    {
        abort_if($usuario->empresa_id === null || $usuario->tieneAlcanceGlobal(), 403, 'El personal de soporte se gestiona desde el panel de plataforma.');

        $actor = $request->user();
        abort_unless($actor instanceof User, 403, 'No tiene autorización para gestionar usuarios.');

        // Un administrador de empresa no puede administrar la cuenta de otro administrador
        // de empresa. Su propia cuenta sí puede editarse conservando el mismo rol.
        if ($usuario->hasRole(AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_EMPRESA)
            && ! $actor->tieneAlcanceGlobal()
            && ! $usuario->is($actor)) {
            abort(403, 'Solo SuperAdmin puede gestionar otra cuenta de Administrador de empresa.');
        }

        // Un administrador de sucursal no puede modificar la cuenta de otro administrador
        // de sucursal, aunque pertenezca a la misma sede.
        if ($usuario->hasRole(AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_SUCURSAL)
            && $this->sedesOperativas->esAdministradorSucursal($actor)
            && ! $usuario->is($actor)) {
            abort(403, 'Un administrador de sucursal no puede gestionar otra cuenta con el mismo nivel.');
        }

        if (! $usuario->sede_id) {
            if (! $this->sedesOperativas->puedeCambiarContexto($actor)) {
                abort(403, 'No tiene autorización para gestionar usuarios sin sede.');
            }

            return;
        }

        $this->sedesOperativas->autorizarOperacion($actor, (int) $usuario->sede_id);
    }

    private function validarCobertura(array $data): void
    {
        if (($data['rol'] ?? null) !== 'Repartidor') {
            return;
        }
        $zonas = collect($data['zonas_reparto'] ?? [])->map(fn ($id) => (int) $id)->unique();
        $principal = isset($data['zona_principal_id']) ? (int) $data['zona_principal_id'] : null;
        if (! isset($data['sede_id']) || $zonas->isEmpty() || ! $principal) {
            throw ValidationException::withMessages(['sede_id' => 'Configura la sede, la zona principal y al menos una zona de cobertura del repartidor.']);
        }
        if ($principal && ! $zonas->contains($principal)) {
            throw ValidationException::withMessages(['zona_principal_id' => 'La zona principal debe estar incluida en la cobertura seleccionada.']);
        }
        if ($zonas->isNotEmpty()) {
            $sedes = ZonaReparto::query()->whereIn('id', $zonas)->pluck('sede_id')->unique();
            if (! isset($data['sede_id']) || $sedes->count() !== 1 || (int) $sedes->first() !== (int) $data['sede_id']) {
                throw ValidationException::withMessages(['zonas_reparto' => 'Todas las zonas deben pertenecer a la sede seleccionada.']);
            }
        }
    }

    private function sincronizarCobertura(User $user, array $data): void
    {
        if (($data['rol'] ?? null) !== 'Repartidor') {
            $user->zonasReparto()->sync([]);

            return;
        }
        $principal = isset($data['zona_principal_id']) ? (int) $data['zona_principal_id'] : null;
        $sync = collect($data['zonas_reparto'] ?? [])->mapWithKeys(fn ($id) => [
            (int) $id => ['prioridad' => (int) $id === $principal ? 'PRINCIPAL' : 'APOYO'],
        ])->all();
        $user->zonasReparto()->sync($sync);
    }

    private function validarCambioOperativo(User $user, array $data, bool $quedaraActivo): void
    {
        $cambiaSede = (int) $user->sede_id !== (int) ($data['sede_id'] ?? 0);
        if ($cambiaSede && CierreCaja::query()
            ->abierta()
            ->where('user_id', $user->getKey())
            ->lockForUpdate()
            ->exists()) {
            throw ValidationException::withMessages([
                'sede_id' => 'No se puede cambiar la sede del usuario mientras sea responsable de una caja abierta. Cierra la caja antes de trasladarlo.',
            ]);
        }

        if (! $user->hasRole('Repartidor')) {
            return;
        }

        $cambiaRol = ($data['rol'] ?? null) !== 'Repartidor';
        if (! $cambiaRol && ! $cambiaSede && $quedaraActivo) {
            return;
        }

        $campo = $cambiaRol ? 'rol' : ($cambiaSede ? 'sede_id' : 'estado');
        $mensaje = match ($campo) {
            'rol' => 'No se puede quitar el rol Repartidor mientras tenga una ruta asignada o en curso.',
            'sede_id' => 'No se puede cambiar la sede del repartidor mientras tenga una ruta asignada o en curso.',
            default => 'No se puede deshabilitar al repartidor mientras tenga una ruta asignada o en curso.',
        };

        $this->validarSinRutaAbierta($user, $campo, $mensaje);
    }

    private function validarSinRutaAbierta(User $user, string $campo, string $mensaje): void
    {
        if (! $user->hasRole('Repartidor')) {
            return;
        }

        if ($user->lotesReparto()->whereIn('estado', [RepartoLote::ASIGNADO, RepartoLote::EN_RUTA])->lockForUpdate()->exists()) {
            throw ValidationException::withMessages([$campo => $mensaje]);
        }
    }
}
