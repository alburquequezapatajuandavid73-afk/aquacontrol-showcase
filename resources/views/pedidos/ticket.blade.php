<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Constancia interna de pedido #{{ $pedido->codigo_comprobante }}</title>
    <style>
        body {
            font-family: 'Courier New', Courier, monospace;
            width: 300px;
            margin: 0 auto;
            color: #000;
            background: #fff;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .bold { font-weight: bold; }
        .line { border-bottom: 1px dashed #000; margin: 10px 0; }
        table { width: 100%; font-size: 12px; border-collapse: collapse; }
        th, td { padding: 4px 0; }
        .print-btn {
            display: block;
            width: 100%;
            padding: 10px;
            background: #007bff;
            color: white;
            border: none;
            margin-top: 20px;
            cursor: pointer;
            font-size: 14px;
        }
        @media print {
            .print-btn { display: none; }
        }
    </style>
</head>
<body onload="window.print()">

    <div class="text-center">
        <h3 style="margin: 0;">AGUA EXPRESS</h3>
        <p style="margin: 2px 0; font-size: 12px;">RUC: 20xxxxxxxxX</p>
        <p style="margin: 2px 0; font-size: 11px;">Planta Principal - Perú</p>
    </div>

    <div class="line"></div>

    <div style="font-size: 12px;">
        <span class="bold">Pedido:</span> {{ $pedido->codigo_comprobante }}<br>
        <span class="bold">Fecha:</span> {{ $pedido->created_at->format('d/m/Y H:i') }}<br>
        <span class="bold">Cliente:</span> {{ $pedido->cliente->nombre ?? 'Cliente General' }}<br>
        <span class="bold">Pago:</span> {{ \App\Support\MetodoPago::etiqueta($pedido->metodo_pago, $pedido->pasarela_pago) }} 
        @if($pedido->nro_operacion)
            <br><span class="bold">Opr:</span> {{ $pedido->nro_operacion }}
        @endif
    </div>

    <div class="line"></div>

    <table>
        <thead>
            <tr>
                <th class="text-left">Cant / Desc</th>
                <th class="text-right">P.Unit</th>
                <th class="text-right">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @foreach($pedido->detalles as $detalle)
                <tr>
                    <td colspan="3" class="bold">{{ $detalle->producto->nombreProducto ?? 'Producto' }}</td>
                </tr>
                <tr>
                    <td>{{ $detalle->cantidad }} x {{ number_format($detalle->precio, 2) }}</td>
                    <td></td>
                    <td class="text-right">S/ {{ number_format($detalle->subtotal, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="line"></div>

    <table style="font-size: 14px;">
        <tr>
            <td class="bold">TOTAL:</td>
            <td class="text-right bold">S/ {{ number_format($pedido->total, 2) }}</td>
        </tr>
    </table>

    <div class="line"></div>

    <div class="text-center" style="font-size: 11px;">
        <p>¡Gracias por su preferencia!</p>
        <p>Constancia interna de pedido</p>
        <p>No es comprobante de pago electrónico</p>
    </div>

    <button class="print-btn" onclick="window.print()">Imprimir Ticket</button>

</body>
</html>
