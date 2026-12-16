<script setup lang="ts">
import SelectorDocumento from '@/components/compras/SelectorDocumento.vue';
import EstadoDocumento from '@/components/compras/EstadoDocumento.vue';
import {
    useTecladoDocumento,
    avanzarLinea,
} from '@/composables/useTecladoDocumento';
import { diasHasta } from '@/components/almacen/inventario';
import CeldaProducto from '@/components/almacen/CeldaProducto.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Lock,
    PackageCheck,
    PackageSearch,
    Save,
    Split,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import RecepcionController from '@/actions/App/Http/Controllers/Almacen/RecepcionController';
import CampoLote from '@/components/compras/CampoLote.vue';
import type { LoteExistente } from '@/components/compras/CampoLote.vue';
import { hoyLocal } from '@/components/compras/requerimientos';
import { Campo, CampoSelect, ConfirmarAccion } from '@/components/maestros';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useCambiosSinGuardar } from '@/composables/useCambiosSinGuardar';
import { cant } from '@/lib/formato';

type Linea = {
    orden_compra_detalle_id: number;
    producto_id: number;
    cantidad: number | string;
    pendiente: number;
    pedido: number;
    bonificacion: number | string;
    numero_lote: string;
    fecha_vencimiento: string;
    presentacion: string | null;
    factor: number;
    producto: {
        id: number;
        codigo: string;
        nombre: string;
        concentracion: string | null;
        laboratorio: string | null;
    };
};

type OrdenRecibir = {
    id: number;
    numero: string;
    fecha_entrega: string | null;
    almacen_id: number;
    proveedor: { id: number; numero_documento: string; razon_social: string };
    items: Linea[];
};

const props = defineProps<{
    orden: OrdenRecibir | null;
    urlOrdenes: string;
    almacenes: { id: number; codigo: string; nombre: string }[];
    diasAlertaVencimiento: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Almacén' },
            { title: 'Recepciones', href: RecepcionController.index().url },
            { title: 'Recibir orden de compra' },
        ],
    },
});

const o = props.orden;

const form = useForm({
    orden_compra_id: o?.id ?? null,
    almacen_id: o?.almacen_id ?? null,
    fecha: hoyLocal(),
    guia_remision: '',
    observacion: '',
    items: (o?.items ?? []) as Linea[],
});

/* Elegir la orden recarga la página con sus líneas pendientes */
function elegirOrden(id: number | null) {
    if (id !== (o?.id ?? null)) {
        router.get(
            RecepcionController.create.url({
                query: id ? { orden: id } : {},
            }),
        );
    }
}
const opcionesAlmacen = computed(() =>
    props.almacenes.map((a) => ({
        value: a.id,
        label: `${a.codigo} — ${a.nombre}`,
    })),
);

const errores = computed(
    () => form.errors as Record<string, string | undefined>,
);
const error = (i: number, campo: string) =>
    errores.value[`items.${i}.${campo}`];

/* Lote: si ya existe, su vencimiento se completa y queda bloqueado */
const lotesBloqueados = ref<boolean[]>([]);
const alElegirLote = (i: number, lote: LoteExistente | null) => {
    const l = form.items[i];
    if (!l) {
        return;
    }
    if (lote) {
        l.fecha_vencimiento = lote.fecha_vencimiento;
    } else if (lotesBloqueados.value[i]) {
        l.fecha_vencimiento = '';
    }
    lotesBloqueados.value[i] = !!lote;
};

const quitar = (i: number) => {
    form.items.splice(i, 1);
    lotesBloqueados.value.splice(i, 1);
};

/** Pendiente de la línea de la OC aún no asignado a ninguna línea del formulario. */
const asignado = computed(() => {
    const cantidades = new Map<number, number>();
    for (const l of form.items) {
        const id = l.orden_compra_detalle_id;
        cantidades.set(id, (cantidades.get(id) ?? 0) + Number(l.cantidad || 0));
    }
    return cantidades;
});
const restante = (l: Linea) =>
    Math.round(
        (l.pendiente - (asignado.value.get(l.orden_compra_detalle_id) ?? 0)) *
            1000,
    ) / 1000;

