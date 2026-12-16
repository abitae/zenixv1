<script setup lang="ts">
import { puedeActual, puede } from '@/lib/permisos';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Ban, PackageCheck, Printer, Receipt, ShoppingCart } from '@lucide/vue';
import { computed, ref } from 'vue';
import RecepcionController from '@/actions/App/Http/Controllers/Almacen/RecepcionController';
import { estadoRecepcion } from '@/components/almacen/recepciones';
import ComprobanteCompraController from '@/actions/App/Http/Controllers/Compras/ComprobanteCompraController';
import OrdenCompraController from '@/actions/App/Http/Controllers/Compras/OrdenCompraController';
import RequerimientoController from '@/actions/App/Http/Controllers/Compras/RequerimientoController';
import {
    ESTADOS_COMPROBANTE,
    ESTADOS_PAGO,
    TIPOS_COMPROBANTE,
} from '@/components/compras/comprobantes';
import { condicionPago, ESTADOS_OC } from '@/components/compras/requerimientos';
import type { OrdenCompraResumen } from '@/components/compras/requerimientos';
import Trazabilidad from '@/components/compras/Trazabilidad.vue';
import type { DatosTrazabilidad } from '@/components/compras/Trazabilidad.vue';
import { Campo, ConfirmarAccion, Etiqueta } from '@/components/maestros';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import VistaPreviaPdf from '@/components/VistaPreviaPdf.vue';
import { cant, fecha, num } from '@/lib/formato';

type Orden = {
    id: number;
    numero: string;
    fecha: string;
    fecha_entrega: string | null;
    condicion_pago: string | null;
    tipo_cambio: string;
    subtotal: string;
    igv: string;
    total: string;
    estado: OrdenCompraResumen['estado'];
    observacion: string | null;
    proveedor: {
        id: number;
        numero_documento: string;
        razon_social: string;
        email: string | null;
        telefono: string | null;
    };
    almacen: { id: number; codigo: string; nombre: string };
    moneda: { id: number; codigo: string; simbolo: string };
    usuario: { id: number; name: string } | null;
    aprobador: { id: number; name: string } | null;
    solicitud_cotizacion: { id: number; numero: string; estado: string } | null;
    detalles: {
        id: number;
        cantidad: string;
        cantidad_recibida: string;
        precio_unitario: string;
        descuento: string;
        subtotal: string;
        producto: {
            id: number;
            codigo: string;
            nombre: string;
            concentracion: string | null;
            laboratorio: { id: number; nombre: string } | null;
        };
        presentacion: { id: number; nombre: string; factor: string };
    }[];
    recepciones: {
        id: number;
        numero: string;
        fecha: string;
        guia_remision: string | null;
        estado: string;
        estado_facturacion: string;
        detalles_sum_cantidad: string | null;
        detalles_sum_cantidad_facturada: string | null;
        almacen: { id: number; nombre: string };
    }[];
    compras: {
        id: number;
        tipo_comprobante: string;
        serie: string;
        numero: string;
        fecha_emision: string;
        total: string;
        saldo: string;
        estado: string;
        estado_pago: string;
    }[];
};

const props = defineProps<{ orden: Orden; trazabilidad: DatosTrazabilidad }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Compras' },
            {
                title: 'Órdenes de compra',
                href: OrdenCompraController.index().url,
            },
            { title: 'Detalle' },
        ],
    },
});

const o = computed(() => props.orden);
const s = computed(() => o.value.moneda.simbolo);
const estado = computed(
    () => ESTADOS_OC[o.value.estado] ?? { label: o.value.estado, tono: 'gris' },
);
const pendienteDe = (d: Orden['detalles'][number]) =>
    Math.max(0, Number(d.cantidad) - Number(d.cantidad_recibida));
