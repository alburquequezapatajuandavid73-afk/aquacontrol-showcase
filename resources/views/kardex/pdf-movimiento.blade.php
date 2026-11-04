<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Comprobante Kardex #{{ $movimiento->secuencia }}</title>
    <style>
        @page { margin: 34px 42px 44px; }
        body { font-family: DejaVu Sans, sans-serif; color: #172033; font-size: 11px; }
        .header { border-bottom: 3px solid #0891b2; padding-bottom: 14px; margin-bottom: 22px; }
        .brand { color: #0f2942; font-size: 21px; font-weight: bold; margin: 0; }
        .muted { color: #64748b; }
        .right { text-align: right; }
        .title { background: #0f2942; color: white; padding: 14px 18px; border-radius: 7px; margin-bottom: 18px; }
        .title h2 { margin: 0 0 4px; font-size: 16px; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; }
        .meta td { width: 50%; padding: 7px 10px; border: 1px solid #dbe4ee; }
        .label { display: block; color: #64748b; font-size: 8px; font-weight: bold; text-transform: uppercase; margin-bottom: 3px; }
        .balance { margin: 20px 0; }
        .balance td { text-align: center; padding: 17px 8px; border: 1px solid #dbe4ee; }
        .number { font-size: 20px; font-weight: bold; color: #0f2942; }
        .quantity { color: {{ $movimiento->tipo_movimiento === 'ingreso' ? '#047857' : '#c2410c' }}; }
        .box { border: 1px solid #dbe4ee; background: #f8fafc; padding: 13px; margin-top: 14px; }
        .hash { font-family: DejaVu Sans Mono, monospace; font-size: 8px; word-break: break-all; color: #475569; }
        .footer { position: fixed; bottom: -27px; left: 0; right: 0; border-top: 1px solid #cbd5e1; padding-top: 7px; color: #64748b; font-size: 8px; }
    </style>
</head>
<body>
    <table class="header"><tr>
        <td><p class="brand">{{ $empresa->nombre_comercial ?: $empresa->razon_social }}</p><strong>{{ $empresa->razon_social }}</strong><br><span class="muted">RUC {{ $empresa->ruc }} · {{ $empresa->direccion }}</span></td>
        <td class="right"><strong>PTAP · CONTROL DE ALMACÉN</strong><br><span class="muted">Documento técnico de auditoría</span></td>
    </tr></table>

    <div class="title">
        <h2>COMPROBANTE DE MOVIMIENTO DE KARDEX</h2>
        Secuencia inmutable N.° {{ str_pad((string) $movimiento->secuencia, 8, '0', STR_PAD_LEFT) }}
    </div>

    <table class="meta">
        <tr><td><span class="label">Fecha y hora</span>{{ $movimiento->created_at->format('d/m/Y H:i:s') }}</td><td><span class="label">Clasificación</span>{{ $movimiento->categoria_movimiento }} / {{ mb_strtoupper($movimiento->tipo_movimiento) }}</td></tr>
        <tr><td><span class="label">Elemento</span>{{ $movimiento->nombre_elemento }} ({{ mb_strtoupper($movimiento->tipo_entidad) }})</td><td><span class="label">Lote</span>{{ $movimiento->lote_codigo ?: 'Sin lote asociado' }}</td></tr>
        <tr><td><span class="label">Responsable operativo</span>{{ $movimiento->responsable_nombre }}</td><td><span class="label">Referencia</span>{{ $movimiento->referencia_tipo ?: 'Movimiento interno' }}{{ $movimiento->referencia_id ? ' #'.$movimiento->referencia_id : '' }}</td></tr>
    </table>

    <table class="balance"><tr>
        <td><span class="label">Stock anterior</span><span class="number">{{ number_format((float) $movimiento->stock_anterior, 2) }}</span></td>
        @php($delta = (float) $movimiento->stock_posterior - (float) $movimiento->stock_anterior)
        <td><span class="label">Cantidad operada</span><span class="number quantity">{{ $delta > 0 ? '+' : '' }}{{ number_format($delta, 2) }}</span></td>
        <td><span class="label">Stock resultante</span><span class="number">{{ number_format((float) $movimiento->stock_posterior, 2) }}</span></td>
    </tr></table>

    <div class="box"><span class="label">Concepto / justificación</span>{{ $movimiento->concepto }}</div>
    <div class="box"><span class="label">Valoración</span>Costo unitario: S/ {{ number_format((float) $movimiento->precio_unitario, 4) }} · Valor del movimiento: S/ {{ number_format((float) $movimiento->precio_total, 2) }}</div>
    <div class="box"><span class="label">Sello de integridad SHA-256</span><span class="hash">{{ $movimiento->hash_integridad }}</span></div>

    <div class="footer">Generado por {{ $generadoPor->usuario }} el {{ now()->format('d/m/Y H:i:s') }} · AquaControl conserva este asiento como registro inmutable.</div>
</body>
</html>
