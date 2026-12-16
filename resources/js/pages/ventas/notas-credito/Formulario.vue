<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { FileMinus, Save } from '@lucide/vue';
import { computed } from 'vue';
import ComprobanteVentaController from '@/actions/App/Http/Controllers/Ventas/ComprobanteVentaController';
import NotaCreditoController from '@/actions/App/Http/Controllers/Ventas/NotaCreditoController';
import EstadoDocumento from '@/components/compras/EstadoDocumento.vue';
import SelectorDocumento from '@/components/compras/SelectorDocumento.vue';
import { Campo, CampoSelect, ConfirmarAccion } from '@/components/maestros';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { hoy, TIPOS_COMPROBANTE } from '@/components/ventas/ventas';
import { useCambiosSinGuardar } from '@/composables/useCambiosSinGuardar';
import {
    avanzarLinea,
    useTecladoDocumento,
} from '@/composables/useTecladoDocumento';
import { cant, fecha, num } from '@/lib/formato';

type Linea = {
    id: number;
    producto: string | null;
    codigo: string | null;
    presentacion: string | null;
    lote: string | null;
    vence: string | null;
    cantidad: number;
    precio_unitario: number;
    descuento: number;
    total: number;
    devuelto: number;
    acreditado: number;
};

type Venta = {
    id: number;
    tipo_comprobante: string;
    numero_completo: string;
    fecha_emision: string;
    total: string;
    saldo: string;
    por_acreditar: number;
    cliente: { razon_social: string; numero_documento: string } | null;
    moneda: { codigo: string; simbolo: string } | null;
    detalles: Linea[];
};

const props = defineProps<{
    venta: Venta | null;
    motivos: { value: string; label: string }[];
    devolucion: string[];
    totales: string[];
    urlComprobantes: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Ventas' },
            {
                title: 'Notas de crédito',
                href: NotaCreditoController.index().url,
            },
            { title: 'Nueva' },
        ],
    },
});

const v = props.venta;
const simbolo = v?.moneda?.simbolo ?? '';

const form = useForm({
    venta_referencia_id: v?.id ?? null,
    motivo_nota: '07',
    fecha_emision: hoy(),
    observacion: '',
    items: (v?.detalles ?? []).map((d) => ({
        venta_detalle_id: d.id,
        cantidad: 0 as number | string,
        monto: 0 as number | string,
    })),
});

const elegirVenta = (id: number | null) => {
    if (id)
        router.get(NotaCreditoController.create({ query: { venta: id } }).url);
};

const esTotal = computed(() => props.totales.includes(form.motivo_nota));
const esDevolucion = computed(() =>
    props.devolucion.includes(form.motivo_nota),
);

const pendiente = (d: Linea) => Math.max(0, d.cantidad - d.devuelto);
const porAcreditar = (d: Linea) => Math.max(0, d.total - d.acreditado);
const importe = (i: number) => {
    const d = v!.detalles[i];
    if (esTotal.value) {
        const c = pendiente(d);

        return d.cantidad > 0
            ? Math.round((d.total / d.cantidad) * c * 100) / 100
            : 0;
    }
    if (esDevolucion.value) {
        const c = Number(form.items[i].cantidad || 0);

        return d.cantidad > 0
            ? Math.round((d.total / d.cantidad) * c * 100) / 100
            : 0;
    }

    return Number(form.items[i].monto || 0);
};
const total = computed(() =>
    v
        ? Math.round(form.items.reduce((t, _, i) => t + importe(i), 0) * 100) /
          100
        : 0,
);
const errores = computed(
    () => form.errors as Record<string, string | undefined>,
);

const guardar = () => {
    form.transform((d) => ({
        ...d,
        items: esTotal.value
            ? []
            : d.items.map((l) => ({
                  venta_detalle_id: l.venta_detalle_id,
                  ...(esDevolucion.value
                      ? { cantidad: l.cantidad }
                      : { monto: l.monto }),
              })),
    }));
    form.post(NotaCreditoController.store().url, { preserveScroll: true });
};

const salida = useCambiosSinGuardar(() => form.isDirty && !form.processing);
const teclaDocumento = useTecladoDocumento(() => form.errors);
</script>