const facturacion = computed(() =>
    o.value.recepciones
        .filter((r) => r.estado === 'REGISTRADA')
        .reduce(
            (t, r) => ({
                recibida: t.recibida + Number(r.detalles_sum_cantidad),
                facturada:
                    t.facturada + Number(r.detalles_sum_cantidad_facturada),
            }),
            { recibida: 0, facturada: 0 },
        ),
);
const avance = computed(() => {
    const pedido = o.value.detalles.reduce((t, d) => t + Number(d.cantidad), 0);
    const recibido = o.value.detalles.reduce(
        (t, d) => t + Math.min(Number(d.cantidad_recibida), Number(d.cantidad)),
        0,
    );

    return pedido > 0 ? (recibido / pedido) * 100 : 0;
});
const porRecibir = computed(() =>
    ['APROBADA', 'PARCIAL'].includes(o.value.estado),
);
const comprasVigentes = computed(() =>
    o.value.compras.filter((c) => c.estado !== 'ANULADA'),
);
const anulable = computed(
    () =>
        o.value.estado !== 'ANULADA' &&
        !comprasVigentes.value.length &&
        o.value.detalles.every((d) => Number(d.cantidad_recibida) === 0),
);
const entregaVencida = computed(
    () =>
        porRecibir.value &&
        !!o.value.fecha_entrega &&
        o.value.fecha_entrega.slice(0, 10) <
            new Date().toISOString().slice(0, 10),
);

/** Hay mercadería recibida que todavía no se factura. */
const porFacturar = computed(() =>
    o.value.recepciones.some(
        (r) => r.estado !== 'ANULADA' && r.estado_facturacion !== 'FACTURADA',
    ),
);

const pdfAbierto = ref(false);

/* Anulación */
const confirmando = ref(false);
const formAnular = useForm({ motivo: '' });
const anular = () =>
    formAnular.submit(OrdenCompraController.anular(o.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            confirmando.value = false;
            formAnular.reset();
        },
    });
</script>

