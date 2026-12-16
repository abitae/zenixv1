<script setup lang="ts">
import { puede } from '@/lib/permisos';
import { Head, Link, router } from '@inertiajs/vue3';
import { Ban, Banknote, FileMinus, Printer, Receipt } from '@lucide/vue';
import { computed, ref } from 'vue';
import ComprobanteVentaController from '@/actions/App/Http/Controllers/Ventas/ComprobanteVentaController';
import NotaCreditoController from '@/actions/App/Http/Controllers/Ventas/NotaCreditoController';
import PedidoVentaController from '@/actions/App/Http/Controllers/Ventas/PedidoVentaController';
import { Campo, ConfirmarAccion, Etiqueta } from '@/components/maestros';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import DialogoCobro from '@/components/ventas/DialogoCobro.vue';
import type { CobroAplicado } from '@/components/ventas/DialogoCobro.vue';
import TrazabilidadVenta from '@/components/ventas/TrazabilidadVenta.vue';
import {
    TIPOS_COMPROBANTE,
    estadoComprobante,
} from '@/components/ventas/ventas';
import type { DatosTrazabilidadVenta } from '@/components/ventas/ventas';
import VistaPreviaPdf from '@/components/VistaPreviaPdf.vue';
import { cant, fecha, fechaHora, num } from '@/lib/formato';

type Linea = {
    id: number;
    cantidad: string;
    cantidad_unidades: string;
    precio_unitario: string;
    descuento: string;
    subtotal: string;
    total: string;
    costo_unitario: string;
    producto: {
        codigo: string;
        nombre: string;
        laboratorio: { nombre: string } | null;
    } | null;
    presentacion: { nombre: string } | null;
    lote: { numero_lote: string; fecha_vencimiento: string } | null;
};

type Comprobante = {
    id: number;
    numero_completo: string;
    tipo_comprobante: string;
    fecha_emision: string;
    fecha_vencimiento: string | null;
    condicion_pago: string;
    estado: string;
    estado_pago: string;
    tipo_cambio: string;
    op_gravada: string;
    op_exonerada: string;
    op_inafecta: string;
    igv: string;
    total: string;
    saldo: string;
    costo_total: string;
    utilidad: number;
    observacion: string | null;
    motivo: string | null;
    cliente: {
        id: number;
        tipo_documento: string;
        numero_documento: string;
        razon_social: string;
        direccion_fiscal: string | null;
    } | null;
    direccion_entrega: { nombre: string; direccion: string } | null;
    vendedor: { codigo: string; nombres: string } | null;
    almacen: { codigo: string; nombre: string };
    moneda: { id: number; codigo: string; simbolo: string } | null;
    usuario: { name: string } | null;
    pedido: { id: number; numero: string; estado: string } | null;
    referencia: {
        id: number;
        numero_completo: string;
        total: string;
        saldo: string;
    } | null;
    detalles: Linea[];
    cobros_aplicados: CobroAplicado[];
    notas_credito: {
        id: number;
        numero_completo: string;
        motivo_nota: string;
        total: string;
        estado: string;
        fecha_emision: string;
    }[];
};

type Comision = {
    id: number;
    venta_detalle_id: number | null;
    cobro_aplicacion_id: number | null;
    base_calculo: string;
    porcentaje: string;
    monto: string;
    estado: string;
    vendedor: { nombres: string } | null;
};

const props = defineProps<{
    comprobante: Comprobante;
    comisiones: Comision[] | null;
    trazabilidad: DatosTrazabilidadVenta;
    metodosPago?: {
        id: number;
        nombre: string;
        requiere_referencia: boolean;
    }[];
}>();

const v = computed(() => props.comprobante);
const esNota = computed(() => v.value.tipo_comprobante === 'NOTA_CREDITO');

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Ventas' },
            {
                title: 'Comprobantes',
                href: ComprobanteVentaController.index().url,
            },
            { title: 'Detalle' },
        ],
    },
});

const estado = computed(() => estadoComprobante(v.value));
const simbolo = computed(() => v.value.moneda?.simbolo ?? '');
const vigente = computed(() => v.value.estado === 'EMITIDA');
const pantalla = computed(() =>
    esNota.value ? 'ventas.notas_credito' : 'ventas.comprobantes',
);
const cobrosVigentes = computed(() =>
    v.value.cobros_aplicados.filter((c) => c.cobro.estado !== 'ANULADO'),
);
const notasVigentes = computed(() =>
    v.value.notas_credito.filter((n) => n.estado === 'EMITIDA'),
);
const anulable = computed(
    () =>
        vigente.value &&
        puede(`${pantalla.value}.anular`) &&
        !cobrosVigentes.value.length &&
        !notasVigentes.value.length,
);

