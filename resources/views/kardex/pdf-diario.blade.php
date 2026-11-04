<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Kardex diario {{ $fecha->format('Y-m-d') }}</title>
    <style>
        @page { margin: 25px 30px 38px; }
        body { font-family: DejaVu Sans, sans-serif; color: #172033; font-size: 8px; }
        .header { width: 100%; border-bottom: 3px solid #0891b2; padding-bottom: 9px; margin-bottom: 11px; }
        .brand { color: #0f2942; font-size: 17px; font-weight: bold; margin: 0; }
        .muted { color: #64748b; }
        .right { text-align: right; }
        .report-title { background: #0f2942; color: #fff; padding: 9px 12px; margin-bottom: 10px; }
        .report-title strong { font-size: 12px; }
        .kpis { width: 100%; border-collapse: separate; border-spacing: 5px 0; margin: 0 -5px 12px; }
        .kpis td { border: 1px solid #cbd5e1; background: #f8fafc; padding: 7px 9px; }
        .kpis strong { display: block; font-size: 13px; color: #0f2942; }
        h3 { color: #0f2942; font-size: 10px; margin: 12px 0 5px; text-transform: uppercase; }
        table.grid { width: 100%; border-collapse: collapse; }
        .grid th { background: #dbeafe; color: #0f2942; padding: 5px 4px; border: 1px solid #b8c7d9; text-align: left; font-size: 7px; text-transform: uppercase; }
        .grid td { padding: 4px; border: 1px solid #dbe4ee; vertical-align: top; }
        .num { text-align: right; white-space: nowrap; }
        .center { text-align: center; }
        .tag { font-weight: bold; }
        .empty { padding: 18px !important; text-align: center; color: #64748b; }
        .page-break { page-break-before: always; }
        .footer { position: fixed; bottom: -25px; left: 0; right: 0; border-top: 1px solid #cbd5e1; padding-top: 5px; color: #64748b; font-size: 7px; }
        .page-number:after { content: counter(page); }
    </style>
</head>
<body>
    <table class="header"><tr>
        <td><p class="brand">{{ $empresa->nombre_comercial ?: $empresa->razon_social }}</p><strong>{{ $empresa->razon_social }}</strong><br><span class="muted">RUC {{ $empresa->ruc }} · {{ $empresa->direccion }}</span></td>
        <td class="right"><strong>PTAP · REPORTE OFICIAL</strong><br><span class="muted">Control técnico de inventarios</span></td>
    </tr></table>

    <div class="report-title"><strong>KARDEX DIARIO CONSOLIDADO</strong><br>Jornada: {{ $fecha->copy()->locale('es')->translatedFormat('l d \d\e F \d\e Y') }} · Emitido por: {{ $generadoPor->usuario }}</div>

    <table class="kpis"><tr>
        @foreach($resumen as $categoria => $dato)
            <td><span class="muted">{{ $categoria }}</span><strong>{{ number_format($dato['cantidad'], 2) }}</strong>{{ $dato['operaciones'] }} operación(es)</td>
        @endforeach
    </tr></table>

    <h3>Detalle cronológico de operaciones</h3>
    <table class="grid">
        <thead><tr><th>N.°</th><th>Hora</th><th>Tipo</th><th>Elemento / lote</th><th class="num">Anterior</th><th class="num">Cantidad</th><th class="num">Final</th><th>Concepto</th><th>Responsable</th></tr></thead>
        <tbody>
            @forelse($movimientos as $item)
                <tr>
                    <td class="center">{{ $item->secuencia }}</td><td>{{ $item->created_at->format('H:i:s') }}</td><td class="tag">{{ $item->categoria_movimiento }}</td>
                    <td>{{ $item->nombre_elemento }}<br><span class="muted">{{ $item->lote_codigo ?: 'Sin lote' }}</span></td>
                    @php($delta = (float) $item->stock_posterior - (float) $item->stock_anterior)
                    <td class="num">{{ number_format((float) $item->stock_anterior, 2) }}</td><td class="num">{{ $delta > 0 ? '+' : '' }}{{ number_format($delta, 2) }}</td><td class="num">{{ number_format((float) $item->stock_posterior, 2) }}</td>
                    <td>{{ $item->concepto }}</td><td>{{ $item->responsable_nombre }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty">No se registraron movimientos durante esta jornada.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h3>Stock final auditado al cierre de la jornada</h3>
    <table class="grid">
        <thead><tr><th>Clase</th><th>Elemento</th><th>Último movimiento</th><th>Lote</th><th class="num">Stock final</th><th>Último responsable</th></tr></thead>
        <tbody>
            @forelse($stockFinal as $item)
                <tr><td>{{ mb_strtoupper($item->tipo_entidad) }}</td><td>{{ $item->nombre_elemento }}</td><td>{{ $item->created_at->format('d/m/Y H:i') }}</td><td>{{ $item->lote_codigo ?: '—' }}</td><td class="num"><strong>{{ number_format((float) $item->stock_posterior, 2) }}</strong></td><td>{{ $item->responsable_nombre }}</td></tr>
            @empty
                <tr><td colspan="6" class="empty">No existe saldo histórico disponible a esta fecha.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">Documento generado el {{ now()->format('d/m/Y H:i:s') }} · Responsable de emisión: {{ $generadoPor->usuario }} <span style="float:right">Página <span class="page-number"></span></span></div>
</body>
</html>
