@php
    $estados = [
        'BORRADOR' => ['Borrador', '#e2e8f0', '#334155'],
        'ENVIADA' => ['Enviado', '#dbeafe', '#1e40af'],
        'EN_EVALUACION' => ['En evaluación', '#fef3c7', '#92400e'],
        'ADJUDICADA' => ['Adjudicado', '#d1fae5', '#065f46'],
        'CERRADA' => ['Cerrado', '#ede9fe', '#5b21b6'],
        'ANULADA' => ['Anulado', '#fee2e2', '#991b1b'],
    ];
    [$estadoTexto, $estadoFondo, $estadoColor] = $estados[$r->estado] ?? [$r->estado, '#e2e8f0', '#334155'];
    $cant = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ','), '0'), '.');
@endphp
<html>
<head>@include('pdf.partials.estilos')</head>
<body>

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
                <tr><td class="tipo">SOLICITUD DE COTIZACIÓN</td></tr>
                <tr><td class="numero">{{ $r->numero }}</td></tr>
            </table>
        </td>
    </tr>
</table>

{{-- Datos generales --}}
<table width="100%" class="datos">
    <tr>
        <td width="25%"><div class="etiqueta">Fecha</div>{{ $r->fecha?->format('d/m/Y') }}</td>
        <td width="25%"><div class="etiqueta">Responder hasta</div><b>{{ $r->fecha_limite?->format('d/m/Y') ?? '—' }}</b></td>
        <td width="30%"><div class="etiqueta">Entregar en</div>{{ $r->almacen?->nombre }}<div class="sub">{{ $r->almacen?->direccion }}</div></td>
        <td width="20%">
            <div class="etiqueta">Estado</div>
            <span class="estado" style="background-color: {{ $estadoFondo }}; color: {{ $estadoColor }};">{{ $estadoTexto }}</span>
        </td>
    </tr>
    <tr>
        <td colspan="2"><div class="etiqueta">Solicitado por</div>{{ $r->usuario?->name ?? '—' }}</td>
        <td colspan="2"><div class="etiqueta">Observación</div>{{ $r->observacion ?: '—' }}</td>
    </tr>
</table>

{{-- Productos: precio unitario y subtotal en blanco para que el proveedor los complete --}}
<h2>Productos solicitados ({{ $r->detalles->count() }})</h2>
<table class="tabla">
    <thead>
        <tr>
            <th width="4%" class="right">#</th>
            <th width="9%">Código</th>
            <th>Producto</th>
            <th width="16%">Presentación</th>
            <th width="8%" class="right">Cant.</th>
            <th width="12%" class="right">P. unitario</th>
            <th width="13%" class="right">Subtotal</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($r->detalles as $i => $d)
            <tr>
                <td class="right muted">{{ $i + 1 }}</td>
                <td class="mono">{{ $d->producto?->codigo }}</td>
                <td>
                    <b>{{ $d->producto?->nombre }}</b>
                    <div class="sub">{{ $d->producto?->laboratorio?->nombre ?? 'Sin laboratorio' }}</div>
                    @if ($d->especificaciones)
                        <div class="sub"><i>{{ $d->especificaciones }}</i></div>
                    @endif
                </td>
                <td>
                    {{ $d->presentacion?->nombre }}
                    @if ((float) $d->presentacion?->factor !== 1.0)
                        <div class="sub">× {{ $cant($d->presentacion->factor) }} = {{ $cant($d->cantidad * $d->presentacion->factor) }} und.</div>
                    @endif
                </td>
                <td class="right b">{{ $cant($d->cantidad) }}</td>
                <td class="llenar"></td>
                <td class="llenar"></td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="5" rowspan="3" class="condiciones">
                Moneda: ____________ &nbsp; Condición de pago: ________________ &nbsp; Entrega: ______ días
                <br>Validez de la oferta: ____________ &nbsp; Precios sin IGV.
            </td>
            <td class="right total-etiqueta">Subtotal</td>
            <td class="llenar"></td>
        </tr>
        <tr>
            <td class="right total-etiqueta">IGV {{ $empresa?->igv_porcentaje ? rtrim(rtrim((string) $empresa->igv_porcentaje, '0'), '.') : 18 }}%</td>
            <td class="llenar"></td>
        </tr>
        <tr>
            <td class="right total-etiqueta">Total</td>
            <td class="llenar"></td>
        </tr>
    </tfoot>
</table>

@if (in_array($r->estado, ['BORRADOR', 'ENVIADA', 'EN_EVALUACION'], true))
<div class="nota">
    Agradeceremos enviar su cotización hasta el <b>{{ $r->fecha_limite?->format('d/m/Y') ?? 'plazo indicado' }}</b>
    indicando precios unitarios sin IGV, moneda, condición de pago, plazo de entrega, fecha de vencimiento y lote
    de los productos ofertados, y validez de la oferta. Referencia: <b>{{ $r->numero }}</b>.
</div>
@endif

</body>
</html>
