<script setup lang="ts">
import { avanzarLinea } from '@/composables/useTecladoDocumento';
import { Lock, PackageSearch, Trash2, TriangleAlert } from '@lucide/vue';
import { computed, ref } from 'vue';
import RequerimientoController from '@/actions/App/Http/Controllers/Compras/RequerimientoController';
import CampoSelect from '@/components/maestros/CampoSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { cant } from '@/lib/formato';
import BuscadorProductos from './BuscadorProductos.vue';
import type { FormRequerimiento, ProductoOpcion } from './requerimientos';

const props = defineProps<{ form: FormRequerimiento }>();

const errores = computed(
    () => props.form.errors as Record<string, string | undefined>,
);
const error = (i: number, campo: string) =>
    errores.value[`items.${i}.${campo}`];
const agregados = computed(() => props.form.items.map((i) => i.producto_id));

const presentacionCompra = (p: ProductoOpcion) =>
    (p.presentaciones.find((x) => x.es_compra) ?? p.presentaciones.at(-1))
        ?.id ?? null;

const agregar = (p: ProductoOpcion, cantidad: number | string = '') => {
    if (agregados.value.includes(p.id)) {
        return;
    }
    props.form.items.push({
        id: null,
        producto_id: p.id,
        producto_presentacion_id: presentacionCompra(p),
        cantidad,
        especificaciones: null,
        producto: p,
    });
};

/** Agrega los productos con stock por debajo del mínimo, con la cantidad que falta para reponerlo. */
const cargandoSugeridos = ref(false);
const agregarBajoStock = async () => {
    cargandoSugeridos.value = true;
    try {
        const url = RequerimientoController.productos.url({
            query: {
                bajo_stock: 1,
                almacen_id: props.form.almacen_id ?? undefined,
            },
        });
        const lista: ProductoOpcion[] = await (
            await fetch(url, { headers: { Accept: 'application/json' } })
        ).json();
        for (const p of lista) {
            const presentacion = p.presentaciones.find(
                (x) => x.id === presentacionCompra(p),
            );
            const faltante = Math.max(
                (p.stock_minimo ?? 0) * 2 - (p.stock_almacen ?? 0),
                0,
            );
            agregar(
                p,
                presentacion
                    ? Math.max(1, Math.ceil(faltante / presentacion.factor))
                    : '',
            );
        }
    } finally {
        cargandoSugeridos.value = false;
    }
};

const factor = (i: number) => {
    const item = props.form.items[i];

    return (
        item.producto.presentaciones.find(
            (x) => x.id === item.producto_presentacion_id,
        )?.factor ?? 1
    );
};

const opcionesPresentacion = (i: number) =>
    props.form.items[i].producto.presentaciones.map((x) => ({
        value: x.id,
        label: x.factor === 1 ? x.nombre : `${x.nombre} (${cant(x.factor)})`,
    }));
</script>

