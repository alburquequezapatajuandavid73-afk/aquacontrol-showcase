<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Comprobante de cierre de caja</title>
    <style>
        @page {
            size: A4;
            margin: 15mm 15mm;
            background-color: #f8fafc;
        }

        *,
        *::before,
        *::after {
            box-sizing: border-box;
        }

        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            color: #334155;
            font-size: 11pt;
            line-height: 1.4;
            margin: 0;
            padding: 0;
        }

        /* Contenedor Principal tipo Tarjeta */
        .voucher-card {
            background-color: #ffffff;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            padding: 28px;
            max-width: 700px;
            margin: 0 auto;
        }

        /* Encabezado */
        .header {
            text-align: center;
            border-bottom: 2px solid #f1f5f9;
            padding-bottom: 16px;
            margin-bottom: 20px;
        }

        .title {
            font-size: 18pt;
            font-weight: bold;
            color: #0f172a;
            letter-spacing: 0.5px;
            margin: 0;
            text-transform: uppercase;
        }

        .subtitle {
            margin: 4px 0 0 0;
            color: #64748b;
            font-size: 10pt;
            font-weight: 500;
        }

        /* Tabla de Metadatos */
        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
            background-color: #f8fafc;
            border-radius: 8px;
            overflow: hidden;
        }

        .info-table td {
            padding: 10px 14px;
            font-size: 9.5pt;
            color: #475569;
            border-bottom: 1px solid #e2e8f0;
        }

        .info-table tr:last-child td {
            border-bottom: none;
        }

        .info-table strong {
            color: #1e293b;
        }

        /* Títulos de Sección */
        .section-title {
            font-size: 11pt;
            font-weight: 700;
            text-transform: uppercase;
            color: #0f172a;
            margin-top: 20px;
            margin-bottom: 10px;
            letter-spacing: 0.5px;
            border-left: 4px solid #2563eb;
            padding-left: 8px;
        }

        /* Tablas de Datos */
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }

        .data-table th,
        .data-table td {
            padding: 10px 12px;
            border-bottom: 1px solid #f1f5f9;
            font-size: 10pt;
        }

        .data-table th {
            background: #e2e8f0;
            color: #334155;
            font-size: 8pt;
            text-align: left;
            text-transform: uppercase;
        }

        .audit-table th,
        .audit-table td {
            padding: 6px 7px;
            font-size: 7.5pt;
        }

        .audit-section {
            page-break-before: always;
        }

        .data-table tr:last-child td {
            border-bottom: 1px solid #cbd5e1;
        }

        .text-right {
            text-align: right;
        }

        .font-mono {
            font-family: 'Courier', monospace;
            font-weight: 600;
        }

        /* Cuadro de Totales y Resultado */
        .total-box {
            margin-top: 15px;
            padding: 18px 20px;
            background-color: #f1f5f9;
            border-radius: 10px;
            border: 1px solid #cbd5e1;
        }

        .total-table {
            width: 100%;
            border-collapse: collapse;
        }

        .total-table td {
            padding: 6px 0;
            font-size: 10.5pt;
        }

        .divider {
            border-top: 1px dashed #94a3b8;
            margin: 10px 0;
        }

        /* Estados de Descuadre */
        .text-negative {
            color: #dc2626;
            font-weight: bold;
        }

        .text-positive {
            color: #16a34a;
            font-weight: bold;
        }

        .text-neutral {
            color: #2563eb;
            font-weight: bold;
        }

        /* Cuadro de Observaciones */
        .obs-box {
            margin-top: 22px;
            padding: 14px 16px;
            border-left: 4px solid #94a3b8;
            background-color: #f8fafc;
            border-radius: 0 8px 8px 0;
            border: 1px solid #f1f5f9;
            border-left: 4px solid #94a3b8;
        }

        .obs-title {
            font-weight: bold;
            color: #334155;
            font-size: 9.5pt;
            margin-bottom: 4px;
        }

        .obs-content {
            margin: 0;
            font-style: italic;
            color: #64748b;
            font-size: 9.5pt;
        }

        /* Sección de Firmas */
        .signatures {
            margin-top: 45px;
            width: 100%;
            border-collapse: collapse;
        }

        .signatures td {
            width: 50%;
            text-align: center;
            vertical-align: bottom;
            padding: 0 25px;
        }

        .signature-line {
            border-top: 1px solid #94a3b8;
            margin-bottom: 6px;
        }

        .signature-text {
            font-size: 9pt;
            color: #64748b;
            font-weight: bold;
        }
    </style>
