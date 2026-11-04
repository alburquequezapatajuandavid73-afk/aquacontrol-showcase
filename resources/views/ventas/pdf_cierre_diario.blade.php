<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Cierre diario consolidado</title>
    <style>
        @page { size: A4; margin: 13mm 12mm 15mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #334155; font-family: DejaVu Sans, sans-serif; font-size: 8.5pt; line-height: 1.35; }
        .header { border-bottom: 2px solid #1d4ed8; padding-bottom: 10px; margin-bottom: 14px; }
        .brand { color: #1d4ed8; font-size: 9pt; font-weight: bold; text-transform: uppercase; }
        h1 { color: #0f172a; font-size: 18pt; margin: 2px 0; text-transform: uppercase; }
        .muted { color: #64748b; }
        .meta, .table { width: 100%; border-collapse: collapse; }
        .meta { background: #f8fafc; margin-bottom: 12px; }
        .meta td { border: 1px solid #e2e8f0; padding: 7px 9px; }
        .cards { width: 100%; border-collapse: separate; border-spacing: 5px; margin: 0 -5px 10px; }
        .cards td { width: 20%; border: 1px solid #dbeafe; background: #eff6ff; border-radius: 6px; padding: 7px; }
        .label { color: #64748b; font-size: 6.8pt; font-weight: bold; text-transform: uppercase; }
        .value { color: #0f172a; display: block; font-size: 12pt; font-weight: bold; margin-top: 3px; }
        .section { border-left: 4px solid #2563eb; color: #0f172a; font-size: 9pt; font-weight: bold; margin: 14px 0 7px; padding-left: 7px; text-transform: uppercase; }
        .table th { background: #e2e8f0; color: #475569; font-size: 6.8pt; padding: 6px; text-align: left; text-transform: uppercase; }
        .table td { border-bottom: 1px solid #e2e8f0; padding: 6px; vertical-align: top; }
        .right { text-align: right !important; white-space: nowrap; }
        .center { text-align: center !important; }
        .mono { font-family: DejaVu Sans Mono, monospace; }
        .reference { font-family: DejaVu Sans Mono, monospace; font-size: 7.3pt; overflow-wrap: anywhere; word-break: break-all; }
        .total { background: #0f172a; color: #fff; margin-top: 10px; padding: 11px 13px; }
        .total table { width: 100%; }
        .total td { padding: 3px; }
        .difference-ok { color: #16a34a; font-weight: bold; }
        .difference-bad { color: #dc2626; font-weight: bold; }
        .page-break { page-break-before: always; }
        .avoid-break { page-break-inside: avoid; }
        .footer { color: #94a3b8; font-size: 7pt; margin-top: 18px; text-align: center; }
    </style>
</head>
<body>
    <div class="header">
        <div class="brand">{{ $empresa?->nombre_comercial ?: ($empresa?->razon_social ?: 'Planta de Tratamiento de Agua Potable') }}</div>
        <h1>Cierre diario consolidado</h1>
        <div class="muted">Resumen gerencial de cajas finalizadas - {{ \Carbon\Carbon::parse($consolidado['fecha'])->format('d/m/Y') }}</div>
        @if($empresa)
            <div class="muted">RUC {{ $empresa->ruc }} · {{ $empresa->direccion }}</div>
        @endif
    </div>

    <table class="meta">
        <tr>
            <td><strong>Fecha operativa:</strong> {{ \Carbon\Carbon::parse($consolidado['fecha'])->format('d/m/Y') }}</td>
            <td><strong>Cierres incluidos:</strong> {{ $consolidado['cierres']->count() }}</td>
        </tr>
        <tr>
            <td><strong>Generado por:</strong> {{ $generadoPor->usuario }}</td>
            <td><strong>Fecha de emisión:</strong> {{ now('America/Lima')->format('d/m/Y H:i') }}</td>
        </tr>
    </table>

    <table class="cards">
        <tr>
            <td><span class="label">Efectivo recaudado</span><span class="value">S/. {{ number_format($consolidado['efectivo'], 2) }}</span></td>
            <td><span class="label">Yape</span><span class="value">S/. {{ number_format($consolidado['yape'], 2) }}</span></td>
            <td><span class="label">Plin</span><span class="value">S/. {{ number_format($consolidado['plin'], 2) }}</span></td>
            <td><span class="label">Transferencias</span><span class="value">S/. {{ number_format($consolidado['transferencia'], 2) }}</span></td>
            <td><span class="label">Crédito</span><span class="value">S/. {{ number_format($consolidado['credito'], 2) }}</span></td>
        </tr>
    </table>

    <div class="total avoid-break">
        <table>
            <tr><td>Total de operaciones del día</td><td class="right mono"><strong>S/. {{ number_format($consolidado['total_sistema'], 2) }}</strong></td></tr>
            <tr><td>Fondos iniciales acumulados</td><td class="right mono">S/. {{ number_format($consolidado['monto_inicial'], 2) }}</td></tr>
            <tr><td>Efectivo esperado acumulado</td><td class="right mono">S/. {{ number_format($consolidado['efectivo_esperado'], 2) }}</td></tr>
            <tr><td>Efectivo contado acumulado</td><td class="right mono">S/. {{ number_format($consolidado['efectivo_contado'], 2) }}</td></tr>
            <tr><td>Diferencia consolidada</td><td class="right mono {{ abs($consolidado['descuadre']) < 0.005 ? 'difference-ok' : 'difference-bad' }}">S/. {{ number_format($consolidado['descuadre'], 2) }}</td></tr>
        </table>
    </div>

    <div class="section">Cierres de turno incluidos</div>
    <table class="table">
        <thead><tr><th>Código</th><th>Sede / turno</th><th>Abrió / cerró</th><th>Apertura / cierre</th><th class="right">Operaciones</th><th class="right">Descuadre</th></tr></thead>
        <tbody>
        @foreach($consolidado['cierres'] as $cierre)
            <tr>
                <td class="mono">CC-{{ str_pad((string) $cierre->id, 6, '0', STR_PAD_LEFT) }}</td>
                <td>{{ $cierre->sede?->nombre ?? 'Sede no disponible' }}<br><span class="muted">{{ strtoupper($cierre->turno) }}</span></td>
                <td>{{ $cierre->usuario?->usuario ?? 'No disponible' }} / {{ $cierre->cerradoPor?->usuario ?? 'No disponible' }}</td>
                <td>{{ optional($cierre->abierto_at)->format('H:i') }} / {{ optional($cierre->cerrado_at)->format('H:i') }}</td>
                <td class="right mono">S/. {{ number_format($cierre->total_sistema, 2) }}</td>
                <td class="right mono">S/. {{ number_format($cierre->descuadrado, 2) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <div class="page-break"></div>
    <div class="section">Anexo de ventas y pedidos</div>
    <table class="table">
        <thead><tr><th>Hora</th><th>Comprobante / origen</th><th>Cliente</th><th>Canal</th><th>Método / pasarela</th><th>Operación / referencia</th><th class="right">Importe</th></tr></thead>
        <tbody>
        @forelse($consolidado['ventas'] as $venta)
            <tr>
                <td>{{ optional($venta->fechaVenta)->format('H:i') }}</td>
                <td>{{ $venta->serie }}-{{ str_pad((string) $venta->correlativo, 6, '0', STR_PAD_LEFT) }}@if($venta->pedido)<br><span class="muted">Pedido {{ $venta->pedido->codigo_comprobante }}</span>@endif</td>
                <td>{{ $venta->cliente->nombre ?? 'Cliente no disponible' }}</td>
                <td>{{ $venta->canal_etiqueta }}</td>
                <td>{{ \App\Support\MetodoPago::etiqueta($venta->metodoPago, $venta->pasarela_pago) }}</td>
                <td class="reference">{{ $venta->nro_operacion_pago ?: '—' }}</td>
                <td class="right mono">S/. {{ number_format($venta->total, 2) }}</td>
            </tr>
        @empty
            <tr><td colspan="7">No existen ventas vinculadas a los cierres seleccionados.</td></tr>
        @endforelse
        </tbody>
    </table>

    <div class="section">Anexo de cobranzas</div>
    <table class="table">
        <thead><tr><th>Hora</th><th>Venta asociada</th><th>Canal</th><th>Método / pasarela</th><th>Operación / referencia</th><th class="right">Importe</th></tr></thead>
        <tbody>
        @forelse($consolidado['abonos'] as $abono)
            <tr>
                <td>{{ optional($abono->created_at)->format('H:i') }}</td>
                <td>{{ optional($abono->deuda?->venta)->serie }}-{{ optional($abono->deuda?->venta)->correlativo }}</td>
                <td>Cobranzas</td>
                <td>{{ \App\Support\MetodoPago::etiqueta($abono->metodo_pago, $abono->pasarela_pago) }}</td>
                <td class="reference">{{ $abono->nro_operacion ?: '—' }}</td>
                <td class="right mono">S/. {{ number_format($abono->monto, 2) }}</td>
            </tr>
        @empty
            <tr><td colspan="6">No existen cobranzas vinculadas a los cierres seleccionados.</td></tr>
        @endforelse
        </tbody>
    </table>

    <div class="footer">Documento consolidado de consulta. La evidencia contable primaria permanece en cada cierre de turno.</div>
</body>
</html>