<template>
    <Head :title="`Orden de compra ${o.numero}`" />
    <div class="flex flex-1 flex-col gap-3 p-3 md:p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
                <div
                    class="flex size-8 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                >
                    <ShoppingCart class="size-4" />
                </div>
                <div>
                    <h1
                        class="flex items-center gap-2 text-base leading-tight font-semibold tracking-tight"
                    >
                        Orden de compra
                        <span class="font-mono">{{ o.numero }}</span>
                        <Etiqueta :tono="estado.tono">{{
                            estado.label
                        }}</Etiqueta>
                    </h1>
                    <p class="text-xs text-muted-foreground">
                        {{ o.proveedor.razon_social }} ·
                        <span class="font-mono">{{
                            o.proveedor.numero_documento
                        }}</span>
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Button
                    v-if="puedeActual('exportar')"
                    variant="outline"
                    size="sm"
                    @click="pdfAbierto = true"
                >
                    <Printer /> Imprimir
                </Button>
                <Button
                    v-if="puedeActual('anular') && o.estado !== 'ANULADA'"
                    variant="outline"
                    size="sm"
                    class="text-destructive hover:text-destructive"
                    :disabled="!anulable"
                    :title="
                        anulable
                            ? 'Anular orden de compra'
                            : 'Ya tiene mercadería recibida: anule primero sus recepciones y comprobantes'
                    "
                    @click="confirmando = true"
                >
                    <Ban /> Anular
                </Button>
                <Button
                    v-if="puede('compras.comprobantes.crear') && porFacturar"
                    :variant="porRecibir ? 'outline' : 'default'"
                    size="sm"
                    as-child
                >
                    <Link
                        :href="
                            ComprobanteCompraController.create({
                                query: { orden: o.id },
                            })
                        "
                    >
                        <Receipt /> Registrar comprobante
                    </Link>
                </Button>
                <Button
                    v-if="puede('almacen.recepciones.crear') && porRecibir"
                    size="sm"
                    as-child
                >
                    <Link
                        :href="
                            RecepcionController.create({
                                query: { orden: o.id },
                            })
                        "
                    >
                        <PackageCheck /> Recibir mercadería
                    </Link>
                </Button>
            </div>
        </div>

        <Trazabilidad
            :traza="trazabilidad"
            :actual="{ tipo: 'orden', id: o.id }"
        />

        <section
            class="grid gap-x-6 gap-y-3 rounded-lg border bg-card p-4 text-sm shadow-xs sm:grid-cols-2 lg:grid-cols-4"
        >
            <div>
                <p class="text-xs text-muted-foreground">Emisión</p>
                <p>{{ fecha(o.fecha) }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Entrega</p>
                <p :class="{ 'font-medium text-destructive': entregaVencida }">
                    {{ fecha(o.fecha_entrega) }}
                    <span v-if="entregaVencida" class="text-xs">(vencida)</span>
                </p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Condición de pago</p>
                <p>{{ condicionPago(o.condicion_pago) }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Lugar de entrega</p>
                <p>{{ o.almacen.codigo }} — {{ o.almacen.nombre }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Requerimiento</p>
                <Link
                    v-if="o.solicitud_cotizacion"
                    :href="
                        RequerimientoController.show(o.solicitud_cotizacion.id)
                    "
                    class="font-mono text-primary hover:underline"
                    >{{ o.solicitud_cotizacion.numero }}</Link
                >
                <p v-else>—</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Moneda</p>
                <p>
                    {{ o.moneda.codigo }}
                    <span
                        v-if="Number(o.tipo_cambio) !== 1"
                        class="text-muted-foreground"
                        >· T.C. {{ num(o.tipo_cambio, 4) }}</span
                    >
                </p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">
                    Elaborada / aprobada por
                </p>
                <p>
                    {{ o.usuario?.name ?? '—' }} /
                    {{ o.aprobador?.name ?? '—' }}
                </p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Recepción</p>
                <div class="flex items-center gap-2">
                    <div
                        class="h-1.5 flex-1 overflow-hidden rounded-full bg-muted"
                    >
                        <div
                            class="h-full rounded-full"
                            :class="
                                avance >= 100 ? 'bg-emerald-500' : 'bg-primary'
                            "
                            :style="{ width: `${avance}%` }"
                        />
                    </div>
                    <span class="text-xs tabular-nums"
                        >{{ Math.round(avance) }}%</span
                    >
                </div>
            </div>
            <div v-if="facturacion.recibida > 0">
                <p class="text-xs text-muted-foreground">
                    Facturación de lo recibido
                </p>
                <progress
                    class="h-2 w-full accent-primary"
                    aria-label="Facturación de lo recibido"
                    :max="facturacion.recibida"
                    :value="facturacion.facturada"
                />
                <p class="text-xs tabular-nums">
                    {{ cant(facturacion.facturada) }} de
                    {{ cant(facturacion.recibida) }} presentaciones ·
                    {{ cant(facturacion.recibida - facturacion.facturada) }} por
                    facturar
                </p>
            </div>
            <div v-if="o.observacion" class="sm:col-span-2 lg:col-span-4">
                <p class="text-xs text-muted-foreground">Observación</p>
                <p>{{ o.observacion }}</p>
            </div>
        </section>

        <section class="overflow-x-auto rounded-lg border bg-card shadow-xs">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                >
                    <tr>
                        <th class="px-3 py-2 text-left">Producto</th>
                        <th class="px-3 py-2 text-right">Pedido</th>
                        <th class="px-3 py-2 text-right">Recibido</th>
                        <th class="px-3 py-2 text-right">Pendiente</th>
                        <th class="px-3 py-2 text-right">P. unit.</th>
                        <th class="px-3 py-2 text-right">Dscto.</th>
                        <th class="px-3 py-2 text-right">Importe</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="d in o.detalles"
                        :key="d.id"
                        class="border-t hover:bg-muted/30"
                    >
                        <td class="px-3 py-2">
                            <div class="font-medium">
                                {{ d.producto.nombre }}
                                <span
                                    v-if="d.producto.concentracion"
                                    class="font-normal text-muted-foreground"
                                    >{{ d.producto.concentracion }}</span
                                >
                                <Etiqueta
                                    v-if="Number(d.precio_unitario) === 0"
                                    tono="violeta"
                                    class="ml-1"
                                    >Bonificación</Etiqueta
                                >
                            </div>
                            <p class="text-[11px] text-muted-foreground">
                                <span class="font-mono">{{
                                    d.producto.codigo
                                }}</span>
                                · {{ d.presentacion.nombre }}
                                <template v-if="d.producto.laboratorio">
                                    ·
                                    {{
                                        d.producto.laboratorio.nombre
                                    }}</template
                                >
                            </p>
                        </td>
                        <td class="px-3 py-2 text-right tabular-nums">
                            {{ cant(d.cantidad) }}
                        </td>
                        <td class="px-3 py-2 text-right tabular-nums">
                            {{ cant(d.cantidad_recibida) }}
                        </td>
                        <td
                            class="px-3 py-2 text-right font-medium tabular-nums"
                            :class="
                                pendienteDe(d) > 0 && o.estado !== 'ANULADA'
                                    ? 'text-amber-600 dark:text-amber-400'
                                    : 'text-muted-foreground'
                            "
                        >
                            {{
                                pendienteDe(d) > 0 ? cant(pendienteDe(d)) : '—'
                            }}
                        </td>
                        <td class="px-3 py-2 text-right tabular-nums">
                            {{ num(d.precio_unitario, 4) }}
                        </td>
                        <td class="px-3 py-2 text-right tabular-nums">
                            {{ Number(d.descuento) ? num(d.descuento) : '—' }}
                        </td>
                        <td
                            class="px-3 py-2 text-right font-medium tabular-nums"
                        >
                            {{ num(d.subtotal) }}
                        </td>
                    </tr>
                </tbody>
                <tfoot class="border-t bg-muted/30">
                    <tr>
                        <td
                            colspan="6"
                            class="px-3 pt-2 text-right text-muted-foreground"
                        >
                            Subtotal
                        </td>
                        <td class="px-3 pt-2 text-right tabular-nums">
                            {{ s }} {{ num(o.subtotal) }}
                        </td>
                    </tr>
                    <tr>
                        <td
                            colspan="6"
                            class="px-3 text-right text-muted-foreground"
                        >
                            IGV
                        </td>
                        <td class="px-3 text-right tabular-nums">
                            {{ s }} {{ num(o.igv) }}
                        </td>
                    </tr>
                    <tr class="font-semibold">
                        <td colspan="6" class="px-3 pb-2 text-right">Total</td>
                        <td class="px-3 pb-2 text-right tabular-nums">
                            {{ s }} {{ num(o.total) }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </section>

        <section class="rounded-lg border bg-card shadow-xs">
            <header class="border-b px-4 py-2.5">
                <h2 class="text-sm font-semibold">
                    Recepciones en almacén
                    <span class="font-normal text-muted-foreground"
                        >({{ o.recepciones.length }})</span
                    >
                </h2>
            </header>
            <table v-if="o.recepciones.length" class="w-full text-sm">
                <tbody>
                    <tr
                        v-for="r in o.recepciones"
                        :key="r.id"
                        class="border-t first:border-t-0 hover:bg-muted/30"
                        :class="{ 'opacity-60': r.estado === 'ANULADA' }"
                    >
                        <td class="px-4 py-2">
                            <Link
                                :href="RecepcionController.show(r.id)"
                                class="font-mono text-xs font-medium text-primary hover:underline"
                                >{{ r.numero }}</Link
                            >
                            <span
                                v-if="r.guia_remision"
                                class="ml-2 text-xs text-muted-foreground"
                                >Guía {{ r.guia_remision }}</span
                            >
                        </td>
                        <td class="px-4 py-2 text-xs">{{ fecha(r.fecha) }}</td>
                        <td class="px-4 py-2 text-xs">
                            {{ r.almacen.nombre }}
                        </td>
                        <td class="px-4 py-2 text-right">
                            <Etiqueta :tono="estadoRecepcion(r).tono">{{
                                estadoRecepcion(r).label
                            }}</Etiqueta>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p
                v-else
                class="px-4 py-6 text-center text-sm text-muted-foreground"
            >
                Aún no se recibió mercadería de esta orden.
            </p>
        </section>

        <section class="rounded-lg border bg-card shadow-xs">
            <header class="border-b px-4 py-2.5">
                <h2 class="text-sm font-semibold">
                    Comprobantes de compra
                    <span class="font-normal text-muted-foreground"
                        >({{ o.compras.length }})</span
                    >
                </h2>
            </header>
            <table v-if="o.compras.length" class="w-full text-sm">
                <tbody>
                    <tr
                        v-for="c in o.compras"
                        :key="c.id"
                        class="border-t first:border-t-0 hover:bg-muted/30"
                        :class="{ 'opacity-60': c.estado === 'ANULADA' }"
                    >
                        <td class="px-4 py-2">
                            <Link
                                :href="ComprobanteCompraController.show(c.id)"
                                class="font-mono text-xs font-medium text-primary hover:underline"
                                >{{ c.serie }}-{{ c.numero }}</Link
                            >
                            <span class="ml-2 text-xs text-muted-foreground">{{
                                TIPOS_COMPROBANTE[c.tipo_comprobante] ??
                                c.tipo_comprobante
                            }}</span>
                        </td>
                        <td class="px-4 py-2 text-xs">
                            {{ fecha(c.fecha_emision) }}
                        </td>
                        <td
                            class="px-4 py-2 text-right font-medium tabular-nums"
                        >
                            {{ s }} {{ num(c.total) }}
                        </td>
                        <td class="px-4 py-2 text-right">
                            <Etiqueta
                                v-if="c.estado === 'ANULADA'"
                                :tono="ESTADOS_COMPROBANTE.ANULADA.tono"
                                >{{
                                    ESTADOS_COMPROBANTE.ANULADA.label
                                }}</Etiqueta
                            >
                            <Etiqueta
                                v-else
                                :tono="
                                    ESTADOS_PAGO[c.estado_pago]?.tono ?? 'gris'
                                "
                                >{{
                                    ESTADOS_PAGO[c.estado_pago]?.label ??
                                    c.estado_pago
                                }}</Etiqueta
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
            <p
                v-else
                class="px-4 py-6 text-center text-sm text-muted-foreground"
            >
                Aún no se registraron comprobantes de esta orden.
            </p>
        </section>
    </div>

    <VistaPreviaPdf
        v-model:abierto="pdfAbierto"
        :titulo="`Orden de compra ${o.numero}`"
        :url="OrdenCompraController.pdf(o.id).url"
    />

    <ConfirmarAccion
        v-model:abierto="confirmando"
        titulo="Anular orden de compra"
        texto-confirmar="Anular orden"
        destructivo
        :procesando="formAnular.processing"
        @confirmar="anular"
    >
        La orden {{ o.numero }} quedará anulada y no se podrá recibir mercadería
        con ella.
        <template v-if="o.solicitud_cotizacion">
            Si es la única orden vigente del requerimiento
            {{ o.solicitud_cotizacion.numero }}, podrás volver a generarla.
        </template>
        <template #extra>
            <Campo label="Motivo" :error="formAnular.errors.motivo">
                <Input
                    v-model="formAnular.motivo"
                    maxlength="150"
                    placeholder="Opcional. Ej.: el proveedor no tiene stock"
                />
            </Campo>
        </template>
    </ConfirmarAccion>
</template>