/** Duplica la línea en otro lote: con lo que falta recibir o, si no falta nada, con la mitad. */
const dividir = (i: number) => {
    const l = form.items[i];
    let nueva = restante(l);
    if (nueva <= 0) {
        const actual = Number(l.cantidad || 0);
        nueva = Math.floor(actual / 2);
        if (nueva <= 0) {
            return;
        }
        l.cantidad = actual - nueva;
    }
    form.items.splice(i + 1, 0, {
        ...l,
        cantidad: nueva,
        bonificacion: 0,
        numero_lote: '',
        fecha_vencimiento: '',
    });
    lotesBloqueados.value.splice(i + 1, 0, false);
};

/* Vencimiento corto: dentro de los días de alerta de la empresa */
const hoy = hoyLocal();
const vencimientoCorto = (l: Linea) =>
    !!l.fecha_vencimiento &&
    diasHasta(l.fecha_vencimiento) <= props.diasAlertaVencimiento;

/** Recepción incompleta: alguna línea de la OC queda con saldo por recibir. */
const parcial = computed(() => (o?.items ?? []).some((l) => restante(l) > 0));
const excedida = computed(() => form.items.some((l) => restante(l) < 0));
const unidades = computed(() =>
    form.items.reduce(
        (t, l) =>
            t +
            (Number(l.cantidad || 0) + Number(l.bonificacion || 0)) * l.factor,
        0,
    ),
);

const guardar = () =>
    !excedida.value &&
    !form.processing &&
    form.items.length &&
    form
        .transform((d) => ({
            ...d,
            items: d.items.map((l) => ({
                orden_compra_detalle_id: l.orden_compra_detalle_id,
                cantidad: l.cantidad,
                bonificacion: l.bonificacion,
                numero_lote: l.numero_lote,
                fecha_vencimiento: l.fecha_vencimiento,
            })),
        }))
        .submit(RecepcionController.store(), { preserveScroll: true });

const salida = useCambiosSinGuardar(() => form.isDirty && !form.processing);
const teclaDocumento = useTecladoDocumento(() => form.errors);
</script>

