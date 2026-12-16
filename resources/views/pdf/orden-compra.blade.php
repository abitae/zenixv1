@php
    $cant = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ','), '0'), '.');
    $num = fn ($v, $d = 2) => number_format((float) $v, $d, '.', ',');
    // Precio con 2 decimales, o hasta 4 si los tiene, para que cantidad × precio cuadre con el subtotal
    $precio = function ($v) use ($num) {
        $cuatro = $num($v, 4);

        return str_ends_with($cuatro, '00') ? $num($v, 2) : rtrim($cuatro, '0');
    };
    $simbolo = $oc->moneda?->simbolo ?? 'S/';
    $condicion = match (true) {
        ! $oc->condicion_pago => '—',
        $oc->condicion_pago === 'CONTADO' => 'Contado',
        (bool) preg_match('/^CREDITO_(\d+)$/', $oc->condicion_pago, $m) => "Crédito {$m[1]} días",
        default => $oc->condicion_pago,
    };
    $igvPorcentaje = rtrim(rtrim((string) ($empresa?->igv_porcentaje ?? 18), '0'), '.');
    $anulada = $oc->estado === 'ANULADA';
@endphp
<html>
<head>@include('pdf.partials.estilos')</head>
<body>

@if ($anulada)
    <div style="position: absolute; top: 120mm; left: 40mm; font-size: 60pt; color: #fecaca; rotate: -30;">ANULADA</div>
@endif

{{-- Cabecera: empresa y recuadro del documento --}}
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
                        <div class="muted">
                            {{ collect([$empresa?->distrito, $empresa?->provincia, $empresa?->departamento])->filter()->join(' - ') }}
                        </div>
                        <div class="muted">
                            {{ collect([$empresa?->telefono ? 'Tel. '.$empresa->telefono : null, $empresa?->email, $empresa?->web])->filter()->join(' · ') }}
                        </div>
                    </td>
                </tr>
            </table>
        </td>
        <td width="38%">
            <table width="100%" class="documento">
                <tr><td class="ruc">RUC {{ $empresa?->ruc }}</td></tr>
                <tr><td class="tipo">ORDEN DE COMPRA</td></tr>
                <tr><td class="numero">{{ $oc->numero }}</td></tr>
            </table>
        </td>
    </tr>
</table>

{{-- Proveedor y condiciones --}}
<table width="100%" class="datos">
    <tr>
        <td width="50%" rowspan="2">
            <div class="etiqueta">Proveedor</div>
            <b>{{ $oc->proveedor?->razon_social }}</b>
            <div>RUC {{ $oc->proveedor?->numero_documento }}</div>
            @if ($oc->proveedor?->direccion)<div class="sub">{{ $oc->proveedor->direccion }}</div>@endif
            <div class="sub">{{ collect([$oc->proveedor?->telefono, $oc->proveedor?->email])->filter()->join(' · ') }}</div>
        </td>
        <td width="25%"><div class="etiqueta">Fecha de emisión</div>{{ $oc->fecha?->format('d/m/Y') }}</td>
        <td width="25%"><div class="etiqueta">Fecha de entrega</div><b>{{ $oc->fecha_entrega?->format('d/m/Y') ?? '—' }}</b></td>
    </tr>
    <tr>
        <td><div class="etiqueta">Condición de pago</div>{{ $condicion }}</td>
        <td>
            <div class="etiqueta">Moneda</div>{{ $oc->moneda?->nombre ?? $oc->moneda?->codigo }}
            @if ((float) $oc->tipo_cambio !== 1.0)<div class="sub">T.C. {{ $num($oc->tipo_cambio, 3) }}</div>@endif
        </td>
    </tr>
    <tr>
        <td><div class="etiqueta">Lugar de entrega</div>{{ $oc->almacen?->nombre }}<div class="sub">{{ $oc->almacen?->direccion }}</div></td>
        <td colspan="2">
            <div class="etiqueta">Referencia</div>
            {{ $oc->solicitudCotizacion ? 'Requerimiento '.$oc->solicitudCotizacion->numero : '—' }}
            @if ($oc->observacion)<div class="sub">{{ $oc->observacion }}</div>@endif
        </td>
    </tr>
</table>

{{-- Detalle --}}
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
            <th width="15%" class="right">Subtotal</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($oc->detalles as $i => $d)
            <tr>
                <td class="right muted">{{ $i + 1 }}</td>
                <td class="mono">{{ $d->producto?->codigo }}</td>
                <td>
                    <b>{{ $d->producto?->nombre }}</b>
                    <div class="sub">{{ $d->producto?->laboratorio?->nombre ?? 'Sin laboratorio' }}</div>
                    @if ((float) $d->precio_unitario === 0.0)
                        <div class="sub"><i>Bonificación sin costo</i></div>
                    @endif
                </td>
                <td>
                    {{ $d->presentacion?->nombre }}
                    @if ((float) $d->presentacion?->factor !== 1.0)
                        <div class="sub">× {{ $cant($d->presentacion->factor) }} = {{ $cant($d->cantidad * $d->presentacion->factor) }} und.</div>
                    @endif
                </td>
                <td class="right b">{{ $cant($d->cantidad) }}</td>
                <td class="right">{{ $precio($d->precio_unitario) }}</td>
                <td class="right">{{ (float) $d->descuento > 0 ? $num($d->descuento) : '—' }}</td>
                <td class="right">{{ $num($d->subtotal) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="6" rowspan="3" class="condiciones">
                Precios en {{ $oc->moneda?->nombre ?? $oc->moneda?->codigo }}.
                Indicar el número de esta orden en la guía de remisión y en la factura.
                Los productos deben entregarse con lote y fecha de vencimiento visibles.
            </td>
            <td class="right total-etiqueta">Subtotal</td>
            <td class="right">{{ $simbolo }} {{ $num($oc->subtotal) }}</td>
        </tr>
        <tr>
            <td class="right total-etiqueta">IGV {{ $igvPorcentaje }}%</td>
            <td class="right" style="border-top: none;">{{ $simbolo }} {{ $num($oc->igv) }}</td>
        </tr>
        <tr>
            <td class="right total-etiqueta">Total</td>
            <td class="right" style="font-size: 9.5pt; white-space: nowrap;">{{ $simbolo }} {{ $num($oc->total) }}</td>
        </tr>
    </tfoot>
</table>

{{-- Firmas --}}
<table width="100%" style="margin-top: 22mm;">
    <tr>
        <td width="10%"></td>
        <td width="32%" class="center" style="border-top: 0.3mm solid #475569; padding-top: 1.5mm;">
            {{ $oc->usuario?->name ?? 'Elaborado por' }}<div class="sub">Elaborado por</div>
        </td>
        <td width="16%"></td>
        <td width="32%" class="center" style="border-top: 0.3mm solid #475569; padding-top: 1.5mm;">
            {{ $oc->aprobador?->name ?? 'Aprobado por' }}<div class="sub">Aprobado por</div>
        </td>
        <td width="10%"></td>
    </tr>
</table>

</body>
</html>
