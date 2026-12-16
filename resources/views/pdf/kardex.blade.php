@php
    $num = fn ($v, $d = 2) => number_format((float) $v, $d, '.', ',');
    $tipos = [
        'INVENTARIO_INICIAL' => 'Inventario inicial', 'COMPRA' => 'Compra', 'VENTA' => 'Venta',
        'DEVOLUCION_CLIENTE' => 'Devolución cliente', 'DEVOLUCION_PROVEEDOR' => 'Devolución proveedor',
        'TRANSF_SALIDA' => 'Transferencia (salida)', 'TRANSF_ENTRADA' => 'Transferencia (entrada)',
        'AJUSTE_ENTRADA' => 'Ajuste (entrada)', 'AJUSTE_SALIDA' => 'Ajuste (salida)', 'AJUSTE_COSTO' => 'Ajuste de costo',
        'ANULACION' => 'Anulación',
    ];
@endphp
<html>
<head>@include('pdf.partials.estilos')</head>
<body>

<table width="100%" class="cabecera">
    <tr>
        <td width="62%">
            <div class="empresa-nombre">{{ $empresa?->nombre_comercial ?: $empresa?->razon_social }}</div>
            <div class="muted">RUC {{ $empresa?->ruc }}</div>
        </td>
        <td width="38%">
            <table width="100%" class="documento">
                <tr><td class="tipo">KARDEX VALORIZADO</td></tr>
                <tr><td class="numero">{{ $producto->codigo }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<table width="100%" class="datos">
    <tr>
        <td width="50%">
            <div class="etiqueta">Producto</div>
            <b>{{ $producto->nombre }}</b> {{ $producto->concentracion }}
            @if ($producto->laboratorio)<div class="sub">{{ $producto->laboratorio->nombre }}</div>@endif
        </td>
        <td width="25%"><div class="etiqueta">Almacén</div>{{ $almacen?->nombre ?? 'Todos' }}</td>
        <td width="25%">
            <div class="etiqueta">Periodo</div>
            {{ $desde ? \Illuminate\Support\Carbon::parse($desde)->format('d/m/Y') : 'Inicio' }} —
            {{ $hasta ? \Illuminate\Support\Carbon::parse($hasta)->format('d/m/Y') : 'Hoy' }}
        </td>
    </tr>
</table>

<table class="tabla">
    <thead>
        <tr>
            <th width="9%">Fecha</th>
            @unless ($almacen)<th width="9%">Almacén</th>@endunless
            <th width="12%">Movimiento</th>
            <th width="10%">Documento</th>
            <th width="8%">Lote</th>
            <th width="7%" class="right">Entrada</th>
            <th width="7%" class="right">Salida</th>
            <th width="7%" class="right">Saldo</th>
            <th width="8%" class="right">Costo unit.</th>
            <th width="8%" class="right">Costo total</th>
            <th width="8%" class="right">C. promedio</th>
            <th width="9%" class="right">Valorizado</th>
        </tr>
    </thead>
    <tbody>
        @if ($inicial)
            <tr>
                <td colspan="{{ $almacen ? 6 : 7 }}" class="b">Saldo inicial</td>
                <td class="right b">{{ $num($inicial->saldo_cantidad, 0) }}</td>
                <td colspan="2"></td>
                <td class="right">{{ $num($inicial->costo_promedio, 4) }}</td>
                <td class="right b">{{ $num($inicial->saldo_valorizado) }}</td>
            </tr>
        @endif
        @foreach ($movimientos as $k)
            <tr>
                <td>{{ $k->fecha->format('d/m/Y') }}</td>
                @unless ($almacen)<td>{{ $k->almacen?->nombre }}</td>@endunless
                <td>{{ $tipos[$k->tipo_movimiento] ?? $k->tipo_movimiento }}</td>
                <td class="mono">{{ $k->documento_ref }}</td>
                <td class="mono">{{ $k->lote?->numero_lote }}</td>
                <td class="right">{{ (float) $k->cantidad_entrada ? $num($k->cantidad_entrada, 0) : '' }}</td>
                <td class="right">{{ (float) $k->cantidad_salida ? $num($k->cantidad_salida, 0) : '' }}</td>
                <td class="right b">{{ $num($k->saldo_cantidad, 0) }}</td>
                <td class="right">{{ $num($k->costo_unitario, 4) }}</td>
                <td class="right">{{ $num($k->costo_total) }}</td>
                <td class="right">{{ $num($k->costo_promedio, 4) }}</td>
                <td class="right">{{ $num($k->saldo_valorizado) }}</td>
            </tr>
        @endforeach
    </tbody>
    @if ($totales)
        <tfoot>
            <tr>
                <td colspan="{{ $almacen ? 4 : 5 }}" class="right total-etiqueta">Totales del periodo</td>
                <td class="right b">{{ $num($totales->entradas, 0) }}</td>
                <td class="right b">{{ $num($totales->salidas, 0) }}</td>
                <td colspan="5"></td>
            </tr>
        </tfoot>
    @endif
</table>

</body>
</html>