<template>
    <Head title="Nueva nota de crédito" />
    <form
        ref="documento"
        class="compacto flex flex-1 flex-col gap-3 p-3 md:p-4"
        novalidate
        @keydown.capture="teclaDocumento"
        @submit.prevent="guardar"
    >
        <EstadoDocumento
            :errores="form.errors"
            selector
            texto-selector="Buscar comprobante"
        />
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
                <div
                    class="flex size-8 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                >
                    <FileMinus class="size-4" />
                </div>
                <div>
                    <h1
                        class="text-base leading-tight font-semibold tracking-tight"
                    >
                        Nueva nota de crédito
                    </h1>
                    <p class="text-xs text-muted-foreground">
                        Reduce el saldo del comprobante. Las devoluciones
                        reingresan la mercadería a los mismos lotes y al costo
                        de venta.
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <Button variant="outline" size="sm" as-child>
                    <Link
                        :href="
                            v
                                ? ComprobanteVentaController.show(v.id)
                                : NotaCreditoController.index()
                        "
                        >Cancelar</Link
                    >
                </Button>
                <Button
                    type="submit"
                    size="sm"
                    :disabled="form.processing || !v"
                >
                    <Spinner v-if="form.processing" />
                    <Save v-else />
                    Emitir nota
                </Button>
            </div>
        </div>

        <section class="rounded-lg border bg-card shadow-xs">
            <div class="grid grid-cols-12 gap-3 p-4">
                <Campo
                    label="Comprobante que modifica"
                    requerido
                    :error="form.errors.venta_referencia_id"
                    class="col-span-12 sm:col-span-6"
                >
                    <SelectorDocumento
                        :url="urlComprobantes"
                        :actual="
                            v
                                ? `${v.numero_completo} · ${v.cliente?.razon_social ?? ''}`
                                : ''
                        "
                        vacio="— Seleccione el comprobante (F4) —"
                        etiqueta="Comprobante"
                        @orden="elegirVenta"
                    />
                </Campo>
                <Campo
                    label="Motivo"
                    requerido
                    :error="form.errors.motivo_nota"
                    class="col-span-12 sm:col-span-4"
                >
                    <CampoSelect
                        v-model="form.motivo_nota"
                        :opciones="motivos"
                    />
                </Campo>
                <Campo
                    label="Emisión"
                    requerido
                    :error="form.errors.fecha_emision"
                    class="col-span-6 sm:col-span-2"
                >
                    <Input v-model="form.fecha_emision" type="date" />
                </Campo>
                <Campo
                    label="Observación"
                    :error="form.errors.observacion"
                    class="col-span-12"
                >
                    <Input v-model="form.observacion" maxlength="255" />
                </Campo>
                <div
                    v-if="v"
                    class="col-span-12 grid gap-1 rounded-md bg-muted/40 px-3 py-2 text-xs sm:grid-cols-4"
                >
                    <span
                        >{{ TIPOS_COMPROBANTE[v.tipo_comprobante] }}
                        <strong class="font-mono">{{
                            v.numero_completo
                        }}</strong>
                        · {{ fecha(v.fecha_emision) }}</span
                    >
                    <span
                        ><span class="text-muted-foreground">Total:</span>
                        {{ simbolo }} {{ num(v.total) }}</span
                    >
                    <span
                        ><span class="text-muted-foreground">Saldo:</span>
                        {{ simbolo }} {{ num(v.saldo) }}</span
                    >
                    <span
                        ><span class="text-muted-foreground"
                            >Aún acreditable:</span
                        >
                        {{ simbolo }} {{ num(v.por_acreditar) }}</span
                    >
                </div>
            </div>
        </section>

        <section
            v-if="v"
            class="overflow-hidden rounded-lg border bg-card shadow-xs"
        >
            <header class="border-b px-4 py-2.5">
                <h2 class="text-sm font-semibold">
                    {{
                        esTotal
                            ? 'Se acredita todo lo pendiente'
                            : esDevolucion
                              ? 'Cantidades a devolver'
                              : 'Importes a acreditar (con IGV)'
                    }}
                </h2>
                <p v-if="form.errors.items" class="text-xs text-destructive">
                    {{ form.errors.items }}
                </p>
            </header>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-sm">
                    <thead
                        class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-2 py-1.5 text-left">Producto</th>
                            <th class="w-32 px-2 py-1.5 text-left">Lote</th>
                            <th class="w-24 px-2 py-1.5 text-right">Vendido</th>
                            <th class="w-24 px-2 py-1.5 text-right">
                                {{
                                    esDevolucion || esTotal
                                        ? 'Devuelto'
                                        : 'Acreditado'
                                }}
                            </th>
                            <th
                                v-if="!esTotal"
                                class="w-28 px-2 py-1.5 text-right"
                            >
                                {{ esDevolucion ? 'Devolver' : 'Importe' }}
                            </th>
                            <th class="w-28 px-2 py-1.5 text-right">Nota</th>
                        </tr>
                    </thead>
                    <tbody @keydown.enter="avanzarLinea">
                        <tr
                            v-for="(d, i) in v.detalles"
                            :key="d.id"
                            class="border-t align-top"
                        >
                            <td class="px-2 py-1.5">
                                <div class="font-medium">{{ d.producto }}</div>
                                <div class="text-xs text-muted-foreground">
                                    <span class="font-mono">{{
                                        d.codigo
                                    }}</span>
                                    · {{ d.presentacion }} · P.U.
                                    {{ num(d.precio_unitario) }}
                                </div>
                            </td>
                            <td class="px-2 py-2 font-mono text-xs">
                                {{ d.lote ?? '—' }}
                            </td>
                            <td class="px-2 py-2 text-right tabular-nums">
                                {{ cant(d.cantidad) }}
                                <div class="text-[11px] text-muted-foreground">
                                    {{ num(d.total) }}
                                </div>
                            </td>
                            <td
                                class="px-2 py-2 text-right text-muted-foreground tabular-nums"
                            >
                                {{
                                    esDevolucion || esTotal
                                        ? cant(d.devuelto)
                                        : num(d.acreditado)
                                }}
                            </td>
                            <td v-if="!esTotal" class="px-2 py-1.5">
                                <Input
                                    v-if="esDevolucion"
                                    v-model="form.items[i].cantidad"
                                    type="number"
                                    min="0"
                                    :max="pendiente(d)"
                                    step="any"
                                    class="text-right"
                                    aria-label="Cantidad a devolver"
                                    :aria-invalid="
                                        !!errores[`items.${i}.cantidad`]
                                    "
                                />
                                <Input
                                    v-else
                                    v-model="form.items[i].monto"
                                    type="number"
                                    min="0"
                                    :max="porAcreditar(d)"
                                    step="0.01"
                                    class="text-right"
                                    aria-label="Importe a acreditar"
                                    :aria-invalid="
                                        !!errores[`items.${i}.monto`]
                                    "
                                />
                                <p
                                    v-if="
                                        errores[`items.${i}.cantidad`] ||
                                        errores[`items.${i}.monto`]
                                    "
                                    class="mt-0.5 text-[11px] text-destructive"
                                >
                                    {{
                                        errores[`items.${i}.cantidad`] ??
                                        errores[`items.${i}.monto`]
                                    }}
                                </p>
                            </td>
                            <td
                                class="px-2 py-2 text-right font-medium tabular-nums"
                            >
                                {{ num(importe(i)) }}
                            </td>
                        </tr>
                    </tbody>
                    <tfoot class="border-t bg-muted/30 font-semibold">
                        <tr>
                            <td
                                :colspan="esTotal ? 4 : 5"
                                class="px-3 py-2 text-right"
                            >
                                Total de la nota (aprox.)
                            </td>
                            <td
                                class="px-2 py-2 text-right tabular-nums"
                                :class="{
                                    'text-destructive':
                                        total > v.por_acreditar + 0.005,
                                }"
                            >
                                {{ simbolo }} {{ num(total) }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
        <p
            v-else
            class="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Seleccione el comprobante vigente que la nota modifica.
        </p>
    </form>
    <ConfirmarAccion
        v-model:abierto="salida.abierto.value"
        titulo="¿Salir sin emitir?"
        texto-confirmar="Salir y descartar"
        destructivo
        @confirmar="salida.salir"
    >
        Hay datos que todavía no se han guardado. Si sales ahora se perderán.
    </ConfirmarAccion>
</template>
