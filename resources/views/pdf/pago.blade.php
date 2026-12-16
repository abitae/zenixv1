@php
    $num = fn ($v, $d = 2) => number_format((float) $v, $d, '.', ',');
    $simbolo = $pago->moneda?->simbolo ?? 'S/';
    $anulado = $pago->estado === 'ANULADO';
    $tipos = ['FACTURA' => 'Factura', 'BOLETA' => 'Boleta', 'NOTA_VENTA' => 'Nota de venta', 'OTRO' => 'Otro', 'NOTA_DEBITO' => 'Nota de débito'];
@endphp
<html>
<head>@include('pdf.partials.estilos')</head>
<body>

@if ($anulado)
    <div style="position: absolute; top: 90mm; left: 40mm; font-size: 60pt; color: #fecaca; rotate: -30;">ANULADO</div>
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
                <tr><td class="tipo">CONSTANCIA DE PAGO</td></tr>
                <tr><td class="numero">{{ $pago->numero }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<table width="100%" class="datos">
    <tr>
        <td width="50%" rowspan="2">
            <div class="etiqueta">Pagado a</div>
            <b>{{ $pago->proveedor?->razon_social }}</b>
            <div>RUC {{ $pago->proveedor?->numero_documento }}</div>
            @if ($pago->proveedor?->direccion)<div class="sub">{{ $pago->proveedor->direccion }}</div>@endif
        </td>
        <td width="25%"><div class="etiqueta">Fecha</div>{{ $pago->fecha?->format('d/m/Y') }}</td>
        <td width="25%"><div class="etiqueta">Monto</div><b>{{ $simbolo }} {{ $num($pago->monto) }}</b></td>
    </tr>
    <tr>
        <td><div class="etiqueta">Método de pago</div>{{ $pago->metodoPago?->nombre }}</td>
        <td><div class="etiqueta">N° de operación</div>{{ $pago->referencia ?: '—' }}</td>
    </tr>
    @if ($pago->observacion)
        <tr><td colspan="3"><div class="etiqueta">Observación</div>{{ $pago->observacion }}</td></tr>
    @endif
</table>

<h2>Comprobantes cancelados con este pago</h2>
<table class="tabla">
    <thead>
        <tr>
            <th width="16%">Tipo</th>
            <th width="18%">Comprobante</th>
            <th width="14%">Emisión</th>
            <th width="17%" class="right">Total</th>
            <th width="17%" class="right">Aplicado</th>
            <th width="18%" class="right">Saldo actual</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($pago->aplicaciones as $a)
            <tr>
                <td>{{ $tipos[$a->compra?->tipo_comprobante] ?? $a->compra?->tipo_comprobante }}</td>
                <td class="mono">{{ $a->compra?->serie }}-{{ $a->compra?->numero }}</td>
                <td>{{ $a->compra?->fecha_emision?->format('d/m/Y') }}</td>
                <td class="right">{{ $num($a->compra?->total) }}</td>
                <td class="right b">{{ $num($a->monto) }}</td>
                <td class="right">{{ $num($a->compra?->saldo) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="4" class="right total-etiqueta">Total pagado</td>
            <td class="right" style="font-size: 9.5pt; white-space: nowrap;">{{ $simbolo }} {{ $num($pago->monto) }}</td>
            <td></td>
        </tr>
    </tfoot>
</table>

<table width="100%" style="margin-top: 22mm;">
    <tr>
        <td width="10%"></td>
        <td width="32%" class="center" style="border-top: 0.3mm solid #475569; padding-top: 1.5mm;">
            {{ $pago->usuario?->name ?? 'Registrado por' }}<div class="sub">Registrado por</div>
        </td>
        <td width="16%"></td>
        <td width="32%" class="center" style="border-top: 0.3mm solid #475569; padding-top: 1.5mm;">
            &nbsp;<div class="sub">Recibí conforme</div>
        </td>
        <td width="10%"></td>
    </tr>
</table>

</body>
</html>
