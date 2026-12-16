@php
    $num = fn ($v, $d = 2) => number_format((float) $v, $d, '.', ',');
    $anulado = $recepcion->estado === 'ANULADA';
@endphp
<html>
<head>@include('pdf.partials.estilos')</head>
<body>

@if ($anulado)
    <div style="position: absolute; top: 90mm; left: 40mm; font-size: 60pt; color: #fecaca; rotate: -30;">ANULADA</div>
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
                    </td>
                </tr>
            </table>
        </td>
        <td width="38%">
            <table width="100%" class="documento">
                <tr><td class="ruc">RUC {{ $empresa?->ruc }}</td></tr>
                <tr><td class="tipo">NOTA DE INGRESO</td></tr>
                <tr><td class="numero">{{ $recepcion->numero }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<table width="100%" class="datos">
    <tr>
        <td width="50%" rowspan="2">
            <div class="etiqueta">Proveedor</div>
            <b>{{ $recepcion->proveedor?->razon_social }}</b>
            <div>RUC {{ $recepcion->proveedor?->numero_documento }}</div>
            @if ($recepcion->proveedor?->direccion)<div class="sub">{{ $recepcion->proveedor->direccion }}</div>@endif
        </td>
        <td width="25%"><div class="etiqueta">Fecha de recepción</div>{{ $recepcion->fecha?->format('d/m/Y') }}</td>
        <td width="25%"><div class="etiqueta">Orden de compra</div><b>{{ $recepcion->ordenCompra?->numero }}</b></td>
    </tr>
    <tr>
        <td><div class="etiqueta">Almacén</div>{{ $recepcion->almacen?->nombre }}</td>
        <td><div class="etiqueta">Guía de remisión</div>{{ $recepcion->guia_remision ?: '—' }}</td>
    </tr>
    @if ($recepcion->observacion)
        <tr><td colspan="3"><div class="etiqueta">Observación</div>{{ $recepcion->observacion }}</td></tr>
    @endif
</table>

<h2>Mercadería recibida</h2>
<table class="tabla">
    <thead>
        <tr>
            <th width="4%">#</th>
            <th width="36%">Producto</th>
            <th width="16%">Presentación</th>
            <th width="9%" class="right">Cant.</th>
            <th width="7%" class="right">Bonif.</th>
            <th width="9%" class="right">Unidades</th>
            <th width="10%">Lote</th>
            <th width="9%">Vence</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($recepcion->detalles as $i => $d)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>
                    <b>{{ $d->producto?->nombre }}</b> {{ $d->producto?->concentracion }}
                    <div class="sub">{{ $d->producto?->codigo }}@if ($d->producto?->laboratorio) · {{ $d->producto->laboratorio->nombre }}@endif</div>
                </td>
                <td>{{ $d->presentacion?->nombre }}</td>
                <td class="right">{{ $num($d->cantidad, 0) }}</td>
                <td class="right">{{ (float) $d->bonificacion ? $num($d->bonificacion, 0) : '—' }}</td>
                <td class="right">{{ $num($d->cantidad_unidades, 0) }}</td>
                <td class="mono">{{ $d->lote?->numero_lote }}</td>
                <td>{{ $d->lote?->fecha_vencimiento?->format('d/m/Y') }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="5" class="right total-etiqueta">Total de unidades</td>
            <td class="right b">{{ $num($recepcion->detalles->sum(fn ($d) => (float) $d->cantidad_unidades), 0) }}</td>
            <td colspan="2"></td>
        </tr>
    </tfoot>
</table>

<table width="100%" style="margin-top: 22mm;">
    <tr>
        <td width="10%"></td>
        <td width="32%" class="center" style="border-top: 0.3mm solid #475569; padding-top: 1.5mm;">
            {{ $recepcion->usuario?->name ?? 'Recibido por' }}<div class="sub">Recibido por (almacén)</div>
        </td>
        <td width="16%"></td>
        <td width="32%" class="center" style="border-top: 0.3mm solid #475569; padding-top: 1.5mm;">
            &nbsp;<div class="sub">Entregado por (transportista)</div>
        </td>
        <td width="10%"></td>
    </tr>
</table>

</body>
</html>
