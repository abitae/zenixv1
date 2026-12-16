<script setup lang="ts">
import { puede } from '@/lib/permisos';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Ban,
    Check,
    Copy,
    FileOutput,
    Lock,
    Pencil,
    Printer,
    Receipt,
    Send,
    X,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import ComprobanteVentaController from '@/actions/App/Http/Controllers/Ventas/ComprobanteVentaController';
import CotizacionVentaController from '@/actions/App/Http/Controllers/Ventas/CotizacionVentaController';
import PedidoVentaController from '@/actions/App/Http/Controllers/Ventas/PedidoVentaController';
import { Campo, ConfirmarAccion, Etiqueta } from '@/components/maestros';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import VistaPreviaPdf from '@/components/VistaPreviaPdf.vue';
import { cant, etiqueta, fecha, fechaHora, num } from '@/lib/formato';
import TrazabilidadVenta from './TrazabilidadVenta.vue';
import { ESTADOS_COTIZACION, ESTADOS_PEDIDO } from './ventas';
import type { DatosTrazabilidadVenta } from './ventas';

export type LineaDocumento = {
    id: number;
    cantidad: string;
    cantidad_atendida: string;
    factor: string;
    precio_unitario: string;
    descuento: string;
    total: string;
    disponible: number;
    reservado: number;
    producto: {
        codigo: string;
        nombre: string;
        concentracion: string | null;
        laboratorio: { nombre: string } | null;
    } | null;
    presentacion: { nombre: string; factor: string } | null;
    reservas: {
        id: number;
        cantidad_unidades: string;
        lote: { numero_lote: string; fecha_vencimiento: string } | null;
    }[];
};

export type DocumentoVenta = {
    id: number;
    numero: string;
    estado: string;
    fecha: string;
    valido_hasta: string | null;
    condicion_pago: string;
    dias_credito: number;
    tipo_cambio: string;
    subtotal: string;
    igv: string;
    total: string;
    descuento: string;
    observacion: string | null;
    motivo_rechazo: string | null;
    motivo_anulacion: string | null;
    enviado_at: string | null;
    respondido_at: string | null;
    aprobado_at: string | null;
    cliente: {
        id: number;
        tipo_documento: string;
        numero_documento: string;
        razon_social: string;
        direccion_fiscal: string | null;
        telefono: string | null;
        email: string | null;
        bloqueado: boolean;
    } | null;
    direccion_entrega: { nombre: string; direccion: string } | null;
    vendedor: { codigo: string; nombres: string } | null;
    almacen: { codigo: string; nombre: string };
    lista_precio: { nombre: string } | null;
    moneda: { codigo: string; simbolo: string } | null;
    usuario: { name: string } | null;
    aprobador: { name: string } | null;
    detalles: LineaDocumento[];
    trazabilidad: DatosTrazabilidadVenta;
};

const props = defineProps<{
    documento: DocumentoVenta;
    tipo: 'cotizacion' | 'pedido';
    icono: Component;
}>();

const d = computed(() => props.documento);
const esCotizacion = props.tipo === 'cotizacion';
const nombre = esCotizacion ? 'Cotización' : 'Pedido';
const permiso = (accion: string) =>
    puede(`ventas.${esCotizacion ? 'cotizaciones' : 'pedidos'}.${accion}`);
const estado = computed(
    () =>
        (esCotizacion ? ESTADOS_COTIZACION : ESTADOS_PEDIDO)[
            d.value.estado
        ] ?? {
            label: d.value.estado,
            tono: 'gris' as const,
        },
);
const simbolo = computed(() => d.value.moneda?.simbolo ?? '');

const editable = computed(() =>
    (esCotizacion ? ['BORRADOR', 'ENVIADA'] : ['BORRADOR']).includes(
        d.value.estado,
    ),
);
const anulable = computed(() =>
    (esCotizacion
        ? ['BORRADOR', 'ENVIADA', 'ACEPTADA', 'RECHAZADA', 'VENCIDA']
        : ['BORRADOR', 'APROBADO', 'VENCIDO']
    ).includes(d.value.estado),
);
const facturable = computed(
    () =>
        !esCotizacion &&
        ['APROBADO', 'PARCIAL'].includes(d.value.estado) &&
        puede('ventas.comprobantes.crear'),
);
const conReserva = computed(() =>
    ['APROBADO', 'PARCIAL'].includes(d.value.estado),
);