/* Anulación con motivo */
const anulando = ref(false);
const motivo = ref('');
const errorMotivo = ref('');
const procesando = ref(false);
const anular = () => {
    router.post(
        esNota.value
            ? NotaCreditoController.anular(v.value.id).url
            : ComprobanteVentaController.anular(v.value.id).url,
        { motivo: motivo.value },
        {
            preserveScroll: true,
            onStart: () => (procesando.value = true),
            onError: (e) => {
                errorMotivo.value = e.motivo ?? '';
                if (!e.motivo) anulando.value = false;
            },
            onSuccess: () => (anulando.value = false),
            onFinish: () => (procesando.value = false),
        },
    );
};
const pedirAnulacion = () => {
    motivo.value = '';
    errorMotivo.value = '';
    anulando.value = true;
};

const pdfAbierto = ref(false);
const pdfUrl = computed(() =>
    esNota.value
        ? NotaCreditoController.pdf(v.value.id).url
        : ComprobanteVentaController.pdf(v.value.id).url,
);

const cobroAbierto = ref(false);
</script>

<template>
    <Head
        :title="`${TIPOS_COMPROBANTE[v.tipo_comprobante]} ${v.numero_completo}`"
    />
    <div class="flex flex-1 flex-col gap-3 p-3 md:p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex items-start gap-2.5">
                <div
                    class="flex size-9 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                >
                    <FileMinus v-if="esNota" class="size-4" />
                    <Receipt v-else class="size-4" />
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <h1
                            class="font-mono text-base font-semibold tracking-tight"
                        >
                            {{ v.numero_completo }}
                        </h1>
                        <span class="text-sm text-muted-foreground">{{
                            TIPOS_COMPROBANTE[v.tipo_comprobante]
                        }}</span>
                        <Etiqueta :tono="estado.tono">{{
                            estado.label
                        }}</Etiqueta>
                    </div>
                    <p class="text-sm font-medium">
                        {{ v.cliente?.razon_social }}
                        <span class="font-normal text-muted-foreground"
                            >· {{ v.cliente?.tipo_documento }}
                            {{ v.cliente?.numero_documento }}</span
                        >
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ fechaHora(v.fecha_emision) }} ·
                        {{ v.almacen.nombre }} ·
                        {{ v.vendedor?.nombres ?? 'Sin vendedor' }} ·
                        {{ v.usuario?.name ?? '—' }}
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="anulable"
                    variant="ghost"
                    size="sm"
                    class="text-destructive"
                    @click="pedirAnulacion"
                >
                    <Ban /> Anular
                </Button>
                <Button
                    v-if="puede(`${pantalla}.exportar`)"
                    variant="outline"
                    size="sm"
                    @click="pdfAbierto = true"
                >
                    <Printer /> Imprimir
                </Button>
                <Button
                    v-if="
                        !esNota &&
                        vigente &&
                        puede('ventas.notas_credito.crear')
                    "
                    variant="outline"
                    size="sm"
                    as-child
                >
                    <Link
                        :href="
                            NotaCreditoController.create({
                                query: { venta: v.id },
                            })
                        "
                        ><FileMinus /> Nota de crédito</Link
                    >
                </Button>
                <Button
                    v-if="
                        !esNota &&
                        vigente &&
                        metodosPago &&
                        (Number(v.saldo) > 0 || v.cobros_aplicados.length) &&
                        puede('ventas.cuentas_cobrar.ver')
                    "
                    size="sm"
                    @click="cobroAbierto = true"
                >
                    <Banknote />
                    {{ Number(v.saldo) > 0 ? 'Cobrar' : 'Ver cobros' }}
                </Button>
            </div>
        </div>

        <TrazabilidadVenta
            :traza="trazabilidad"
            :actual="{ tipo: esNota ? 'nota' : 'comprobante', id: v.id }"
        />

        <div
            v-if="esNota"
            class="rounded-md border bg-muted/30 px-3 py-2 text-sm"
        >
            Modifica
            <Link
                v-if="v.referencia"
                :href="ComprobanteVentaController.show(v.referencia.id)"
                class="font-mono font-medium hover:underline"
                >{{ v.referencia.numero_completo }}</Link
            >
            · Motivo <strong>{{ v.motivo }}</strong>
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
                                <th class="px-2 py-1.5 text-left">Producto</th>
                                <th class="w-36 px-2 py-1.5 text-left">Lote</th>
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
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="l in v.detalles"
                                :key="l.id"
                                class="border-t align-top"
                            >
                                <td class="px-2 py-2">
                                    <div class="font-medium">
                                        {{ l.producto?.nombre }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        <span class="font-mono">{{
                                            l.producto?.codigo
                                        }}</span>
                                        · {{ l.presentacion?.nombre }}
                                    </div>
                                </td>
                                <td class="px-2 py-2 font-mono text-xs">
                                    {{ l.lote?.numero_lote ?? '—' }}
                                    <div
                                        v-if="l.lote"
                                        class="text-[11px] text-muted-foreground"
                                    >
                                        vence
                                        {{ fecha(l.lote.fecha_vencimiento) }}
                                    </div>
                                </td>
                                <td class="px-2 py-2 text-right tabular-nums">
                                    {{
                                        Number(l.cantidad)
                                            ? cant(l.cantidad)
                                            : '—'
                                    }}
                                    <div
                                        v-if="Number(l.cantidad_unidades)"
                                        class="text-[11px] text-muted-foreground"
                                    >
                                        {{ cant(l.cantidad_unidades) }} u.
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
                            </tr>
                        </tbody>
                        <tfoot class="border-t bg-muted/30">
                            <tr
                                v-if="
                                    Number(v.op_exonerada) ||
                                    Number(v.op_inafecta)
                                "
                            >
                                <td
                                    colspan="5"
                                    class="px-3 pt-2 text-right text-muted-foreground"
                                >
                                    Op. exonerada / inafecta
                                </td>
                                <td class="px-2 pt-2 text-right tabular-nums">
                                    {{ simbolo }}
                                    {{
                                        num(
                                            Number(v.op_exonerada) +
                                                Number(v.op_inafecta),
                                        )
                                    }}
                                </td>
                            </tr>
                            <tr>
                                <td
                                    colspan="5"
                                    class="px-3 pt-2 text-right text-muted-foreground"
                                >
                                    Op. gravada
                                </td>
                                <td class="px-2 pt-2 text-right tabular-nums">
                                    {{ simbolo }} {{ num(v.op_gravada) }}
                                </td>
                            </tr>
                            <tr>
                                <td
                                    colspan="5"
                                    class="px-3 text-right text-muted-foreground"
                                >
                                    IGV
                                </td>
                                <td class="px-2 text-right tabular-nums">
                                    {{ simbolo }} {{ num(v.igv) }}
                                </td>
                            </tr>
                            <tr class="font-semibold">
                                <td colspan="5" class="px-3 pb-2 text-right">
                                    Total
                                </td>
                                <td class="px-2 pb-2 text-right tabular-nums">
                                    {{ simbolo }} {{ num(v.total) }}
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>

            <aside class="grid gap-3">
                <section
                    class="rounded-lg border bg-card p-4 text-xs shadow-xs"
                >
                    <h2 class="mb-2 text-sm font-semibold">
                        {{ esNota ? 'Nota' : 'Cobranza' }}
                    </h2>
                    <dl class="grid gap-1.5">
                        <div class="flex justify-between gap-2">
                            <dt class="text-muted-foreground">Condición</dt>
                            <dd>
                                {{
                                    v.condicion_pago === 'CREDITO'
                                        ? 'Crédito'
                                        : 'Contado'
                                }}
                                · {{ v.moneda?.codigo }}
                            </dd>
                        </div>
                        <div v-if="!esNota" class="flex justify-between gap-2">
                            <dt class="text-muted-foreground">Vence</dt>
                            <dd>{{ fecha(v.fecha_vencimiento) }}</dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-muted-foreground">
                                {{ esNota ? 'Por aplicar' : 'Saldo' }}
                            </dt>
                            <dd class="font-semibold tabular-nums">
                                {{ simbolo }} {{ num(v.saldo) }}
                            </dd>
                        </div>
                        <div v-if="v.pedido" class="flex justify-between gap-2">
                            <dt class="text-muted-foreground">Pedido</dt>
                            <dd>
                                <Link
                                    :href="
                                        PedidoVentaController.show(v.pedido.id)
                                    "
                                    class="font-mono hover:underline"
                                    >{{ v.pedido.numero }}</Link
                                >
                            </dd>
                        </div>
                        <div
                            v-if="puede('ventas.comisiones.ver')"
                            class="flex justify-between gap-2"
                        >
                            <dt class="text-muted-foreground">
                                Costo / utilidad
                            </dt>
                            <dd class="tabular-nums">
                                S/ {{ num(v.costo_total) }} /
                                {{ num(v.utilidad) }}
                            </dd>
                        </div>
                    </dl>
                    <p
                        v-if="v.observacion"
                        class="mt-3 border-t pt-2 whitespace-pre-line text-muted-foreground"
                    >
                        {{ v.observacion }}
                    </p>
                </section>

                <section
                    v-if="v.cobros_aplicados.length"
                    class="rounded-lg border bg-card p-4 text-xs shadow-xs"
                >
                    <h2 class="mb-2 text-sm font-semibold">Cobros</h2>
                    <div
                        v-for="c in v.cobros_aplicados"
                        :key="c.id"
                        class="flex justify-between gap-2 py-0.5"
                        :class="{
                            'text-muted-foreground line-through':
                                c.cobro.estado === 'ANULADO',
                        }"
                    >
                        <span
                            ><span class="font-mono">{{ c.cobro.numero }}</span>
                            · {{ fecha(c.cobro.fecha) }} ·
                            {{ c.cobro.metodo_pago?.nombre }}</span
                        >
                        <span class="tabular-nums">{{ num(c.monto) }}</span>
                    </div>
                </section>

                <section
                    v-if="v.notas_credito.length"
                    class="rounded-lg border bg-card p-4 text-xs shadow-xs"
                >
                    <h2 class="mb-2 text-sm font-semibold">Notas de crédito</h2>
                    <Link
                        v-for="n in v.notas_credito"
                        :key="n.id"
                        :href="NotaCreditoController.show(n.id)"
                        class="flex justify-between gap-2 py-0.5 hover:underline"
                        :class="{
                            'text-muted-foreground line-through':
                                n.estado === 'ANULADA',
                        }"
                    >
                        <span
                            ><span class="font-mono">{{
                                n.numero_completo
                            }}</span>
                            · {{ fecha(n.fecha_emision) }}</span
                        >
                        <span class="tabular-nums">{{ num(n.total) }}</span>
                    </Link>
                </section>

                <section
                    v-if="comisiones?.length"
                    class="rounded-lg border bg-card p-4 text-xs shadow-xs"
                >
                    <h2 class="mb-2 text-sm font-semibold">Comisiones</h2>
                    <div
                        v-for="c in comisiones"
                        :key="c.id"
                        class="flex justify-between gap-2 py-0.5"
                        :class="{
                            'text-muted-foreground line-through':
                                c.estado === 'ANULADA',
                        }"
                    >
                        <span
                            >{{ c.vendedor?.nombres }} ·
                            {{ num(c.porcentaje) }} % de
                            {{ num(c.base_calculo) }}
                            <span v-if="c.cobro_aplicacion_id"
                                >(cobro)</span
                            ></span
                        >
                        <span class="tabular-nums">{{ num(c.monto) }}</span>
                    </div>
                </section>
            </aside>
        </div>
    </div>

    <VistaPreviaPdf
        v-model:abierto="pdfAbierto"
        :titulo="v.numero_completo"
        :url="pdfUrl"
    />

    <DialogoCobro
        v-if="metodosPago"
        v-model:abierto="cobroAbierto"
        :cuenta="v"
        :metodos-pago="metodosPago"
    />

    <ConfirmarAccion
        v-model:abierto="anulando"
        :titulo="`¿Anular ${v.numero_completo}?`"
        texto-confirmar="Anular"
        destructivo
        :procesando="procesando"
        @confirmar="anular"
    >
        {{
            esNota
                ? 'Se retirará del stock lo devuelto y se repondrá el saldo del comprobante.'
                : 'Se devolverá el stock a los mismos lotes y al mismo costo; si viene de un pedido, se restituye la reserva.'
        }}
        <template #extra>
            <Campo label="Motivo" requerido :error="errorMotivo">
                <Input
                    v-model="motivo"
                    maxlength="200"
                    placeholder="Describa el motivo"
                    @keydown.enter.prevent="anular"
                />
            </Campo>
        </template>
    </ConfirmarAccion>
</template>
