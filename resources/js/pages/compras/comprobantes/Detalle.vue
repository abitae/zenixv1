<script setup lang="ts">
import { puedeActual, puede } from '@/lib/permisos';
import { Head, Link, router } from '@inertiajs/vue3';
import { Ban, Printer, Receipt } from '@lucide/vue';
import { computed, ref } from 'vue';
import ComprobanteCompraController from '@/actions/App/Http/Controllers/Compras/ComprobanteCompraController';
import CuentaPagarController from '@/actions/App/Http/Controllers/Compras/CuentaPagarController';
import OrdenCompraController from '@/actions/App/Http/Controllers/Compras/OrdenCompraController';
import {
    ESTADOS_COMPROBANTE,
    ESTADOS_PAGO,
    TIPOS_COMPROBANTE,
} from '@/components/compras/comprobantes';
import type { PagoAplicado } from '@/components/compras/comprobantes';
import Trazabilidad from '@/components/compras/Trazabilidad.vue';
import type { DatosTrazabilidad } from '@/components/compras/Trazabilidad.vue';
import { ConfirmarAccion, Etiqueta } from '@/components/maestros';
import VistaPreviaPdf from '@/components/VistaPreviaPdf.vue';
import { Button } from '@/components/ui/button';
import { cant, fecha, num } from '@/lib/formato';

type Comprobante = {
    id: number;
    tipo_comprobante: string;
    serie: string;
    numero: string;
    fecha_emision: string;
    fecha_vencimiento_pago: string | null;
    tipo_cambio: string;
    subtotal: string;
    igv: string;
    total: string;
    saldo: string;
    estado: string;
    estado_pago: string;
    observacion: string | null;
    proveedor: { id: number; numero_documento: string; razon_social: string };
    almacen: { id: number; codigo: string; nombre: string };
    moneda: { id: number; codigo: string; simbolo: string };
    orden_compra: { id: number; numero: string } | null;
    usuario: { id: number; name: string } | null;
    detalles: {
        id: number;
        numero_lote: string | null;
        fecha_vencimiento: string | null;
        cantidad: string;
        bonificacion: string;
        cantidad_unidades: string;
        precio_unitario: string;
        descuento: string;
        costo_unitario: string;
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
    pagos_aplicados: PagoAplicado[];
};

const props = defineProps<{
    comprobante: Comprobante;
    trazabilidad: DatosTrazabilidad;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Compras' },
            {
                title: 'Comprobantes de compra',
                href: ComprobanteCompraController.index().url,
            },
            { title: 'Comprobante' },
        ],
    },
});

const c = computed(() => props.comprobante);
const codigo = computed(() => `${c.value.serie}-${c.value.numero}`);
const s = computed(() => c.value.moneda.simbolo);
const pagosVigentes = computed(() =>
    c.value.pagos_aplicados.filter((p) => p.pago.estado !== 'ANULADO'),
);
const anulable = computed(
    () => c.value.estado !== 'ANULADA' && pagosVigentes.value.length === 0,
);

/* Constancia del pago en PDF */
const pdf = ref<{ numero: string; url: string } | null>(null);
const pdfAbierto = ref(false);
const verConstancia = (p: PagoAplicado) => {
    pdf.value = {
        numero: p.pago.numero,
        url: CuentaPagarController.pagoPdf(p.pago.id).url,
    };
    pdfAbierto.value = true;
};

const confirmando = ref(false);
const procesando = ref(false);
const anular = () =>
    router.post(
        ComprobanteCompraController.anular(c.value.id).url,
        {},
        {
            preserveScroll: true,
            onStart: () => (procesando.value = true),
            onFinish: () => {
                procesando.value = false;
                confirmando.value = false;
            },
        },
    );
</script>