/* Acciones con confirmación (algunas piden motivo) */
type Accion =
    | 'enviar'
    | 'aceptar'
    | 'rechazar'
    | 'convertir'
    | 'duplicar'
    | 'aprobar'
    | 'anular';
const accion = ref<Accion | null>(null);
const motivo = ref('');
const errorMotivo = ref('');
const procesando = ref(false);
const confirmando = computed({
    get: () => accion.value !== null,
    set: (v) => !v && (accion.value = null),
});
const conMotivo = computed(
    () => accion.value === 'rechazar' || accion.value === 'anular',
);

const textos = computed(() => {
    const n = d.value.numero;
    switch (accion.value) {
        case 'enviar':
            return {
                titulo: '¿Marcar como enviada?',
                boton: 'Marcar enviada',
                mensaje: `Se registrará que ${n} fue enviada al cliente. Si luego la editas, volverá a borrador.`,
            };
        case 'aceptar':
            return {
                titulo: '¿Registrar la aceptación?',
                boton: 'Aceptada',
                mensaje: `El cliente aceptó ${n}. Luego podrás convertirla en pedido.`,
            };
        case 'rechazar':
            return {
                titulo: '¿Registrar el rechazo?',
                boton: 'Rechazada',
                mensaje: `Indica por qué el cliente rechazó ${n}.`,
            };
        case 'convertir':
            return {
                titulo: '¿Convertir en pedido?',
                boton: 'Generar pedido',
                mensaje:
                    'Se creará un pedido en borrador con las mismas líneas y precios. El stock se reserva al aprobar el pedido.',
            };
        case 'duplicar':
            return {
                titulo: '¿Duplicar como nueva cotización?',
                boton: 'Duplicar',
                mensaje:
                    'Se creará una cotización en borrador con la fecha de hoy y las mismas líneas.',
            };
        case 'aprobar':
            return {
                titulo: '¿Aprobar el pedido?',
                boton: 'Aprobar y reservar',
                mensaje:
                    'Se valida el crédito del cliente y se reserva el stock por lote (primero lo que vence antes). Si falta stock, se indicará en qué línea.',
            };
        default:
            return {
                titulo: `¿Anular ${esCotizacion ? 'la cotización' : 'el pedido'}?`,
                boton: 'Anular',
                mensaje: esCotizacion
                    ? `${n} quedará sin efecto.`
                    : `${n} quedará sin efecto y se liberará el stock reservado.`,
            };
    }
});

const abrirAccion = (a: Accion) => {
    motivo.value = '';
    errorMotivo.value = '';
    accion.value = a;
};

const confirmar = () => {
    const id = d.value.id;
    const C = CotizacionVentaController;
    const P = PedidoVentaController;
    const ruta = {
        enviar: () => C.enviar(id),
        aceptar: () => C.aceptar(id),
        rechazar: () => C.rechazar(id),
        convertir: () => C.convertir(id),
        duplicar: () => C.duplicar(id),
        aprobar: () => P.aprobar(id),
        anular: () => (esCotizacion ? C.anular(id) : P.anular(id)),
    }[accion.value!]();

    router.visit(ruta, {
        data: conMotivo.value ? { motivo: motivo.value } : {},
        preserveScroll: true,
        onStart: () => (procesando.value = true),
        onError: (e) => {
            errorMotivo.value = e.motivo ?? '';
            if (!e.motivo) accion.value = null;
        },
        onSuccess: () => (accion.value = null),
        onFinish: () => (procesando.value = false),
    });
};

const pdfAbierto = ref(false);
const pdfUrl = computed(() =>
    esCotizacion
        ? CotizacionVentaController.pdf(d.value.id).url
        : PedidoVentaController.pdf(d.value.id).url,
);

const unidades = (l: LineaDocumento) => Number(l.cantidad) * Number(l.factor);
const pendiente = (l: LineaDocumento) =>
    Math.max(0, Number(l.cantidad) - Number(l.cantidad_atendida));
</script>

