<?php

namespace App\Http\Controllers;

use App\Models\DeudaCliente;
use App\Services\CierreCajaService;
use App\Services\SedeOperativaService;
use Illuminate\Http\Request;

class DeudaClienteController extends Controller
{
    public function __construct(
        private readonly SedeOperativaService $sedesOperativas,
        private readonly CierreCajaService $cierreCajaService,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $sedeOperativa = $this->sedesOperativas->resolverDesdeRequest($request);
        $cajaAbierta = $sedeOperativa ? $this->cierreCajaService->cajaAbiertaDeSede($sedeOperativa) : null;
        $filtros = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', 'in:PENDIENTE,PARCIAL,PAGADA,ANULADA'],
        ]);

        $search = trim($filtros['search'] ?? '');
        $estado = $filtros['estado'] ?? '';

        $query = DeudaCliente::query()
            ->with([
                'cliente:id,nombre,documento',
                'venta:id,serie,correlativo,estadoVenta,tipo_entrega,metodoPago,metodo_pago_origen,user_id,cobrado_por_user_id,cierre_caja_id',
                'venta.user:id,usuario',
                'venta.cobradoPor:id,usuario',
                'venta.cierreCaja:id,sede_id,turno,user_id',
                'ultimoAbono' => fn ($query) => $query->select([
                    'abonos_deuda.id',
                    'abonos_deuda.deuda_cliente_id',
                    'abonos_deuda.user_id',
                    'abonos_deuda.metodo_pago',
                    'abonos_deuda.created_at',
                ]),
                'ultimoAbono.usuario:id,usuario',
            ])
            ->when($sedeOperativa, fn ($query) => $query->whereHas('venta.cierreCaja', fn ($caja) => $caja->where('sede_id', $sedeOperativa->id)))
            ->when(! $sedeOperativa, fn ($query) => $query->whereRaw('1 = 0'))
            ->buscarCliente($search)
            ->when($estado !== '', fn ($query) => $query->where('estado', $estado));

        $resumen = [
            'saldo_pendiente' => (float) (clone $query)->where('saldo', '>', 0)->sum('saldo'),
            'cuentas_pendientes' => (clone $query)->where('saldo', '>', 0)->count(),
            'cuentas_vencidas' => (clone $query)->where('saldo', '>', 0)
                ->vencidas()->count(),
        ];

        $deudas = $query
            ->orderByRaw('CASE WHEN saldo > 0 THEN 0 ELSE 1 END')
            ->orderBy('fecha_limite')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('cobranzas.index', compact('deudas', 'search', 'estado', 'resumen', 'sedeOperativa', 'cajaAbierta'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(DeudaCliente $deudaCliente)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(DeudaCliente $deudaCliente)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, DeudaCliente $deudaCliente)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(DeudaCliente $deudaCliente)
    {
        //
    }
}
