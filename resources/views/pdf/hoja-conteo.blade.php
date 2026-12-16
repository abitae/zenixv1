@php
    $num = fn ($v, $d = 0) => number_format((float) $v, $d, '.', ',');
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
                <tr><td class="tipo">HOJA DE CONTEO</td></tr>
                <tr><td class="numero">{{ $almacen->codigo }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<table width="100%" class="datos">
    <tr>
        <td width="40%"><div class="etiqueta">Almacén</div><b>{{ $almacen->nombre }}</b></td>
        <td width="30%"><div class="etiqueta">Laboratorio</div>{{ $laboratorio ?? 'Todos' }}</td>
        <td width="15%"><div class="etiqueta">Fecha de conteo</div>&nbsp;</td>
        <td width="15%"><div class="etiqueta">Impreso</div>{{ now()->format('d/m/Y H:i') }}</td>
    </tr>
</table>

<h2>Lotes con stock ({{ $lotes->count() }})</h2>
<table class="tabla">
    <thead>
        <tr>
            <th width="4%">#</th>
            <th width="{{ $conSistema ? 42 : 51 }}%">Producto</th>
            <th width="13%">Lote</th>
            <th width="10%">Vence</th>
            @if ($conSistema)<th width="9%" class="right">Sistema</th>@endif
            <th width="11%" class="center">Contado</th>
            <th width="11%">Obs.</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($lotes as $i => $s)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>
                    <b>{{ $s->producto?->nombre }}</b> {{ $s->producto?->concentracion }}
                    <div class="sub">{{ $s->producto?->codigo }}@if ($s->producto?->laboratorio) · {{ $s->producto->laboratorio->nombre }}@endif</div>
                </td>
                <td class="mono">{{ $s->lote?->numero_lote }}</td>
                <td>{{ $s->lote?->fecha_vencimiento?->format('d/m/Y') }}</td>
                @if ($conSistema)<td class="right">{{ $num($s->cantidad) }}</td>@endif
                <td class="llenar"></td>
                <td class="llenar"></td>
            </tr>
        @endforeach
    </tbody>
</table>

<table width="100%" style="margin-top: 18mm;">
    <tr>
        <td width="10%"></td>
        <td width="32%" class="center" style="border-top: 0.3mm solid #475569; padding-top: 1.5mm;">&nbsp;<div class="sub">Contado por</div></td>
        <td width="16%"></td>
        <td width="32%" class="center" style="border-top: 0.3mm solid #475569; padding-top: 1.5mm;">&nbsp;<div class="sub">Supervisado por</div></td>
        <td width="10%"></td>
    </tr>
</table>

</body>
</html>