<template>
    <Head :title="`${nombre} ${d.numero}`" />
    <div class="flex flex-1 flex-col gap-3 p-3 md:p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex items-start gap-2.5">
                <div
                    class="flex size-9 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                >
                    <component :is="icono" class="size-4" />
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <h1
                            class="font-mono text-base font-semibold tracking-tight"
                        >
                            {{ d.numero }}
                        </h1>
                        <Etiqueta :tono="estado.tono">{{
                            estado.label
                        }}</Etiqueta>
                    </div>
                    <p class="text-sm font-medium">
                        {{ d.cliente?.razon_social ?? 'Sin cliente' }}
                        <span class="font-normal text-muted-foreground"
                            >· {{ d.cliente?.tipo_documento }}
                            {{ d.cliente?.numero_documento }}</span
                        >
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ fecha(d.fecha) }} · válido hasta
                        {{ fecha(d.valido_hasta) }} · {{ d.almacen.nombre }} ·
                        {{ d.vendedor?.nombres ?? 'Sin vendedor' }} ·
                        {{ d.usuario?.name ?? '—' }}
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="permiso('anular') && anulable"
                    variant="ghost"
                    size="sm"
                    class="text-destructive"
                    @click="abrirAccion('anular')"
                >
                    <Ban /> Anular
                </Button>
                <Button
                    v-if="permiso('exportar')"
                    variant="outline"
                    size="sm"
                    @click="pdfAbierto = true"
                >
                    <Printer /> Imprimir
                </Button>
                <Button
                    v-if="esCotizacion && permiso('crear')"
                    variant="outline"
                    size="sm"
                    @click="abrirAccion('duplicar')"
                >
                    <Copy /> Duplicar
                </Button>
                <Button
                    v-if="permiso('editar') && editable"
                    variant="outline"
                    size="sm"
                    as-child
                >
                    <Link
                        :href="
                            esCotizacion
                                ? CotizacionVentaController.edit(d.id)
                                : PedidoVentaController.edit(d.id)
                        "
                        ><Pencil /> Editar</Link
                    >
                </Button>
                <template v-if="esCotizacion">
                    <Button
                        v-if="permiso('enviar') && d.estado === 'BORRADOR'"
                        size="sm"
                        @click="abrirAccion('enviar')"
                    >
                        <Send /> Marcar enviada
                    </Button>
                    <template
                        v-if="permiso('responder') && d.estado === 'ENVIADA'"
                    >
                        <Button
                            variant="outline"
                            size="sm"
                            @click="abrirAccion('rechazar')"
                        >
                            <X /> Rechazada
                        </Button>
                        <Button size="sm" @click="abrirAccion('aceptar')">
                            <Check /> Aceptada
                        </Button>
                    </template>
                    <Button
                        v-if="permiso('convertir') && d.estado === 'ACEPTADA'"
                        size="sm"
                        @click="abrirAccion('convertir')"
                    >
                        <FileOutput /> Convertir en pedido
                    </Button>
                </template>
                <template v-else>
                    <Button
                        v-if="permiso('aprobar') && d.estado === 'BORRADOR'"
                        size="sm"
                        @click="abrirAccion('aprobar')"
                    >
                        <Lock /> Aprobar y reservar
                    </Button>
                    <Button v-if="facturable" size="sm" as-child>
                        <Link
                            :href="
                                ComprobanteVentaController.create({
                                    query: { pedido: d.id },
                                })
                            "
                            ><Receipt /> Emitir comprobante</Link
                        >
                    </Button>
                </template>
            </div>
        </div>

        <TrazabilidadVenta
            v-if="d.estado !== 'BORRADOR' || d.trazabilidad.cotizacion"
            :traza="d.trazabilidad"
            :actual="{ tipo, id: d.id }"
        />

        <div
            v-if="d.motivo_rechazo || d.motivo_anulacion"
            class="rounded-md border border-destructive/30 bg-destructive/5 px-3 py-2 text-sm"
        >
            <strong>{{
                d.motivo_anulacion
                    ? 'Motivo de anulación:'
                    : 'Motivo del rechazo:'
            }}</strong>
            {{ d.motivo_anulacion ?? d.motivo_rechazo }}
        </div>

        <div class="grid items-start gap-3 xl:grid-cols-[1fr_300px]">
            <section
                class="overflow-hidden rounded-lg border bg-card shadow-xs"
            >
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[760px] text-sm">
                        <thead
                            class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="w-8 px-2 py-1.5 text-right">#</th>
                                <th class="px-2 py-1.5 text-left">Producto</th>
                                <th class="w-24 px-2 py-1.5 text-right">
                                    Cantidad
                                </th>
                                <th class="w-24 px-2 py-1.5 text-right">
                                    Precio
                                </th>
                                <th class="w-20 px-2 py-1.5 text-right">
                                    Dscto.
                                </th>
                                <th class="w-28 px-2 py-1.5 text-right">
                                    Total
                                </th>
                                <th class="w-44 px-2 py-1.5 text-left">
                                    {{
                                        esCotizacion ? 'Disponible' : 'Atención'
                                    }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(l, i) in d.detalles"
                                :key="l.id"
                                class="border-t align-top"
                            >
                                <td
                                    class="px-2 py-2 text-right text-xs text-muted-foreground"
                                >
                                    {{ i + 1 }}
                                </td>
                                <td class="px-2 py-2">
                                    <div class="font-medium">
                                        {{ l.producto?.nombre }}
                                        {{ l.producto?.concentracion }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        <span class="font-mono">{{
                                            l.producto?.codigo
                                        }}</span>
                                        ·
                                        {{
                                            l.producto?.laboratorio?.nombre ??
                                            'Sin laboratorio'
                                        }}
                                        · {{ l.presentacion?.nombre }}
                                    </div>
                                </td>
                                <td class="px-2 py-2 text-right tabular-nums">
                                    {{ cant(l.cantidad) }}
                                    <div
                                        v-if="Number(l.factor) !== 1"
                                        class="text-[11px] text-muted-foreground"
                                    >
                                        {{ cant(unidades(l)) }} u.
                                    </div>
                                </td>
                                <td class="px-2 py-2 text-right tabular-nums">
                                    {{ num(l.precio_unitario) }}
                                </td>
                                <td
                                    class="px-2 py-2 text-right text-muted-foreground tabular-nums"
                                >
                                    {{
                                        Number(l.descuento)
                                            ? num(l.descuento)
                                            : '—'
                                    }}
                                </td>
                                <td
                                    class="px-2 py-2 text-right font-medium tabular-nums"
                                >
                                    {{ num(l.total) }}
                                </td>
                                <td class="px-2 py-2 text-xs">
                                    <template v-if="esCotizacion">
                                        <span
                                            :class="
                                                l.disponible < unidades(l)
                                                    ? 'font-medium text-amber-600 dark:text-amber-400'
                                                    : 'text-muted-foreground'
                                            "
                                            >{{ cant(l.disponible) }} u.
                                            libres</span
                                        >
                                    </template>
                                    <template v-else>
                                        <div>
                                            Facturado
                                            {{ cant(l.cantidad_atendida) }} ·
                                            pendiente {{ cant(pendiente(l)) }}
                                        </div>
                                        <div
                                            v-if="conReserva"
                                            class="text-muted-foreground"
                                        >
                                            Reservado {{ cant(l.reservado) }} u.
                                        </div>
                                        <div
                                            v-for="r in l.reservas"
                                            :key="r.id"
                                            class="font-mono text-[11px] text-muted-foreground"
                                        >
                                            {{ r.lote?.numero_lote }} ·
                                            {{ cant(r.cantidad_unidades) }} u. ·
                                            vence
                                            {{
                                                fecha(r.lote?.fecha_vencimiento)
                                            }}
                                        </div>
                                    </template>
                                </td>
                            </tr>
                        </tbody>
                        <tfoot class="border-t bg-muted/30">
                            <tr>
                                <td
                                    colspan="5"
                                    class="px-3 pt-2 text-right text-muted-foreground"
                                >
                                    Valor de venta
                                </td>
                                <td class="px-2 pt-2 text-right tabular-nums">
                                    {{ simbolo }} {{ num(d.subtotal) }}
                                </td>
                                <td />
                            </tr>
                            <tr>
                                <td
                                    colspan="5"
                                    class="px-3 text-right text-muted-foreground"
                                >
                                    IGV
                                </td>
                                <td class="px-2 text-right tabular-nums">
                                    {{ simbolo }} {{ num(d.igv) }}
                                </td>
                                <td />
                            </tr>
                            <tr class="font-semibold">
                                <td colspan="5" class="px-3 pb-2 text-right">
                                    Total
                                </td>
                                <td class="px-2 pb-2 text-right tabular-nums">
                                    {{ simbolo }} {{ num(d.total) }}
                                </td>
                                <td />
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>

            <aside class="grid gap-3">
                <section
                    class="rounded-lg border bg-card p-4 text-xs shadow-xs"
                >
                    <h2 class="mb-2 text-sm font-semibold">Condiciones</h2>
                    <dl class="grid gap-1.5">
                        <div class="flex justify-between gap-2">
                            <dt class="text-muted-foreground">Condición</dt>
                            <dd>
                                {{
                                    d.condicion_pago === 'CREDITO'
                                        ? `Crédito ${d.dias_credito} días`
                                        : 'Contado'
                                }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-muted-foreground">Moneda</dt>
                            <dd>
                                {{ d.moneda?.codigo }}
                                <template v-if="Number(d.tipo_cambio) !== 1">
                                    · T.C. {{ num(d.tipo_cambio, 4) }}</template
                                >
                            </dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-muted-foreground">Lista</dt>
                            <dd>
                                {{ d.lista_precio?.nombre ?? 'Precio base' }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-muted-foreground">Entrega</dt>
                            <dd class="text-right">
                                {{
                                    d.direccion_entrega?.direccion ??
                                    d.cliente?.direccion_fiscal ??
                                    '—'
                                }}
                            </dd>
                        </div>
                        <div
                            v-if="d.enviado_at"
                            class="flex justify-between gap-2"
                        >
                            <dt class="text-muted-foreground">Enviada</dt>
                            <dd>{{ fechaHora(d.enviado_at) }}</dd>
                        </div>
                        <div
                            v-if="d.respondido_at"
                            class="flex justify-between gap-2"
                        >
                            <dt class="text-muted-foreground">Respuesta</dt>
                            <dd>{{ fechaHora(d.respondido_at) }}</dd>
                        </div>
                        <div
                            v-if="d.aprobado_at"
                            class="flex justify-between gap-2"
                        >
                            <dt class="text-muted-foreground">Aprobado</dt>
                            <dd>
                                {{ fechaHora(d.aprobado_at) }} ·
                                {{ d.aprobador?.name ?? '—' }}
                            </dd>
                        </div>
                    </dl>
                    <p
                        v-if="d.observacion"
                        class="mt-3 border-t pt-2 text-muted-foreground"
                    >
                        {{ d.observacion }}
                    </p>
                    <p
                        v-if="d.cliente?.bloqueado"
                        class="mt-2 font-medium text-destructive"
                    >
                        Cliente bloqueado para crédito.
                    </p>
                </section>
                <p
                    v-if="esCotizacion"
                    class="px-1 text-[11px] text-muted-foreground"
                >
                    La cotización no reserva stock. El disponible es el stock
                    liberado y vigente sin reservar en
                    {{ d.almacen.nombre }}.
                </p>
                <p v-else class="px-1 text-[11px] text-muted-foreground">
                    Condición {{ etiqueta(d.condicion_pago) }}. La reserva se
                    consume al facturar y se libera al anular o vencer el
                    pedido.
                </p>
            </aside>
        </div>
    </div>

    <VistaPreviaPdf
        v-model:abierto="pdfAbierto"
        :titulo="`${nombre} ${d.numero}`"
        :url="pdfUrl"
    />

    <ConfirmarAccion
        v-model:abierto="confirmando"
        :titulo="textos.titulo"
        :texto-confirmar="textos.boton"
        :destructivo="accion === 'anular' || accion === 'rechazar'"
        :procesando="procesando"
        @confirmar="confirmar"
    >
        {{ textos.mensaje }}
        <template v-if="conMotivo" #extra>
            <Campo label="Motivo" requerido :error="errorMotivo">
                <Input
                    v-model="motivo"
                    maxlength="255"
                    placeholder="Describa el motivo"
                    @keydown.enter.prevent="confirmar"
                />
            </Campo>
        </template>
    </ConfirmarAccion>
</template>
