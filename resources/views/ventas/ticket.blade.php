@php
    $esCreditoPendiente = strtoupper((string) ($venta->metodo_pago_origen ?? $venta->metodoPago)) === 'CREDITO'
        && $venta->estadoVenta === \App\Models\Venta::ESTADO_PENDIENTE;
    $esCreditoCancelado = strtoupper((string) ($venta->metodo_pago_origen ?? '')) === 'CREDITO'
        && $venta->estadoVenta === \App\Models\Venta::ESTADO_CANCELADO;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nota de venta interna #{{ $venta->serie }}-{{ str_pad($venta->correlativo, 5, '0', STR_PAD_LEFT) }}</title>
    <style>
        /* ==========================================
           ESTILOS GENERALES (Optimizados para App y PDF)
           ========================================== */
        body {
            font-family: 'Courier New', Courier, monospace;
            font-size: 11px;
            margin: 0;
            padding: 0;
            color: #000;
            background-color: #fff;
        }

        .ticket {
            width: 100%;
            max-width: 78mm; /* Ancho estándar para tickets de 80mm */
            margin: 0 auto;
            padding: 4px;
        }

        .centrado {
            text-align: center;
        }

        .empresa {
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 4px;
            text-transform: uppercase;
        }

        .info-basica {
            font-size: 10px;
            margin-bottom: 8px;
            line-height: 1.2;
        }

        .linea {
            border-top: 1px dashed #000;
            margin: 6px 0;
        }

        /* Secciones de texto generales */
        .seccion-datos {
            font-size: 11px;
            line-height: 1.3;
            margin-bottom: 5px;
        }

        /* Tablas compactas para evitar desbordes */
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
        }

        th, td {
            text-align: left;
            vertical-align: top;
            padding: 2px 0;
        }

        .cant-col {
            width: 22px;
            text-align: center;
            font-weight: bold;
        }

        .precio-col {
            text-align: right;
            width: 55px;
        }

        .totales {
            margin-top: 8px;
            font-size: 12px;
            font-weight: bold;
            text-align: right;
        }

        .pie-pagina {
            text-align: center;
            font-size: 10px;
            margin-top: 12px;
            line-height: 1.2;
        }

        /* ==========================================
           REGLAS ESPECFICAS PARA IMPRESIÓN WEB
           ========================================== */
        @media print {
            @page {
                margin: 0;
                size: 80mm auto;
            }
            body {
                width: 80mm;
                margin: 0;
                padding: 0;
            }
            .ocultar-impresion {
                display: none;
            }
        }
    </style>
</head>
<body onload="window.print()">

<div class="ticket">
    <!-- Encabezado y Logo (Soporta Base64 para App y asset tradicional por si acaso) -->
    <div class="centrado">
        @if(isset($logoBase64) && $logoBase64)
            <img src="{{ $logoBase64 }}" alt="Logo" style="max-width: 110px; height: auto; margin-bottom: 4px;">
        @elseif(isset($empresa) && $empresa->logo)
            <img src="{{ asset('storage/' . $empresa->logo) }}" alt="Logo" style="max-width: 110px; height: auto; margin-bottom: 4px;">
        @endif

        <div class="empresa">{{ $empresa->nombre_comercial ?? $empresa->razon_social ?? 'PLANTA DE AGUA' }}</div>
        
        <div class="info-basica">
            @if(isset($empresa) && $empresa->ruc) RUC: {{ $empresa->ruc }}<br> @endif
            @if(isset($empresa) && $empresa->direccion) {{ $empresa->direccion }}<br> @endif
            @if(isset($empresa) && $empresa->telefono) Telf: {{ $empresa->telefono }}<br> @endif
            @if(isset($empresa) && $empresa->correo) {{ $empresa->correo }} @endif
        </div>
    </div>

    <div class="linea"></div>

    <div class="centrado" style="font-size: 12px; font-weight: bold; margin: 6px 0;">
        @if($esCreditoPendiente)
            NOTA DE VENTA INTERNA A CRÉDITO
        @elseif($esCreditoCancelado)
            NOTA DE VENTA INTERNA — CRÉDITO CANCELADO
        @else
            NOTA DE VENTA INTERNA
        @endif
        <div style="font-size: 9px; font-weight: normal; margin-top: 3px;">Documento de control comercial interno<br>No es comprobante de pago electrónico</div>
    </div>

    <div class="linea"></div>

    <!-- Datos de la Venta -->
    <div class="seccion-datos">
        <strong>Nota interna:</strong> {{ $venta->serie }}-{{ str_pad($venta->correlativo, 5, '0', STR_PAD_LEFT) }}<br>
        <strong>Fecha:</strong> {{ \Carbon\Carbon::parse($venta->fechaVenta)->format('d/m/Y H:i') }}<br>
        <strong>Cliente:</strong> {{ $venta->cliente->nombre ?? 'Público General' }}<br>
        <strong>Doc:</strong> {{ $venta->cliente->documento ?? '-' }}<br>
        <strong>Procesado por:</strong> {{ $venta->user->usuario }}<br>
        <strong>Canal:</strong> {{ \App\Support\EtiquetaOperacion::de($venta->tipo_entrega) }}<br>
        @if($venta->cobradoPor)
            <strong>Cobrado por:</strong> {{ $venta->cobradoPor->usuario }}<br>
        @endif
        <strong>Método de pago:</strong> {{ \App\Support\MetodoPago::etiqueta($venta->metodoPago, $venta->pasarela_pago) }}<br>
        @if($venta->nro_operacion_pago)
            <strong>Cód. operación:</strong> {{ $venta->nro_operacion_pago }}<br>
        @endif
        <strong>Estado:</strong> {{ \App\Support\EtiquetaOperacion::de($venta->estadoVenta) }}
    </div>

    <div class="linea"></div>

    <!-- Detalle de Productos -->
    <table>
        <thead>
            <tr>
                <th class="cant-col">CANT</th>
                <th>DESCRIPCIÓN</th>
                <th class="precio-col">IMPORTE</th>
            </tr>
        </thead>
        <tbody>
            @foreach($venta->detalles as $detalle)
            <tr>
                <td class="cant-col">{{ $detalle->cantidad }}</td>
                <td>{{ $detalle->producto->nombreProducto ?? 'Producto' }}</td>
                <td class="precio-col">S/ {{ number_format($detalle->subtotal, 2) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <div class="linea"></div>

    <!-- Totales -->
    <div class="totales">
        TOTAL: S/ {{ number_format($venta->total, 2) }}<br>
        @if($esCreditoPendiente)
            SALDO PENDIENTE: S/ {{ number_format($venta->deuda?->saldo ?? $venta->total, 2) }}
        @elseif($esCreditoCancelado)
            SALDO PENDIENTE: S/ 0.00
        @endif
    </div>

    <div class="linea"></div>

    <!-- Pie de página -->
    <div class="pie-pagina">
        {!! isset($empresa) && $empresa->mensaje_ticket ? nl2br(e($empresa->mensaje_ticket)) : '¡Gracias por su compra!<br>Conserve esta Nota de venta interna.' !!}
    </div>
</div>

</body>
</html>