<template>
    <section class="rounded-lg border bg-card shadow-xs">
        <header
            class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5"
        >
            <div>
                <h2 class="text-sm font-semibold">Productos a cotizar</h2>
                <p class="text-xs text-muted-foreground">
                    {{ form.items.length }} producto(s). La cantidad se expresa
                    en la presentación de compra elegida.
                </p>
            </div>
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="h-7 text-xs"
                :disabled="cargandoSugeridos"
                @click="agregarBajoStock"
            >
                <Spinner v-if="cargandoSugeridos" />
                <PackageSearch v-else />
                Agregar productos bajo stock mínimo
            </Button>
        </header>

        <div class="grid gap-3 p-4">
            <BuscadorProductos
                :almacen-id="form.almacen_id"
                :agregados="agregados"
                @elegir="(p) => agregar(p)"
            />
            <p v-if="form.errors.items" class="text-xs text-destructive">
                {{ form.errors.items }}
            </p>

            <div
                v-if="form.items.length"
                class="max-h-[55vh] overflow-auto rounded-md border [&_thead]:sticky [&_thead]:top-0 [&_thead]:z-10 [&_thead]:bg-muted"
            >
                <table class="w-full min-w-[760px] text-sm">
                    <thead
                        class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="w-8 px-2 py-1.5 text-right">#</th>
                            <th class="min-w-60 px-2 py-1.5 text-left">
                                Producto
                            </th>
                            <th class="w-44 px-2 py-1.5 text-left">
                                Presentación
                            </th>
                            <th class="w-28 px-2 py-1.5 text-right">
                                Cantidad
                            </th>
                            <th class="w-24 px-2 py-1.5 text-right">
                                Unidades
                            </th>
                            <th class="w-44 px-2 py-1.5 text-left">
                                Especificaciones
                            </th>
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
                                <div
                                    class="flex items-center gap-1.5 font-medium"
                                >
                                    {{ item.producto.nombre }}
                                    <Lock
                                        v-if="item.cotizado"
                                        class="size-3 text-muted-foreground"
                                        aria-label="Ya cotizado"
                                    />
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    <span class="font-mono">{{
                                        item.producto.codigo
                                    }}</span>
                                    ·
                                    {{
                                        item.producto.laboratorio ??
                                        'Sin laboratorio'
                                    }}
                                    <template
                                        v-if="
                                            item.producto.stock_almacen !==
                                            undefined
                                        "
                                    >
                                        · Stock
                                        <span
                                            :class="{
                                                'font-medium text-amber-600 dark:text-amber-400':
                                                    item.producto
                                                        .stock_almacen <
                                                    (item.producto
                                                        .stock_minimo ?? 0),
                                            }"
                                        >
                                            <TriangleAlert
                                                v-if="
                                                    item.producto
                                                        .stock_almacen <
                                                    (item.producto
                                                        .stock_minimo ?? 0)
                                                "
                                                class="inline size-3"
                                            />
                                            {{
                                                cant(
                                                    item.producto.stock_almacen,
                                                )
                                            }}</span
                                        >
                                    </template>
                                </div>
                                <p
                                    v-if="error(i, 'producto_id')"
                                    class="text-xs text-destructive"
                                >
                                    {{ error(i, 'producto_id') }}
                                </p>
                            </td>
                            <td class="px-2 py-1.5">
                                <CampoSelect
                                    v-model="item.producto_presentacion_id"
                                    :opciones="opcionesPresentacion(i)"
                                    :disabled="item.cotizado"
                                    :invalido="
                                        !!error(i, 'producto_presentacion_id')
                                    "
                                />
                            </td>
                            <td class="px-2 py-1.5">
                                <Input
                                    v-model="item.cantidad"
                                    type="number"
                                    min="0"
                                    step="any"
                                    class="text-right"
                                    :aria-invalid="!!error(i, 'cantidad')"
                                />
                                <p
                                    v-if="error(i, 'cantidad')"
                                    class="mt-0.5 text-[11px] text-destructive"
                                >
                                    {{ error(i, 'cantidad') }}
                                </p>
                            </td>
                            <td
                                class="px-2 py-2.5 text-right text-xs text-muted-foreground tabular-nums"
                            >
                                {{
                                    item.cantidad
                                        ? cant(
                                              Number(item.cantidad) * factor(i),
                                          )
                                        : '—'
                                }}
                            </td>
                            <td class="px-2 py-1.5">
                                <Input
                                    v-model="item.especificaciones"
                                    maxlength="255"
                                    placeholder="Opcional: vencimiento mínimo, marca…"
                                />
                            </td>
                            <td class="px-1 py-1.5 text-center">
                                <button
                                    type="button"
                                    class="inline-flex size-8 items-center justify-center rounded-md text-muted-foreground hover:bg-destructive/10 hover:text-destructive disabled:pointer-events-none disabled:opacity-30"
                                    :disabled="item.cotizado"
                                    :title="
                                        item.cotizado
                                            ? 'Ya tiene cotizaciones'
                                            : 'Quitar producto'
                                    "
                                    aria-label="Quitar producto"
                                    @click="form.items.splice(i, 1)"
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
                class="rounded-md border border-dashed px-3 py-8 text-center text-sm text-muted-foreground"
            >
                Busca productos arriba o agrega de una vez los que están por
                debajo del stock mínimo.
            </div>
        </div>
    </section>
</template>
