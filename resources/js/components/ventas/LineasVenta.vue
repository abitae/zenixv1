<script setup lang="ts">
import { avanzarLinea } from '@/composables/useTecladoDocumento';
import { Trash2, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import SelectorVentaController from '@/actions/App/Http/Controllers/Ventas/SelectorVentaController';
import BuscadorProductos from '@/components/compras/BuscadorProductos.vue';
import type { ProductoOpcion } from '@/components/compras/requerimientos';
import CampoSelect from '@/components/maestros/CampoSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cant, num } from '@/lib/formato';
import { importesLinea, totalesDocumento } from './ventas';
import type { FormDocumentoVenta, ItemVenta, ProductoVenta } from './ventas';

const props = defineProps<{
    form: FormDocumentoVenta;
    igv: number;
    simbolo: string;
    /** Cotización: el disponible es solo informativo. */
    informativo?: boolean;
}>();

const errores = computed(
    () => props.form.errors as Record<string, string | undefined>,
);
const error = (i: number, campo: string) =>
    errores.value[`items.${i}.${campo}`];
const agregados = computed(() => props.form.items.map((i) => i.producto_id));

const urlProductos = (q: string, almacen: number | null) =>
    SelectorVentaController.productos.url({
        query: {
            q,
            almacen_id: almacen ?? undefined,
            lista_precio_id: props.form.lista_precio_id ?? undefined,
        },
    });

const presentacion = (item: ItemVenta) =>
    item.producto?.presentaciones.find(
        (x) => x.id === item.producto_presentacion_id,
    );

const agregar = (opcion: ProductoOpcion) => {
    const p = opcion as unknown as ProductoVenta;
    if (agregados.value.includes(p.id)) return;
    const inicial =
        p.presentaciones.find((x) => x.es_venta) ?? p.presentaciones[0];
    props.form.items.push({
        id: null,
        producto_id: p.id,
        producto_presentacion_id: inicial?.id ?? null,
        cantidad: 1,
        precio_unitario: inicial?.precio ?? 0,
        descuento: 0,
        producto: p,
    });
};

/** Al cambiar la presentación se toma su precio de lista. */
const cambiarPresentacion = (item: ItemVenta, id: number | null) => {
    item.producto_presentacion_id = id;
    const x = presentacion(item);
    if (x) item.precio_unitario = x.precio;
};

const opcionesPresentacion = (item: ItemVenta) =>
    (item.producto?.presentaciones ?? []).map((x) => ({
        value: x.id,
        label: x.factor === 1 ? x.nombre : `${x.nombre} (${cant(x.factor)})`,
    }));

const importe = (item: ItemVenta) =>
    importesLinea(
        Number(item.cantidad || 0),
        Number(item.precio_unitario || 0),
        Number(item.descuento || 0),
        item.producto?.tipo_afectacion_igv ?? '10',
        props.igv,
    );

const unidades = (item: ItemVenta) =>
    Number(item.cantidad || 0) * (presentacion(item)?.factor ?? 1);

/** Precio efectivo por presentación (con el descuento prorrateado) frente al mínimo de la lista. */
const bajoMinimo = (item: ItemVenta) => {
    const minimo = presentacion(item)?.precio_minimo;
    const c = Number(item.cantidad || 0);
    if (minimo === null || minimo === undefined || c <= 0) return false;

    return importe(item).total / c + 0.000001 < minimo;
};

const sinStock = (item: ItemVenta) =>
    !!item.producto && unidades(item) > item.producto.stock_almacen + 0.0005;

const totales = computed(() =>
    totalesDocumento(
        props.form.items.map((i) => ({
            cantidad: Number(i.cantidad || 0),
            precio: Number(i.precio_unitario || 0),
            descuento: Number(i.descuento || 0),
            afectacion: i.producto?.tipo_afectacion_igv ?? '10',
        })),
        props.igv,
    ),
);

defineExpose({ totales });
</script>

<template>
    <section class="rounded-lg border bg-card shadow-xs">
        <header
            class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5"
        >
            <div>
                <h2 class="text-sm font-semibold">Productos</h2>
                <p class="text-xs text-muted-foreground">
                    {{ form.items.length }} producto(s). Los precios incluyen
                    IGV; el descuento es un importe por línea.
                </p>
            </div>
        </header>

        <div class="grid gap-3 p-4">
            <BuscadorProductos
                :almacen-id="form.almacen_id"
                :agregados="agregados"
                :url="urlProductos"
                placeholder="Buscar producto por código, nombre o principio activo (F2)…"
                @elegir="agregar"
            />
            <p v-if="form.errors.items" class="text-xs text-destructive">
                {{ form.errors.items }}
            </p>

            <div
                v-if="form.items.length"
                class="max-h-[55vh] overflow-auto rounded-md border [&_thead]:sticky [&_thead]:top-0 [&_thead]:z-10 [&_thead]:bg-muted"
            >
                <table class="w-full min-w-[820px] text-sm">
                    <thead
                        class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="w-8 px-2 py-1.5 text-right">#</th>
                            <th class="min-w-48 px-2 py-1.5 text-left">
                                Producto
                            </th>
                            <th class="w-44 px-2 py-1.5 text-left">
                                Presentación
                            </th>
                            <th class="w-24 px-2 py-1.5 text-right">
                                Cantidad
                            </th>
                            <th class="w-28 px-2 py-1.5 text-right">Precio</th>
                            <th class="w-24 px-2 py-1.5 text-right">
                                Descuento
                            </th>
                            <th class="w-28 px-2 py-1.5 text-right">Total</th>
                            <th class="w-9" />
                        </tr>
                    </thead>
                    <tbody @keydown.enter="avanzarLinea">
                        <tr
                            v-for="(item, i) in form.items"
                            :key="item.producto_id"
                            class="border-t align-top"
                        >
                            <td
                                class="px-2 py-2.5 text-right text-xs text-muted-foreground tabular-nums"
                            >
                                {{ i + 1 }}
                            </td>
                            <td class="px-2 py-1.5">
                                <div class="font-medium">
                                    {{ item.producto?.nombre ?? 'Producto' }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    <span class="font-mono">{{
                                        item.producto?.codigo
                                    }}</span>
                                    ·
                                    {{
                                        item.producto?.laboratorio ??
                                        'Sin laboratorio'
                                    }}
                                    · Disponible
                                    <span
                                        :class="{
                                            'font-medium text-amber-600 dark:text-amber-400':
                                                sinStock(item),
                                        }"
                                        >{{
                                            cant(item.producto?.stock_almacen)
                                        }}
                                        u.</span
                                    >
                                </div>
                                <p
                                    v-if="sinStock(item)"
                                    class="flex items-center gap-1 text-[11px] text-amber-600 dark:text-amber-400"
                                >
                                    <TriangleAlert class="size-3" />
                                    {{ cant(unidades(item)) }} u. superan el
                                    disponible{{
                                        informativo
                                            ? '; la cotización no reserva stock.'
                                            : '.'
                                    }}
                                </p>
                                <p
                                    v-if="error(i, 'producto_id')"
                                    class="text-xs text-destructive"
                                >
                                    {{ error(i, 'producto_id') }}
                                </p>
                            </td>
                            <td class="px-2 py-1.5">
                                <CampoSelect
                                    :model-value="item.producto_presentacion_id"
                                    :opciones="opcionesPresentacion(item)"
                                    :invalido="
                                        !!error(i, 'producto_presentacion_id')
                                    "
                                    @update:model-value="
                                        (v) =>
                                            cambiarPresentacion(
                                                item,
                                                v === null ? null : Number(v),
                                            )
                                    "
                                />
                                <p
                                    v-if="error(i, 'producto_presentacion_id')"
                                    class="mt-0.5 text-[11px] text-destructive"
                                >
                                    {{ error(i, 'producto_presentacion_id') }}
                                </p>
                            </td>
                            <td class="px-2 py-1.5">
                                <Input
                                    v-model="item.cantidad"
                                    type="number"
                                    min="0"
                                    step="any"
                                    class="text-right"
                                    aria-label="Cantidad"
                                    :aria-invalid="!!error(i, 'cantidad')"
                                />
                                <p
                                    v-if="error(i, 'cantidad')"
                                    class="mt-0.5 text-[11px] text-destructive"
                                >
                                    {{ error(i, 'cantidad') }}
                                </p>
                            </td>
                            <td class="px-2 py-1.5">
                                <Input
                                    v-model="item.precio_unitario"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    class="text-right"
                                    aria-label="Precio unitario"
                                    :aria-invalid="
                                        !!error(i, 'precio_unitario') ||
                                        bajoMinimo(item)
                                    "
                                />
                                <p
                                    v-if="error(i, 'precio_unitario')"
                                    class="mt-0.5 text-[11px] text-destructive"
                                >
                                    {{ error(i, 'precio_unitario') }}
                                </p>
                                <p
                                    v-else-if="bajoMinimo(item)"
                                    class="mt-0.5 text-[11px] text-amber-600 dark:text-amber-400"
                                >
                                    Mínimo {{ simbolo }}
                                    {{ num(presentacion(item)?.precio_minimo) }}
                                </p>
                            </td>
                            <td class="px-2 py-1.5">
                                <Input
                                    v-model="item.descuento"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    class="text-right"
                                    aria-label="Descuento"
                                    :aria-invalid="!!error(i, 'descuento')"
                                />
                                <p
                                    v-if="error(i, 'descuento')"
                                    class="mt-0.5 text-[11px] text-destructive"
                                >
                                    {{ error(i, 'descuento') }}
                                </p>
                            </td>
                            <td
                                class="px-2 py-2.5 text-right font-medium tabular-nums"
                            >
                                {{ num(importe(item).total) }}
                            </td>
                            <td class="px-1 py-1.5">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    class="size-7 text-muted-foreground hover:text-destructive"
                                    :aria-label="`Quitar ${item.producto?.nombre ?? 'producto'}`"
                                    @click="form.items.splice(i, 1)"
                                >
                                    <Trash2 class="size-3.5" />
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot class="border-t bg-muted/30 text-sm">
                        <tr v-if="totales.op_exonerada || totales.op_inafecta">
                            <td
                                colspan="6"
                                class="px-3 pt-2 text-right text-muted-foreground"
                            >
                                Op. exonerada / inafecta
                            </td>
                            <td class="px-2 pt-2 text-right tabular-nums">
                                {{ simbolo }}
                                {{
                                    num(
                                        totales.op_exonerada +
                                            totales.op_inafecta,
                                    )
                                }}
                            </td>
                            <td />
                        </tr>
                        <tr>
                            <td
                                colspan="6"
                                class="px-3 pt-2 text-right text-muted-foreground"
                            >
                                Op. gravada
                            </td>
                            <td class="px-2 pt-2 text-right tabular-nums">
                                {{ simbolo }} {{ num(totales.op_gravada) }}
                            </td>
                            <td />
                        </tr>
                        <tr>
                            <td
                                colspan="6"
                                class="px-3 text-right text-muted-foreground"
                            >
                                IGV ({{ igv }} %)
                            </td>
                            <td class="px-2 text-right tabular-nums">
                                {{ simbolo }} {{ num(totales.igv) }}
                            </td>
                            <td />
                        </tr>
                        <tr class="font-semibold">
                            <td colspan="6" class="px-3 pb-2 text-right">
                                Total
                                <span
                                    v-if="totales.descuento"
                                    class="ml-2 text-xs font-normal text-muted-foreground"
                                    >(descuentos {{ simbolo }}
                                    {{ num(totales.descuento) }})</span
                                >
                            </td>
                            <td class="px-2 pb-2 text-right tabular-nums">
                                {{ simbolo }} {{ num(totales.total) }}
                            </td>
                            <td />
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </section>
</template>
