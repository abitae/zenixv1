@php
    $cant = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ','), '0'), '.');
    $num = fn ($v, $d = 2) => number_format((float) $v, $d, '.', ',');
    $precio = function ($v) use ($num) {
        $cuatro = $num($v, 4);

        return str_ends_with($cuatro, '00') ? $num($v, 2) : rtrim($cuatro, '0');
    };
    $simbolo = $d->moneda?->simbolo ?? 'S/';
    $cotizacion = $d->tipo === 'COTIZACION';
    $condicion = $d->condicion_pago === 'CREDITO' ? "Crédito {$d->dias_credito} días" : 'Contado';
    $igvPorcentaje = rtrim(rtrim((string) ($empresa?->igv_porcentaje ?? 18), '0'), '.');
    $anulado = in_array($d->estado, ['ANULADA', 'ANULADO'], true);
@endphp
<html>
<head>@include('pdf.partials.estilos')</head>
<body>

@if ($anulado)
    <div style="position: absolute; top: 120mm; left: 40mm; font-size: 60pt; color: #fecaca; rotate: -30;">ANULADO</div>
@endif

<table width="100%" class="cabecera">
    <tr>
        <td width="62%">
            <table>
                <tr>
                    @if ($logo)
                        <td style="padding-right: 3mm;"><img src="{{ $logo }}" style="max-height: 18mm; max-width: 45mm;"></td>
                    @endif
                    <td>
                        <div class="empresa-nombre">{{ $empresa?->nombre_comercial ?: $empresa?->razon_social }}</div>
                        @if ($empresa?->nombre_comercial && $empresa?->razon_social !== $empresa?->nombre_comercial)
                            <div>{{ $empresa->razon_social }}</div>
                        @endif
                        <div class="muted">{{ $empresa?->direccion_fiscal }}</div>
                        <div class="muted">{{ collect([$empresa?->telefono ? 'Tel. '.$empresa->telefono : null, $empresa?->email, $empresa?->web])->filter()->join(' · ') }}</div>
                    </td>
                </tr>
            </table>
        </td>
        <td width="38%">
            <table width="100%" class="documento">
                <tr><td class="ruc">RUC {{ $empresa?->ruc }}</td></tr>
                <tr><td class="tipo">{{ $cotizacion ? 'COTIZACIÓN' : 'PEDIDO DE VENTA' }}</td></tr>
                <tr><td class="numero">{{ $d->numero }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<table width="100%" class="datos">
    <tr>
        <td width="50%" rowspan="2">
            <div class="etiqueta">Cliente</div>
            <b>{{ $d->cliente?->razon_social }}</b>
            <div>{{ $d->cliente?->tipo_documento }} {{ $d->cliente?->numero_documento }}</div>
            <div class="sub">{{ $d->direccionEntrega?->direccion ?? $d->cliente?->direccion_fiscal }}</div>
        </td>
        <td width="25%"><div class="etiqueta">Fecha</div>{{ $d->fecha?->format('d/m/Y') }}</td>
        <td width="25%"><div class="etiqueta">{{ $cotizacion ? 'Válida hasta' : 'Vigente hasta' }}</div><b>{{ $d->valido_hasta?->format('d/m/Y') ?? '—' }}</b></td>
    </tr>
    <tr>
        <td><div class="etiqueta">Condición de pago</div>{{ $condicion }}</td>
        <td>
            <div class="etiqueta">Moneda</div>{{ $d->moneda?->nombre ?? $d->moneda?->codigo }}
            @if ((float) $d->tipo_cambio !== 1.0)<div class="sub">T.C. {{ $num($d->tipo_cambio, 3) }}</div>@endif
        </td>
    </tr>
    <tr>
        <td><div class="etiqueta">Vendedor</div>{{ $d->vendedor?->nombres ?? '—' }}</td>
        <td colspan="2">
            <div class="etiqueta">Despacho desde</div>{{ $d->almacen?->nombre }}
            @if ($d->observacion)<div class="sub">{{ $d->observacion }}</div>@endif
        </td>
    </tr>
</table>

<h2>Detalle</h2>
<table class="tabla">
    <thead>
        <tr>
            <th width="4%" class="right">#</th>
            <th width="9%">Código</th>
            <th>Producto</th>
            <th width="13%">Presentación</th>
            <th width="8%" class="right">Cant.</th>
            <th width="11%" class="right">P. unitario</th>
            <th width="9%" class="right">Dscto.</th>
            <th width="15%" class="right">Importe</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($d->detalles as $i => $l)
            <tr>
                <td class="right muted">{{ $i + 1 }}</td>
                <td class="mono">{{ $l->producto?->codigo }}</td>
                <td><b>{{ $l->producto?->nombre }}</b><div class="sub">{{ $l->producto?->laboratorio?->nombre ?? 'Sin laboratorio' }}</div></td>
                <td>{{ $l->presentacion?->nombre }}</td>
                <td class="right b">{{ $cant($l->cantidad) }}</td>
                <td class="right">{{ $precio($l->precio_unitario) }}</td>
                <td class="right">{{ (float) $l->descuento > 0 ? $num($l->descuento) : '—' }}</td>
                <td class="right">{{ $num($l->total) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="6" rowspan="3" class="condiciones">
                Precios en {{ $d->moneda?->nombre ?? $d->moneda?->codigo }}, incluyen IGV.
                @if ($cotizacion)
                    Precios y disponibilidad sujetos a confirmación al momento del pedido.
                @endif
            </td>
            <td class="right total-etiqueta">Op. gravada</td>
            <td class="right">{{ $simbolo }} {{ $num($d->subtotal) }}</td>
        </tr>
        <tr>
            <td class="right total-etiqueta">IGV {{ $igvPorcentaje }}%</td>
            <td class="right" style="border-top: none;">{{ $simbolo }} {{ $num($d->igv) }}</td>
        </tr>
        <tr>
            <td class="right total-etiqueta">Total</td>
            <td class="right" style="font-size: 9.5pt; white-space: nowrap;">{{ $simbolo }} {{ $num($d->total) }}</td>
        </tr>
    </tfoot>
</table>

</body>
</html>
