<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolverEmpresaActual;
use App\Http\Requests\GuardarEmpresaPlataformaRequest;
use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Sede;
use App\Models\User;
use App\Models\Venta;
use App\Services\AprovisionamientoEmpresaService;
use App\Services\SedeOperativaService;
use App\Support\EmpresaActual;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

/**
 * Panel de plataforma: alta y soporte de las empresas que usan el sistema.
 */
class EmpresasController extends Controller
{
    public function __construct(
        private readonly EmpresaActual $empresaActual,
        private readonly AprovisionamientoEmpresaService $aprovisionamiento,
    ) {}

    public function index(Request $request): View
    {
        $buscar = trim((string) $request->query('buscar'));
        $empresas = Empresa::query()
            ->when($buscar !== '', fn ($query) => $query->where(fn ($q) => $q
                ->where('razon_social', 'like', "%{$buscar}%")
                ->orWhere('nombre_comercial', 'like', "%{$buscar}%")
                ->orWhere('ruc', 'like', "%{$buscar}%")
                ->orWhere('codigo', 'like', "%{$buscar}%")))
            ->orderByDesc('activo')
            ->orderBy('razon_social')
            ->get();

        $conteo = fn (string $modelo, ?callable $filtro = null) => $modelo::entreEmpresas()
            ->when($filtro, $filtro)
            ->selectRaw('empresa_id, COUNT(*) as total')
            ->groupBy('empresa_id')
            ->pluck('total', 'empresa_id');

        $metricas = [
            'sucursales' => $conteo(Sede::class, fn ($q) => $q->where('activo', true)),
            'usuarios' => $conteo(User::class, fn ($q) => $q->whereNotNull('empresa_id')->where('estado', true)),
            'clientes' => $conteo(Cliente::class),
            'ventas_mes' => Venta::entreEmpresas()
                ->where('fechaVenta', '>=', now('America/Lima')->startOfMonth())
                ->where('estadoVenta', '!=', Venta::ESTADO_ANULADO)
                ->selectRaw('empresa_id, SUM(total) as total')
                ->groupBy('empresa_id')
                ->pluck('total', 'empresa_id'),
        ];

        return view('plataforma.empresas.index', [
            'empresas' => $empresas,
            'metricas' => $metricas,
            'buscar' => $buscar,
            'empresaEnContexto' => $this->empresaActual->id(),
            'resumen' => [
                'empresas_activas' => $empresas->where('activo', true)->count(),
                'sucursales' => $metricas['sucursales']->sum(),
                'usuarios' => $metricas['usuarios']->sum(),
            ],
        ]);
    }

    public function create(): View
    {
        return view('plataforma.empresas.form', ['empresa' => new Empresa]);
    }

    public function store(GuardarEmpresaPlataformaRequest $request): RedirectResponse
    {
        $datos = $request->validated();
        $empresa = $this->aprovisionamiento->crear(
            Arr::only($datos, ['codigo', 'razon_social', 'nombre_comercial', 'ruc', 'direccion', 'telefono', 'correo']),
            $datos['sucursal'],
            $datos['crear_administrador'] ? $datos['administrador'] : null,
        );
        $this->empresaActual->ejecutarComo($empresa->id, fn () => Actividad::registrar(
            'plataforma', 'Empresa creada', "{$empresa->razon_social} ({$empresa->codigo}) fue dada de alta en la plataforma.",
        ));

        return redirect()->route('plataforma.empresas.index')
            ->with('success', "Empresa {$empresa->razon_social} creada con su sucursal principal y catálogo base.");
    }

    public function edit(Empresa $empresa): View
    {
        return view('plataforma.empresas.form', ['empresa' => $empresa]);
    }

    public function update(GuardarEmpresaPlataformaRequest $request, Empresa $empresa): RedirectResponse
    {
        $empresa->update($request->validated());
        $this->empresaActual->olvidarModelo();

        return redirect()->route('plataforma.empresas.index')->with('success', "Datos de {$empresa->razon_social} actualizados.");
    }

    public function cambiarEstado(Request $request, Empresa $empresa): RedirectResponse
    {
        if ($empresa->activo && Empresa::query()->activas()->whereKeyNot($empresa->id)->doesntExist()) {
            return back()->with('error', 'Debe quedar al menos una empresa activa en la plataforma.');
        }

        $empresa->update(['activo' => ! $empresa->activo]);
        if (! $empresa->activo && (int) $request->session()->get(ResolverEmpresaActual::SESION_EMPRESA) === $empresa->id) {
            $this->salirDeEmpresa($request);
        }

        return back()->with('success', $empresa->activo
            ? "{$empresa->razon_social} fue reactivada."
            : "{$empresa->razon_social} fue desactivada: su personal y sus clientes ya no podrán ingresar.");
    }

    /** Entra a una empresa para dar soporte: todo el panel pasa a operar con sus datos. */
    public function entrar(Request $request, Empresa $empresa): RedirectResponse
    {
        abort_unless($empresa->activo, 409, 'No se puede operar en una empresa desactivada.');

        $request->session()->put(ResolverEmpresaActual::SESION_EMPRESA, $empresa->id);
        $request->session()->forget(SedeOperativaService::SESSION_KEY);
        $this->empresaActual->ejecutarComo($empresa->id, fn () => Actividad::registrar(
            'soporte', 'Ingreso de soporte', "{$request->user()->usuario} ingresó a la empresa para brindar soporte.",
        ));

        return redirect()->route('dashboard')->with('success', "Estás operando en {$empresa->razon_social}.");
    }

    public function salir(Request $request): RedirectResponse
    {
        $this->salirDeEmpresa($request);

        return redirect()->route('plataforma.empresas.index')->with('success', 'Volviste al panel de plataforma.');
    }

    private function salirDeEmpresa(Request $request): void
    {
        $request->session()->forget([ResolverEmpresaActual::SESION_EMPRESA, SedeOperativaService::SESSION_KEY]);
    }
}