<template>
    <Head :title="`Comprobante ${codigo}`" />
    <div class="flex flex-1 flex-col gap-3 p-3 md:p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
                <div
                    class="flex size-8 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                >
                    <Receipt class="size-4" />
                </div>
                <div>
                    <h1
                        class="flex items-center gap-2 text-base leading-tight font-semibold tracking-tight"
                    >
                        {{
                            TIPOS_COMPROBANTE[c.tipo_comprobante] ??
                            c.tipo_comprobante
                        }}
                        <span class="font-mono">{{ codigo }}</span>
                        <Etiqueta
                            :tono="
                                ESTADOS_COMPROBANTE[c.estado]?.tono ?? 'gris'
                            "
                            >{{
                                ESTADOS_COMPROBANTE[c.estado]?.label ?? c.estado
                            }}</Etiqueta
                        >
                        <Etiqueta
                            v-if="c.estado !== 'ANULADA'"
                            :tono="ESTADOS_PAGO[c.estado_pago]?.tono ?? 'gris'"
                            >{{
                                ESTADOS_PAGO[c.estado_pago]?.label ??
                                c.estado_pago
                            }}</Etiqueta
                        >
                    </h1>
                    <p class="text-xs text-muted-foreground">
                        {{ c.proveedor.razon_social }} ·
                        <span class="font-mono">{{
                            c.proveedor.numero_documento
                        }}</span>
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <Button
                    v-if="
                        puede('compras.cuentas_pagar.ver') &&
                        c.estado !== 'ANULADA' &&
                        Number(c.saldo) > 0
                    "
                    variant="outline"
                    size="sm"
                    as-child
                >
                    <Link :href="CuentaPagarController.index()"
                        >Ir a cuentas por pagar</Link
                    >
                </Button>
                <Button
                    v-if="puedeActual('anular') && c.estado !== 'ANULADA'"
                    variant="outline"
                    size="sm"
                    class="text-destructive hover:text-destructive"
                    :disabled="!anulable"
                    :title="
                        anulable
                            ? 'Anular comprobante'
                            : 'Tiene pagos registrados: anúlelos primero'
                    "
                    @click="confirmando = true"
                >
                    <Ban /> Anular
                </Button>
            </div>
        </div>

        <Trazabilidad
            :traza="trazabilidad"
            :actual="{ tipo: 'comprobante', id: c.id }"
        />

        <section
            class="grid gap-x-6 gap-y-3 rounded-lg border bg-card p-4 text-sm shadow-xs sm:grid-cols-2 lg:grid-cols-4"
        >
            <div>
                <p class="text-xs text-muted-foreground">Emisión</p>
                <p>{{ fecha(c.fecha_emision) }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">
                    Vencimiento del pago
                </p>
                <p>{{ fecha(c.fecha_vencimiento_pago) }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Almacén de ingreso</p>
                <p>{{ c.almacen.codigo }} — {{ c.almacen.nombre }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Orden de compra</p>
                <Link
                    v-if="c.orden_compra"
                    :href="OrdenCompraController.show(c.orden_compra.id)"
                    class="font-mono text-primary hover:underline"
                    >{{ c.orden_compra.numero }}</Link
                >
                <p v-else>—</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Moneda</p>
                <p>
                    {{ c.moneda.codigo }}
                    <span
                        v-if="Number(c.tipo_cambio) !== 1"
                        class="text-muted-foreground"
                        >· T.C. {{ num(c.tipo_cambio, 4) }}</span
                    >
                </p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Registrado por</p>
                <p>{{ c.usuario?.name ?? '—' }}</p>
            </div>
            <div class="sm:col-span-2">
                <p class="text-xs text-muted-foreground">Observación</p>
                <p>{{ c.observacion || '—' }}</p>
            </div>
        </section>

        <section class="overflow-x-auto rounded-lg border bg-card shadow-xs">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                >
                    <tr>
                        <th class="px-3 py-2 text-left">Producto</th>
                        <th class="px-3 py-2 text-left">Lote / vence</th>
                        <th class="px-3 py-2 text-right">Cantidad</th>
                        <th class="px-3 py-2 text-right">Bonif.</th>
                        <th class="px-3 py-2 text-right">Unidades</th>
                        <th class="px-3 py-2 text-right">P. unit.</th>
                        <th class="px-3 py-2 text-right">Dscto.</th>
                        <th class="px-3 py-2 text-right">Importe</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="d in c.detalles"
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
                            </div>
                            <p class="text-[11px] text-muted-foreground">
                                <span class="font-mono">{{
                                    d.producto.codigo
                                }}</span>
                                · {{ d.presentacion.nombre }} (×{{
                                    cant(d.presentacion.factor)
                                }})
                                <template v-if="d.producto.laboratorio">
                                    ·
                                    {{
                                        d.producto.laboratorio.nombre
                                    }}</template
                                >
                            </p>
                        </td>
                        <td class="px-3 py-2 text-xs">
                            <div class="font-mono">
                                {{ d.numero_lote ?? '—' }}
                            </div>
                            <div class="text-muted-foreground">
                                {{ fecha(d.fecha_vencimiento) }}
                            </div>
                        </td>
                        <td class="px-3 py-2 text-right tabular-nums">
                            {{ cant(d.cantidad) }}
                        </td>
                        <td class="px-3 py-2 text-right tabular-nums">
                            {{
                                Number(d.bonificacion)
                                    ? cant(d.bonificacion)
                                    : '—'
                            }}
                        </td>
                        <td
                            class="px-3 py-2 text-right text-muted-foreground tabular-nums"
                        >
                            {{ cant(d.cantidad_unidades) }}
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
                            colspan="7"
                            class="px-3 pt-2 text-right text-muted-foreground"
                        >
                            Subtotal
                        </td>
                        <td class="px-3 pt-2 text-right tabular-nums">
                            {{ s }} {{ num(c.subtotal) }}
                        </td>
                    </tr>
                    <tr>
                        <td
                            colspan="7"
                            class="px-3 text-right text-muted-foreground"
                        >
                            IGV
                        </td>
                        <td class="px-3 text-right tabular-nums">
                            {{ s }} {{ num(c.igv) }}
                        </td>
                    </tr>
                    <tr class="font-semibold">
                        <td colspan="7" class="px-3 text-right">Total</td>
                        <td class="px-3 text-right tabular-nums">
                            {{ s }} {{ num(c.total) }}
                        </td>
                    </tr>
                    <tr v-if="c.estado !== 'ANULADA'">
                        <td
                            colspan="7"
                            class="px-3 pb-2 text-right text-muted-foreground"
                        >
                            Saldo por pagar
                        </td>
                        <td
                            class="px-3 pb-2 text-right font-semibold tabular-nums"
                            :class="{ 'text-destructive': Number(c.saldo) > 0 }"
                        >
                            {{ s }} {{ num(c.saldo) }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </section>

        <section
            v-if="c.pagos_aplicados.length"
            class="rounded-lg border bg-card shadow-xs"
        >
            <header class="border-b px-4 py-2.5">
                <h2 class="text-sm font-semibold">Pagos</h2>
            </header>
            <table class="w-full text-sm">
                <tbody>
                    <tr
                        v-for="p in c.pagos_aplicados"
                        :key="p.id"
                        class="border-t first:border-t-0"
                        :class="{
                            'line-through opacity-60':
                                p.pago.estado === 'ANULADO',
                        }"
                    >
                        <td class="px-4 py-2 font-mono text-xs">
                            {{ p.pago.numero }}
                        </td>
                        <td class="px-4 py-2">{{ fecha(p.pago.fecha) }}</td>
                        <td class="px-4 py-2">
                            {{ p.pago.metodo_pago?.nombre ?? '—' }}
                            <span
                                v-if="p.pago.referencia"
                                class="text-xs text-muted-foreground"
                                >· {{ p.pago.referencia }}</span
                            >
                        </td>
                        <td
                            class="px-4 py-2 text-right font-medium tabular-nums"
                        >
                            {{ s }} {{ num(p.monto) }}
                        </td>
                        <td class="w-10 px-2 py-1 text-right">
                            <button
                                v-if="puede('compras.cuentas_pagar.exportar')"
                                type="button"
                                class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                                title="Ver constancia"
                                :aria-label="`Ver constancia del pago ${p.pago.numero}`"
                                @click="verConstancia(p)"
                            >
                                <Printer class="size-3.5" />
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>

    <ConfirmarAccion
        v-model:abierto="confirmando"
        titulo="Anular comprobante"
        texto-confirmar="Anular"
        destructivo
        :procesando="procesando"
        @confirmar="anular"
    >
        Se retirará del almacén la mercadería ingresada con {{ codigo }}, se
        devolverán las cantidades a la orden de compra y se eliminará la deuda.
        Esta acción no se puede deshacer.
    </ConfirmarAccion>

    <VistaPreviaPdf
        v-model:abierto="pdfAbierto"
        :titulo="`Constancia de pago ${pdf?.numero ?? ''}`"
        :url="pdf?.url ?? null"
    />
</template>