</head>

<body>

    <div class="voucher-card">
        <!-- Encabezado -->
        <div class="header">
            <div style="font-size: 10pt; font-weight: bold; color: #2563eb; text-transform: uppercase;">
                {{ $empresa?->nombre_comercial ?: ($empresa?->razon_social ?: 'Planta de Tratamiento de Agua Potable') }}
            </div>
            <div class="title">Comprobante de cierre de caja</div>
            <p class="subtitle">Reporte Oficial de Rendición de Turno</p>
            @if($empresa)
                <p class="subtitle">RUC {{ $empresa->ruc }} · {{ $empresa->direccion }}</p>
            @endif
        </div>

        <!-- Información General -->
        <table class="info-table">
            <tr>
                <td style="width: 50%;"><strong>Fecha de Cierre:</strong> {{ \Carbon\Carbon::parse($cierre->fecha_cierre)->format('d/m/Y') }}</td>
                <td style="width: 50%;"><strong>Turno Logístico:</strong> {{ strtoupper($cierre->turno) }}</td>
            </tr>
            <tr>
                <td><strong>Código Auditoría:</strong> <span class="font-mono">#CC-{{ str_pad($cierre->id, 6, '0', STR_PAD_LEFT) }}</span></td>
                <td><strong>Sede:</strong> {{ $cierre->sede?->nombre ?? 'Sede histórica no disponible' }}</td>
            </tr>
            <tr>
                <td><strong>Abrió:</strong> {{ $cierre->usuario?->usuario ?? 'No disponible' }} · {{ optional($cierre->abierto_at)->format('d/m/Y H:i') }}</td>
                <td><strong>Cerró:</strong> {{ $cierre->cerradoPor?->usuario ?? 'No disponible' }} · {{ optional($cierre->cerrado_at)->format('d/m/Y H:i') }}</td>
            </tr>
            <tr>
                <td colspan="2"><strong>Operaciones vinculadas:</strong> {{ $ventas->count() }} venta(s) · {{ $abonos->count() }} cobranza(s)</td>
            </tr>
        </table>

        <!-- Desglose -->
        <div class="section-title">Desglose de Liquidación</div>
        <table class="data-table">
            <tr>
                <td>(+) Fondo inicial de caja:</td>
                <td class="text-right font-mono">S/. {{ number_format($cierre->monto_inicial, 2) }}</td>
            </tr>
            <tr>
                <td>(+) Efectivo Recaudado:</td>
                <td class="text-right font-mono">S/. {{ number_format($cierre->total_efectivo, 2) }}</td>
            </tr>
            <tr>
                <td>(+) Yape:</td>
                <td class="text-right font-mono">S/. {{ number_format($cierre->total_yape, 2) }}</td>
            </tr>
            <tr>
                <td>(+) Plin:</td>
                <td class="text-right font-mono">S/. {{ number_format($cierre->total_plin, 2) }}</td>
            </tr>
            <tr>
                <td>(+) Transferencias Bancarias:</td>
                <td class="text-right font-mono">S/. {{ number_format($cierre->total_transferencia, 2) }}</td>
            </tr>
            <tr>
                <td>(+) Ventas al Crédito (Por Cobrar):</td>
                <td class="text-right font-mono">S/. {{ number_format($cierre->total_credito, 2) }}</td>
            </tr>
        </table>

        <!-- Totales y Arqueo -->
        <div class="total-box">
            <table class="total-table">
                <tr>
                    <td><strong>Total de operaciones del turno:</strong></td>
                    <td class="text-right font-mono" style="font-size: 11pt;"><strong>S/. {{ number_format($cierre->total_sistema, 2) }}</strong></td>
                </tr>
                <tr style="color: #64748b; font-size: 9.5pt;">
                    <td>(=) Efectivo esperado en gaveta (fondo + recaudado):</td>
                    <td class="text-right font-mono">S/. {{ number_format($cierre->monto_inicial + $cierre->total_efectivo, 2) }}</td>
                </tr>
                <tr style="color: #64748b; font-size: 9.5pt;">
                    <td>(i) Recaudación no efectiva (Yape/Plin + transferencias):</td>
                    <td class="text-right font-mono">S/. {{ number_format($cierre->total_yape_plin + $cierre->total_transferencia, 2) }}</td>
                </tr>
                <tr>
                    <td style="padding-top: 8px;"><strong>(-) Efectivo físico contado:</strong></td>
                    <td class="text-right font-mono" style="padding-top: 8px;"><strong>S/. {{ number_format($cierre->total_real_entregado, 2) }}</strong></td>
                </tr>
                <tr>
                    <td colspan="2">
                        <div class="divider"></div>
                    </td>
                </tr>
                <tr style="font-size: 12pt;">
                    <td><strong>Diferencia / Descuadre:</strong></td>
                    <td class="text-right font-mono">
                        <strong class="{{ $cierre->descuadrado < 0 ? 'text-negative' : ($cierre->descuadrado > 0 ? 'text-neutral' : 'text-positive') }}">
                            S/. {{ number_format($cierre->descuadrado, 2) }}
                        </strong>
                    </td>
                </tr>
            </table>
        </div>

        <div class="audit-section">
            <div class="section-title">Anexo de operaciones del turno</div>
            <table class="data-table audit-table">
                <thead>
                    <tr>
                        <th>Hora</th>
                        <th>Comprobante / origen</th>
                        <th>Cliente</th>
                        <th>Canal</th>
                        <th>Método / pasarela</th>
                        <th>Operación / referencia</th>
                        <th class="text-right">Importe</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($ventas as $venta)
                        <tr>
                            <td>{{ optional($venta->fechaVenta)->format('H:i') }}</td>
                            <td>{{ $venta->serie }}-{{ str_pad((string) $venta->correlativo, 6, '0', STR_PAD_LEFT) }}@if($venta->pedido)<br>Pedido {{ $venta->pedido->codigo_comprobante }}@endif</td>
                            <td>{{ $venta->cliente->nombre ?? 'Cliente no disponible' }}</td>
                            <td>{{ $venta->canal_etiqueta }}</td>
                            <td>{{ \App\Support\MetodoPago::etiqueta($venta->metodoPago, $venta->pasarela_pago) }}</td>
                            <td class="font-mono" style="font-size: 7.2pt; overflow-wrap: anywhere; word-break: break-all;">{{ $venta->nro_operacion_pago ?: '—' }}</td>
                            <td class="text-right font-mono">S/. {{ number_format($venta->total, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7">No se registraron ventas vinculadas a esta caja.</td></tr>
                    @endforelse
                    @foreach($abonos as $abono)
                        <tr>
                            <td>{{ optional($abono->created_at)->format('H:i') }}</td>
                            <td>Abono de cobranza<br>{{ optional($abono->deuda?->venta)->serie }}-{{ optional($abono->deuda?->venta)->correlativo }}</td>
                            <td>Pago de deuda</td>
                            <td>Cobranzas</td>
                            <td>{{ \App\Support\MetodoPago::etiqueta($abono->metodo_pago, $abono->pasarela_pago) }}</td>
                            <td class="font-mono" style="font-size: 7.2pt; overflow-wrap: anywhere; word-break: break-all;">{{ $abono->nro_operacion ?: '—' }}</td>
                            <td class="text-right font-mono">S/. {{ number_format($abono->monto, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <!-- Observaciones -->
        @if($cierre->observaciones)
        <div class="obs-box">
            <div class="obs-title">Observaciones / Novedades:</div>
            <p class="obs-content">{{ $cierre->observaciones }}</p>
        </div>
        @endif

        <!-- Firmas de Conformidad -->
        <table class="signatures">
            <tr>
                <td>
                    <div class="signature-line"></div>
                    <div class="signature-text">Firma del Cajero / Responsable</div>
                </td>
                <td>
                    <div class="signature-line"></div>
                    <div class="signature-text">Firma del Supervisor / Auditor</div>
                </td>
            </tr>
        </table>
    </div>

</body>

</html>
