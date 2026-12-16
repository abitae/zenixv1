@php
    $cant = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ','), '0'), '.');
    $num = fn ($v, $d = 2) => number_format((float) $v, $d, '.', ',');
    $precio = function ($v) use ($num) {
        $cuatro = $num($v, 4);

        return str_ends_with($cuatro, '00') ? $num($v, 2) : rtrim($cuatro, '0');
    };
    $simbolo = $v->moneda?->simbolo ?? 'S/';
    $titulo = [
        'FACTURA' => 'FACTURA',
        'BOLETA' => 'BOLETA DE VENTA',
        'NOTA_VENTA' => 'NOTA DE VENTA',
        'NOTA_CREDITO' => 'NOTA DE CRÉDITO',
    ][$v->tipo_comprobante] ?? $v->tipo_comprobante;
    $igvPorcentaje = rtrim(rtrim((string) ($empresa?->igv_porcentaje ?? 18), '0'), '.');
@endphp
<html>
<head>@include('pdf.partials.estilos')</head>
<body>

@if ($v->estado === 'ANULADA')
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
                        <div class="muted">{{ $v->almacen?->nombre }} · {{ $v->almacen?->direccion }}</div>
                    </td>
                </tr>
            </table>
        </td>
        <td width="38%">
            <table width="100%" class="documento">
                <tr><td class="ruc">RUC {{ $empresa?->ruc }}</td></tr>
                <tr><td class="tipo">{{ $titulo }}</td></tr>
                <tr><td class="numero">{{ $v->numero_completo }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<table width="100%" class="datos">
    <tr>
        <td width="50%" rowspan="2">
            <div class="etiqueta">Cliente</div>
            <b>{{ $v->cliente?->razon_social }}</b>
            <div>{{ $v->cliente?->tipo_documento }} {{ $v->cliente?->numero_documento }}</div>
            <div class="sub">{{ $v->direccionEntrega?->direccion ?? $v->cliente?->direccion_fiscal }}</div>
        </td>
        <td width="25%"><div class="etiqueta">Fecha de emisión</div>{{ $v->fecha_emision?->format('d/m/Y') }}</td>
        <td width="25%"><div class="etiqueta">Vencimiento</div>{{ $v->fecha_vencimiento?->format('d/m/Y') ?? '—' }}</td>
    </tr>
    <tr>
        <td><div class="etiqueta">Condición</div>{{ $v->condicion_pago === 'CREDITO' ? 'Crédito' : 'Contado' }}</td>
        <td>
            <div class="etiqueta">Moneda</div>{{ $v->moneda?->nombre ?? $v->moneda?->codigo }}
            @if ((float) $v->tipo_cambio !== 1.0)<div class="sub">T.C. {{ $num($v->tipo_cambio, 3) }}</div>@endif
        </td>
    </tr>
    <tr>
        <td><div class="etiqueta">Vendedor</div>{{ $v->vendedor?->nombres ?? '—' }}</td>
        <td colspan="2">
            @if ($v->referencia)
                <div class="etiqueta">Documento que modifica</div>{{ $v->referencia->numero_completo }}
                <div class="sub">Motivo {{ $v->motivo_nota }}: {{ \App\Services\Ventas\VentaService::MOTIVOS_NOTA[$v->motivo_nota] ?? '' }}</div>
            @else
                <div class="etiqueta">Referencia</div>{{ $v->pedido ? 'Pedido '.$v->pedido->numero : '—' }}
            @endif
            @if ($v->observacion)<div class="sub">{{ $v->observacion }}</div>@endif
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
            <th width="13%">Lote / Vence</th>
            <th width="8%" class="right">Cant.</th>
            <th width="11%" class="right">P. unitario</th>
            <th width="9%" class="right">Dscto.</th>
            <th width="15%" class="right">Importe</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($v->detalles as $i => $l)
            <tr>
                <td class="right muted">{{ $i + 1 }}</td>
                <td class="mono">{{ $l->producto?->codigo }}</td>
                <td><b>{{ $l->producto?->nombre }}</b><div class="sub">{{ $l->presentacion?->nombre }} · {{ $l->producto?->laboratorio?->nombre ?? 'Sin laboratorio' }}</div></td>
                <td class="mono">{{ $l->lote?->numero_lote }}<div class="sub">{{ $l->lote?->fecha_vencimiento?->format('d/m/Y') }}</div></td>
                <td class="right b">{{ (float) $l->cantidad > 0 ? $cant($l->cantidad) : '—' }}</td>
                <td class="right">{{ $precio($l->precio_unitario) }}</td>
                <td class="right">{{ (float) $l->descuento > 0 ? $num($l->descuento) : '—' }}</td>
                <td class="right">{{ $num($l->total) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="6" rowspan="4" class="condiciones">
                Importes en {{ $v->moneda?->nombre ?? $v->moneda?->codigo }}. Representación impresa del comprobante emitido por el sistema.
            </td>
            <td class="right total-etiqueta">Op. gravada</td>
            <td class="right">{{ $simbolo }} {{ $num($v->op_gravada) }}</td>
        </tr>
        <tr>
            <td class="right total-etiqueta">Op. exonerada / inafecta</td>
            <td class="right" style="border-top: none;">{{ $simbolo }} {{ $num((float) $v->op_exonerada + (float) $v->op_inafecta) }}</td>
        </tr>
        <tr>
            <td class="right total-etiqueta">IGV {{ $igvPorcentaje }}%</td>
            <td class="right" style="border-top: none;">{{ $simbolo }} {{ $num($v->igv) }}</td>
        </tr>
        <tr>
            <td class="right total-etiqueta">Total</td>
            <td class="right" style="font-size: 9.5pt; white-space: nowrap;">{{ $simbolo }} {{ $num($v->total) }}</td>
        </tr>
    </tfoot>
</table>

</body>
</html>
