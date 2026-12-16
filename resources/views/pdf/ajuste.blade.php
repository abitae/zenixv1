@php
    $num = fn ($v, $d = 0) => number_format((float) $v, $d, '.', ',');
    $a = $ajuste;
    $motivos = [
        'INVENTARIO_INICIAL' => 'Inventario inicial', 'INVENTARIO_FISICO' => 'Inventario físico', 'MERMA' => 'Merma',
        'VENCIDO' => 'Producto vencido', 'ROTURA' => 'Rotura', 'MUESTRA_MEDICA' => 'Muestra médica', 'OTRO' => 'Otro',
    ];
    $estados = ['BORRADOR' => 'Por aprobar', 'APROBADO' => 'Aprobado', 'ANULADO' => 'Anulado'];
    $valor = $a->detalles->sum(fn ($d) => (float) $d->diferencia * (float) $d->costo_unitario);
@endphp
<html>
<head>@include('pdf.partials.estilos')</head>
<body>

@if ($a->estado === 'ANULADO')
    <div style="position: absolute; top: 90mm; left: 40mm; font-size: 60pt; color: #fecaca; rotate: -30;">ANULADO</div>
@endif
@if ($a->estado === 'BORRADOR')
    <div style="position: absolute; top: 90mm; left: 40mm; font-size: 60pt; color: #fecaca; rotate: -30;">POR APROBAR</div>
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
                <tr><td class="tipo">ACTA DE AJUSTE</td></tr>
                <tr><td class="numero">{{ $a->numero }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<table width="100%" class="datos">
    <tr>
        <td width="35%"><div class="etiqueta">Almacén</div><b>{{ $a->almacen?->nombre }}</b></td>
        <td width="25%"><div class="etiqueta">Motivo</div><b>{{ $motivos[$a->motivo] ?? $a->motivo }}</b></td>
        <td width="20%"><div class="etiqueta">Fecha</div>{{ $a->fecha?->format('d/m/Y H:i') }}</td>
        <td width="20%"><div class="etiqueta">Estado</div>{{ $estados[$a->estado] ?? $a->estado }}</td>
    </tr>
    @if ($a->observacion)
        <tr><td colspan="4"><div class="etiqueta">Observación</div>{{ $a->observacion }}</td></tr>
    @endif
</table>

<h2>Detalle del ajuste</h2>
<table class="tabla">
    <thead>
        <tr>
            <th width="4%">#</th>
            <th width="34%">Producto</th>
            <th width="11%">Lote</th>
            <th width="9%">Vence</th>
            <th width="9%" class="right">Sistema</th>
            <th width="9%" class="right">Físico</th>
            <th width="8%" class="right">Diferencia</th>
            <th width="7%" class="right">Costo</th>
            <th width="9%" class="right">Valor</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($a->detalles as $i => $d)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>
                    <b>{{ $d->producto?->nombre }}</b> {{ $d->producto?->concentracion }}
                    <div class="sub">{{ $d->producto?->codigo }}@if ($d->producto?->laboratorio) · {{ $d->producto->laboratorio->nombre }}@endif</div>
                </td>
                <td class="mono">{{ $d->lote?->numero_lote }}</td>
                <td>{{ $d->lote?->fecha_vencimiento?->format('d/m/Y') }}</td>
                <td class="right">{{ $num($d->cantidad_sistema) }}</td>
                <td class="right">{{ $num($d->cantidad_fisica) }}</td>
                <td class="right b">{{ (float) $d->diferencia > 0 ? '+' : '' }}{{ $num($d->diferencia) }}</td>
                <td class="right">{{ $num($d->costo_unitario, 4) }}</td>
                <td class="right">{{ $num((float) $d->diferencia * (float) $d->costo_unitario, 2) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="6" class="right total-etiqueta">Ingresan / salen</td>
            <td class="right b">
                +{{ $num($a->detalles->sum(fn ($d) => max(0, (float) $d->diferencia))) }}
                / −{{ $num($a->detalles->sum(fn ($d) => max(0, -(float) $d->diferencia))) }}
            </td>
            <td class="right total-etiqueta">Valor neto</td>
            <td class="right b">S/ {{ $num($valor, 2) }}</td>
        </tr>
    </tfoot>
</table>

<table width="100%" style="margin-top: 22mm;">
    <tr>
        <td width="10%"></td>
        <td width="32%" class="center" style="border-top: 0.3mm solid #475569; padding-top: 1.5mm;">
            {{ $a->usuario?->name ?? '&nbsp;' }}<div class="sub">Registrado por</div>
        </td>
        <td width="16%"></td>
        <td width="32%" class="center" style="border-top: 0.3mm solid #475569; padding-top: 1.5mm;">
            {{ $a->aprobador?->name ?? '&nbsp;' }}<div class="sub">Aprobado por</div>
        </td>
        <td width="10%"></td>
    </tr>
</table>

</body>
</html>