<template>
    <Head title="Recibir orden de compra" />
    <form
        ref="documento"
        @keydown.capture="teclaDocumento"
        class="compacto flex flex-1 flex-col gap-3 p-3 md:p-4"
        novalidate
        @submit.prevent="guardar"
    >
        <EstadoDocumento :errores="form.errors" selector />
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
                <div
                    class="flex size-8 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                >
                    <PackageCheck class="size-4" />
                </div>
                <div>
                    <h1
                        class="text-base leading-tight font-semibold tracking-tight"
                    >
                        Recibir orden de compra
                    </h1>
                    <p class="text-xs text-muted-foreground">
                        La mercadería entra al almacén por lote; la factura se
                        registra después en Compras
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="RecepcionController.index()">Cancelar</Link>
                </Button>
                <Button
                    type="submit"
                    size="sm"
                    :disabled="
                        form.processing || excedida || !form.items.length
                    "
                >
                    <Spinner v-if="form.processing" />
                    <Save v-else />
                    Registrar recepción
                </Button>
            </div>
        </div>

        <section class="rounded-lg border bg-card shadow-xs">
            <header class="border-b px-4 py-2.5">
                <h2 class="text-sm font-semibold">Datos de la recepción</h2>
            </header>
            <div class="grid grid-cols-12 gap-3 p-4">
                <Campo
                    label="Orden de compra"
                    requerido
                    :error="form.errors.orden_compra_id"
                    :ayuda="
                        o
                            ? `${o.proveedor.razon_social} · RUC ${o.proveedor.numero_documento}`
                            : 'Elige la orden que llegó para cargar lo pendiente de recibir.'
                    "
                    class="col-span-12 lg:col-span-6"
                >
                    <SelectorDocumento
                        etiqueta="Orden de compra"
                        :url="urlOrdenes"
                        :actual="o?.numero ?? ''"
                        @orden="elegirOrden"
                        vacio="— Seleccione la orden —"
                    />
                </Campo>
                <Campo
                    label="Almacén"
                    requerido
                    :error="form.errors.almacen_id"
                    class="col-span-12 sm:col-span-6 lg:col-span-3"
                >
                    <CampoSelect
                        v-model="form.almacen_id"
                        :opciones="opcionesAlmacen"
                        vacio="— Seleccione —"
                    />
                </Campo>
                <Campo
                    label="Fecha de recepción"
                    requerido
                    :error="form.errors.fecha"
                    class="col-span-6 sm:col-span-3 lg:col-span-3"
                >
                    <Input v-model="form.fecha" type="date" :max="hoy" />
                </Campo>
                <Campo
                    label="Guía de remisión"
                    :error="form.errors.guia_remision"
                    class="col-span-6 sm:col-span-3 lg:col-span-3"
                >
                    <Input
                        v-model="form.guia_remision"
                        maxlength="30"
                        placeholder="T001-00012345"
                        class="uppercase"
                    />
                </Campo>
                <Campo
                    label="Observación"
                    :error="form.errors.observacion"
                    class="col-span-12 lg:col-span-9"
                >
                    <Input v-model="form.observacion" maxlength="255" />
                </Campo>
            </div>
        </section>

        <section class="rounded-lg border bg-card shadow-xs">
            <header
                class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5"
            >
                <h2 class="text-sm font-semibold">
                    Productos recibidos
                    <span class="font-normal text-muted-foreground"
                        >({{ form.items.length }})</span
                    >
                </h2>
                <p
                    v-if="parcial"
                    class="flex items-center gap-1 text-xs text-amber-600 dark:text-amber-400"
                >
                    <AlertTriangle class="size-3.5" /> Recepción parcial: la
                    orden quedará con saldo por recibir
                </p>
                <p
                    v-if="excedida"
                    role="alert"
                    class="text-xs text-destructive"
                >
                    La suma de los lotes supera lo pendiente. Revise las
                    cantidades.
                </p>
            </header>

            <div
                v-if="form.items.length"
                class="max-h-[55vh] overflow-auto [&_td]:tabular-nums [&_thead]:sticky [&_thead]:top-0 [&_thead]:z-10 [&_thead]:bg-muted"
            >
                <table class="w-full text-sm">
                    <thead
                        class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-3 py-2 text-left">Producto</th>
                            <th class="w-24 px-2 py-2 text-right">Pendiente</th>
                            <th class="w-24 px-2 py-2 text-right">Recibido</th>
                            <th class="w-20 px-2 py-2 text-right">Bonif.</th>
                            <th class="w-36 px-2 py-2 text-left">Lote</th>
                            <th class="w-40 px-2 py-2 text-left">Vence</th>
                            <th class="w-20" />
                        </tr>
                    </thead>
                    <tbody @keydown.enter="avanzarLinea">
                        <tr
                            v-for="(l, i) in form.items"
                            :key="i"
                            class="border-t align-top"
                        >
                            <td class="px-3 py-2">
                                <CeldaProducto :producto="l.producto">
                                    · {{ l.presentacion }} (×{{
                                        cant(l.factor)
                                    }})
                                </CeldaProducto>
                            </td>
                            <td
                                class="px-2 py-2 pt-3.5 text-right text-muted-foreground tabular-nums"
                            >
                                {{ cant(l.pendiente) }}
                                <p
                                    v-if="restante(l) < 0"
                                    class="text-xs text-destructive"
                                >
                                    Exceso {{ cant(-restante(l)) }}
                                </p>
                                <p class="text-[10px]">
                                    de {{ cant(l.pedido) }} · Recibido
                                    {{ cant(l.pedido - l.pendiente) }}
                                </p>
                            </td>
                            <td class="px-2 py-2">
                                <Input
                                    v-model="l.cantidad"
                                    type="number"
                                    min="0"
                                    step="any"
                                    class="text-right"
                                    :aria-invalid="!!error(i, 'cantidad')"
                                />
                                <p
                                    v-if="error(i, 'cantidad')"
                                    class="text-xs text-destructive"
                                >
                                    {{ error(i, 'cantidad') }}
                                </p>
                            </td>
                            <td class="px-2 py-2">
                                <Input
                                    v-model="l.bonificacion"
                                    type="number"
                                    min="0"
                                    step="any"
                                    class="text-right"
                                />
                            </td>
                            <td class="px-2 py-2">
                                <CampoLote
                                    v-model="l.numero_lote"
                                    :producto-id="l.producto_id"
                                    :invalido="!!error(i, 'numero_lote')"
                                    @existente="alElegirLote(i, $event)"
                                />
                                <p
                                    v-if="lotesBloqueados[i]"
                                    class="mt-0.5 flex items-center gap-1 text-[11px] text-muted-foreground"
                                >
                                    <Lock class="size-3" /> Lote existente
                                </p>
                                <p
                                    v-if="error(i, 'numero_lote')"
                                    class="text-xs text-destructive"
                                >
                                    {{ error(i, 'numero_lote') }}
                                </p>
                            </td>
                            <td class="px-2 py-2">
                                <Input
                                    v-model="l.fecha_vencimiento"
                                    type="date"
                                    :disabled="lotesBloqueados[i]"
                                    :class="{
                                        'border-amber-500 focus-visible:ring-amber-500/30':
                                            vencimientoCorto(l) &&
                                            !error(i, 'fecha_vencimiento'),
                                    }"
                                    :aria-invalid="
                                        !!error(i, 'fecha_vencimiento')
                                    "
                                />
                                <p
                                    v-if="
                                        vencimientoCorto(l) &&
                                        !error(i, 'fecha_vencimiento')
                                    "
                                    class="mt-0.5 flex items-center gap-1 text-[11px] text-amber-600 dark:text-amber-400"
                                >
                                    <AlertTriangle class="size-3" />
                                    {{
                                        diasHasta(l.fecha_vencimiento) < 0
                                            ? 'Ya vencido'
                                            : `Vence en ${diasHasta(l.fecha_vencimiento)} días`
                                    }}
                                </p>
                                <p
                                    v-if="error(i, 'fecha_vencimiento')"
                                    class="text-xs text-destructive"
                                >
                                    {{ error(i, 'fecha_vencimiento') }}
                                </p>
                            </td>
                            <td class="px-1 py-2 whitespace-nowrap">
                                <button
                                    type="button"
                                    class="mt-0.5 inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                                    title="Dividir en otro lote"
                                    :aria-label="`Dividir ${l.producto.nombre} en otro lote`"
                                    @click="dividir(i)"
                                >
                                    <Split class="size-3.5" />
                                </button>
                                <button
                                    type="button"
                                    class="mt-0.5 inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                    title="No llegó: quitar de la recepción"
                                    :aria-label="`Quitar ${l.producto.nombre}`"
                                    @click="quitar(i)"
                                >
                                    <Trash2 class="size-3.5" />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-else
                class="flex flex-col items-center gap-2 px-4 py-10 text-center text-sm text-muted-foreground"
            >
                <PackageSearch class="size-8 opacity-50" />
                {{
                    o
                        ? 'La orden ya no tiene mercadería pendiente de recibir.'
                        : 'Elige la orden de compra que llegó al almacén.'
                }}
            </div>
        </section>

        <div
            v-if="form.items.length"
            class="sticky bottom-0 z-10 -mx-3 flex flex-wrap items-center justify-end gap-x-4 gap-y-1 border-t bg-background/95 px-4 py-2 backdrop-blur md:-mx-4"
        >
            <span class="text-xs text-muted-foreground"
                >{{ form.items.length }}
                {{ form.items.length === 1 ? 'línea' : 'líneas' }}</span
            >
            <span class="text-sm">
                Ingresan
                <strong class="tabular-nums">{{ cant(unidades) }}</strong>
                unidades
            </span>
            <Button
                type="submit"
                size="sm"
                :disabled="form.processing || excedida || !form.items.length"
            >
                <Spinner v-if="form.processing" />
                <Save v-else />
                Registrar recepción
            </Button>
        </div>
    </form>
    <ConfirmarAccion
        v-model:abierto="salida.abierto.value"
        titulo="¿Salir sin guardar?"
        texto-confirmar="Salir y descartar"
        destructivo
        @confirmar="salida.salir"
    >
        Hay cambios que todavía no se han guardado. Si sales ahora se perderán.
    </ConfirmarAccion>
</template>
