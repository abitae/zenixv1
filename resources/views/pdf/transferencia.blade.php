@php
    $num = fn ($v, $d = 0) => number_format((float) $v, $d, '.', ',');
    $t = $transferencia;
    $recibida = $t->estado === 'RECIBIDA';
    $estados = ['BORRADOR' => 'Borrador', 'EN_TRANSITO' => 'En tránsito', 'RECIBIDA' => 'Recibida', 'ANULADA' => 'Anulada'];
@endphp
<html>
<head>@include('pdf.partials.estilos')</head>
<body>

@if ($t->estado === 'ANULADA')
    <div style="position: absolute; top: 90mm; left: 40mm; font-size: 60pt; color: #fecaca; rotate: -30;">ANULADA</div>
@endif
@if ($t->estado === 'BORRADOR')
    <div style="position: absolute; top: 90mm; left: 40mm; font-size: 60pt; color: #fecaca; rotate: -30;">BORRADOR</div>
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
                <tr><td class="tipo">GUÍA DE TRANSFERENCIA</td></tr>
                <tr><td class="numero">{{ $t->numero }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<table width="100%" class="datos">
    <tr>
        <td width="35%">
            <div class="etiqueta">Almacén de origen</div>
            <b>{{ $t->almacenOrigen?->nombre }}</b>
            @if ($t->almacenOrigen?->direccion)<div class="sub">{{ $t->almacenOrigen->direccion }}</div>@endif
        </td>
        <td width="35%">
            <div class="etiqueta">Almacén de destino</div>
            <b>{{ $t->almacenDestino?->nombre }}</b>
            @if ($t->almacenDestino?->direccion)<div class="sub">{{ $t->almacenDestino->direccion }}</div>@endif
        </td>
        <td width="15%"><div class="etiqueta">Fecha</div>{{ $t->fecha?->format('d/m/Y H:i') }}</td>
        <td width="15%"><div class="etiqueta">Estado</div>{{ $estados[$t->estado] ?? $t->estado }}</td>
    </tr>
    @if ($recibida)
        <tr><td colspan="4"><div class="etiqueta">Recibido</div>{{ $t->recibido_at?->format('d/m/Y H:i') }} por {{ $t->receptor?->name }}</td></tr>
    @endif
    @if ($t->observacion)
        <tr><td colspan="4"><div class="etiqueta">Observación</div>{{ $t->observacion }}</td></tr>
    @endif
</table>

<h2>Mercadería transferida</h2>
<table class="tabla">
    <thead>
        <tr>
            <th width="4%">#</th>
            <th width="{{ $recibida ? 42 : 52 }}%">Producto</th>
            <th width="14%">Lote</th>
            <th width="12%">Vence</th>
            <th width="9%" class="right">Enviado</th>
            @if ($recibida)
                <th width="9%" class="right">Recibido</th>
                <th width="10%" class="right">Faltante</th>
            @else
                <th width="9%" class="center">Recibido</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @foreach ($t->detalles as $i => $d)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>
                    <b>{{ $d->producto?->nombre }}</b> {{ $d->producto?->concentracion }}
                    <div class="sub">{{ $d->producto?->codigo }}@if ($d->producto?->laboratorio) · {{ $d->producto->laboratorio->nombre }}@endif</div>
                </td>
                <td class="mono">{{ $d->lote?->numero_lote }}</td>
                <td>{{ $d->lote?->fecha_vencimiento?->format('d/m/Y') }}</td>
                <td class="right">{{ $num($d->cantidad) }}</td>
                @if ($recibida)
                    <td class="right">{{ $num($d->cantidad_recibida) }}</td>
                    <td class="right">{{ (float) $d->cantidad - (float) $d->cantidad_recibida > 0 ? $num((float) $d->cantidad - (float) $d->cantidad_recibida) : '—' }}</td>
                @else
                    <td class="llenar"></td>
                @endif
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="4" class="right total-etiqueta">Total de unidades</td>
            <td class="right b">{{ $num($t->detalles->sum(fn ($d) => (float) $d->cantidad)) }}</td>
            @if ($recibida)
                <td class="right b">{{ $num($t->detalles->sum(fn ($d) => (float) $d->cantidad_recibida)) }}</td>
                <td></td>
            @else
                <td></td>
            @endif
        </tr>
    </tfoot>
</table>

<table width="100%" style="margin-top: 22mm;">
    <tr>
        <td width="10%"></td>
        <td width="32%" class="center" style="border-top: 0.3mm solid #475569; padding-top: 1.5mm;">
            {{ $t->usuario?->name ?? '&nbsp;' }}<div class="sub">Despachado por (origen)</div>
        </td>
        <td width="16%"></td>
        <td width="32%" class="center" style="border-top: 0.3mm solid #475569; padding-top: 1.5mm;">
            {{ $t->receptor?->name ?? '&nbsp;' }}<div class="sub">Recibido por (destino)</div>
        </td>
        <td width="10%"></td>
    </tr>
</table>

</body>
</html>
