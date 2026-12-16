<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import EstadoDocumento from '@/components/compras/EstadoDocumento.vue';
import {
    useTecladoDocumento,
    avanzarLinea,
} from '@/composables/useTecladoDocumento';
import CeldaProducto from '@/components/almacen/CeldaProducto.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    ArrowRight,
    ArrowRightLeft,
    CopyPlus,
    PackageSearch,
    Save,
    Send,
    Trash2,
} from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import LoteController from '@/actions/App/Http/Controllers/Almacen/LoteController';
import TransferenciaController from '@/actions/App/Http/Controllers/Almacen/TransferenciaController';
import type { LoteOpcion as BaseLote } from '@/components/almacen/inventario';
import SelectorLote from '@/components/almacen/SelectorLote.vue';
import BuscadorProductos from '@/components/compras/BuscadorProductos.vue';
import type { ProductoOpcion } from '@/components/compras/requerimientos';
import { Campo, CampoSelect, ConfirmarAccion } from '@/components/maestros';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useCambiosSinGuardar } from '@/composables/useCambiosSinGuardar';
import { cant } from '@/lib/formato';

type LoteOpcion = Omit<BaseLote, 'disponible'> & { disponible: number };

type Linea = {
    producto_id: number;
    lote_id: number | null;
    cantidad: number | string;
    producto: {
        id: number;
        codigo: string;
        nombre: string;
        concentracion: string | null;
        laboratorio: string | null;
    };
    lotes: LoteOpcion[];
    cargando?: boolean;
    fallo?: boolean;
};

const props = defineProps<{
    transferencia: {
        id: number;
        numero: string;
        almacen_origen_id: number;
        almacen_destino_id: number;
        observacion: string | null;
        items: Linea[];
    } | null;
    almacenes: { id: number; codigo: string; nombre: string }[];
}>();

const t = props.transferencia;
const titulo = t ? `Editar transferencia ${t.numero}` : 'Nueva transferencia';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Almacén' },
            {
                title: 'Transferencias',
                href: TransferenciaController.index().url,
            },
            { title: 'Transferencia' },
        ],
    },
});

const form = useForm({
    almacen_origen_id: t?.almacen_origen_id ?? null,
    almacen_destino_id: t?.almacen_destino_id ?? null,
    observacion: t?.observacion ?? '',
    despachar: false,
    items: (t?.items ?? []) as Linea[],
});

const opcionesAlmacen = computed(() =>
    props.almacenes.map((a) => ({
        value: a.id,
        label: `${a.codigo} — ${a.nombre}`,
    })),
);
const opcionesDestino = computed(() =>
    opcionesAlmacen.value.filter((a) => a.value !== form.almacen_origen_id),
);

watch(
    () => form.almacen_origen_id,
    (origen, anterior) => {
        if (origen === form.almacen_destino_id) {
            form.almacen_destino_id = null;
        }
        // Los lotes y su disponible dependen del almacén de origen
        if (anterior !== undefined && origen !== anterior) {
            form.items.forEach((l) => void cargarLotes(l));
        }
    },
);

/** Lotes que se pueden transferir: liberados, no vencidos y con stock libre en el origen. */
const solicitudes = new WeakMap<Linea, AbortController>();
const cargarLotes = async (l: Linea) => {
    solicitudes.get(l)?.abort();
    const solicitud = new AbortController();
    solicitudes.set(l, solicitud);
    l.fallo = false;
    l.lotes = [];
    l.cargando = false;
    if (!form.almacen_origen_id) {
        return;
    }
    l.cargando = true;
    try {
        const r = await fetch(
            LoteController.conStock.url({
                query: {
                    almacen_id: form.almacen_origen_id,
                    producto_id: l.producto_id,
                    disponibles: 1,
                },
            }),
            {
                signal: solicitud.signal,
                headers: { Accept: 'application/json' },
            },
        );
        if (!r.ok) throw new Error();
        const datos = await r.json();
        if (solicitud.signal.aborted) return;
        l.lotes = datos;
        if (!l.lotes.some((x) => x.lote_id === l.lote_id)) {
            // FEFO: el primer lote que no esté ya en otra línea
            l.lote_id = libres(l)[0]?.lote_id ?? null;
        }
    } catch {
        if (!solicitud.signal.aborted) l.fallo = true;
    } finally {
        if (!solicitud.signal.aborted) l.cargando = false;
    }
};

onMounted(() => form.items.forEach((l) => void cargarLotes(l)));

/** Lotes elegidos en las demás líneas. */
const ocupados = computed(() => new Set(form.items.map((l) => l.lote_id)));
const libres = (l: Linea) =>
    l.lotes.filter(
        (x) => x.lote_id === l.lote_id || !ocupados.value.has(x.lote_id),
    );

const loteDe = (l: Linea) => l.lotes.find((x) => x.lote_id === l.lote_id);

const agregar = (p: ProductoOpcion) => {
    const linea: Linea = {
        producto_id: p.id,
        lote_id: null,
        cantidad: '',
        producto: {
            id: p.id,
            codigo: p.codigo,
            nombre: p.nombre,
            concentracion: p.concentracion,
            laboratorio: p.laboratorio,
        },
        lotes: [],
    };
    form.items.push(linea);
    void cargarLotes(form.items[form.items.length - 1]);
};

/** Otra línea del mismo producto con el siguiente lote libre. */
const otroLote = (i: number) => {
    const l = form.items[i];
    const siguiente = libres({ ...l, lote_id: null }).find(
        (x) => !form.items.some((o) => o.lote_id === x.lote_id),
    );
    form.items.splice(i + 1, 0, {
        ...l,
        lote_id: siguiente?.lote_id ?? null,
        cantidad: '',
        lotes: [...l.lotes],
    });
};

const quitar = (i: number) => form.items.splice(i, 1);

const errores = computed(
    () => form.errors as Record<string, string | undefined>,
);
const error = (i: number, campo: string) =>
    errores.value[`items.${i}.${campo}`];

const excede = (l: Linea) => {
    const lote = loteDe(l);

    return !!lote && Number(l.cantidad || 0) > lote.disponible + 0.0005;
};

const unidades = computed(() =>
    form.items.reduce((s, l) => s + Number(l.cantidad || 0), 0),
);

const bloqueado = computed(
    () =>
        form.processing ||
        !form.items.length ||
        !form.almacen_origen_id ||
        form.items.some((l) => l.cargando || l.fallo),
);
const guardar = (despachar: boolean) => {
    if (bloqueado.value) return;
    form.despachar = despachar;
    form.transform((d) => ({
        ...d,
        items: d.items.map((l) => ({
            lote_id: l.lote_id,
            cantidad: l.cantidad,
        })),
    }));

    if (t) {
        form.submit(TransferenciaController.update(t.id), {
            preserveScroll: true,
        });
    } else {
        form.submit(TransferenciaController.store(), { preserveScroll: true });
    }
};

const salida = useCambiosSinGuardar(() => form.isDirty && !form.processing);
const confirmarDespacho = ref(false);
const origen = computed(() =>
    props.almacenes.find((a) => a.id === form.almacen_origen_id),
);
const destino = computed(() =>
    props.almacenes.find((a) => a.id === form.almacen_destino_id),
);
const teclaDocumento = useTecladoDocumento(() => form.errors);
</script>

<template>
    <Head :title="titulo" />
    <form
        ref="documento"
        @keydown.capture="teclaDocumento"
        class="compacto flex flex-1 flex-col gap-3 p-3 md:p-4"
        novalidate
        @submit.prevent="guardar(false)"
    >
        <EstadoDocumento
            :errores="form.errors"
            :producto="!!form.almacen_origen_id"
        />
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
                <div
                    class="flex size-8 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                >
                    <ArrowRightLeft class="size-4" />
                </div>
                <div>
                    <h1
                        class="text-base leading-tight font-semibold tracking-tight"
                    >
                        {{ titulo }}
                    </h1>
                    <p class="text-xs text-muted-foreground">
                        Solo se transfieren lotes liberados, no vencidos y con
                        stock libre en el origen
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <Button variant="outline" size="sm" as-child>
                    <Link
                        :href="
                            t
                                ? TransferenciaController.show(t.id)
                                : TransferenciaController.index()
                        "
                        >Cancelar</Link
                    >
                </Button>
                <Button
                    type="submit"
                    variant="outline"
                    size="sm"
                    :disabled="bloqueado"
                >
                    <Spinner v-if="form.processing && !form.despachar" />
                    <Save v-else />
                    Guardar borrador
                </Button>
                <Button
                    v-if="puedeActual('despachar')"
                    type="button"
                    size="sm"
                    :disabled="bloqueado"
                    @click="confirmarDespacho = true"
                >
                    <Spinner v-if="form.processing && form.despachar" />
                    <Send v-else />
                    Guardar y despachar
                </Button>
            </div>
        </div>

        <section class="rounded-lg border bg-card shadow-xs">
            <header class="border-b px-4 py-2.5">
                <h2 class="text-sm font-semibold">Almacenes</h2>
            </header>
            <div class="grid grid-cols-12 items-start gap-3 p-4">
                <Campo
                    label="Origen"
                    requerido
                    :error="form.errors.almacen_origen_id"
                    class="col-span-12 sm:col-span-5 lg:col-span-4"
                >
                    <CampoSelect
                        v-model="form.almacen_origen_id"
                        :opciones="opcionesAlmacen"
                        vacio="— Seleccione —"
                        :invalido="!!form.errors.almacen_origen_id"
                    />
                </Campo>
                <ArrowRight
                    class="col-span-2 mt-7 hidden size-4 justify-self-center text-muted-foreground sm:block lg:col-span-1"
                />
                <Campo
                    label="Destino"
                    requerido
                    :error="form.errors.almacen_destino_id"
                    class="col-span-12 sm:col-span-5 lg:col-span-4"
                >
                    <CampoSelect
                        v-model="form.almacen_destino_id"
                        :opciones="opcionesDestino"
                        vacio="— Seleccione —"
                        :invalido="!!form.errors.almacen_destino_id"
                    />
                </Campo>
                <Campo
                    label="Observación"
                    :error="form.errors.observacion"
                    class="col-span-12 lg:col-span-3"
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
                    Productos a transferir
                    <span class="font-normal text-muted-foreground"
                        >({{ form.items.length }})</span
                    >
                </h2>
                <p v-if="form.errors.items" class="text-xs text-destructive">
                    {{ form.errors.items }}
                </p>
            </header>

            <div class="border-b p-3">
                <BuscadorProductos
                    v-if="form.almacen_origen_id"
                    :almacen-id="form.almacen_origen_id"
                    :agregados="[]"
                    placeholder="Buscar producto por nombre o código para agregarlo…"
                    @elegir="agregar"
                />
                <p v-else class="text-sm text-muted-foreground">
                    Elige el almacén de origen para buscar productos.
                </p>
            </div>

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
                            <th class="w-80 px-2 py-2 text-left">Lote</th>
                            <th class="w-32 px-2 py-2 text-right">Cantidad</th>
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
                                <CeldaProducto :producto="l.producto" />
                            </td>
                            <td class="px-2 py-2">
                                <button
                                    type="button"
                                    v-if="l.fallo"
                                    class="text-xs text-destructive underline"
                                    @click="cargarLotes(l)"
                                >
                                    Falló la consulta de lotes. Reintentar
                                </button>
                                <SelectorLote
                                    v-else
                                    v-model="l.lote_id"
                                    :lotes="l.lotes"
                                    :ocupados="ocupados"
                                    medida="disponible"
                                    :cargando="l.cargando"
                                    :invalido="!!error(i, 'lote_id')"
                                    sin-lotes="Sin lotes disponibles en el origen"
                                />
                                <p
                                    v-if="error(i, 'lote_id')"
                                    class="text-xs text-destructive"
                                >
                                    {{ error(i, 'lote_id') }}
                                </p>
                            </td>
                            <td class="px-2 py-2">
                                <Input
                                    v-model="l.cantidad"
                                    type="number"
                                    min="0"
                                    step="any"
                                    class="text-right"
                                    :aria-invalid="
                                        !!error(i, 'cantidad') || excede(l)
                                    "
                                />
                                <p
                                    v-if="error(i, 'cantidad')"
                                    class="text-xs text-destructive"
                                >
                                    {{ error(i, 'cantidad') }}
                                </p>
                                <p
                                    v-else-if="excede(l)"
                                    class="text-xs text-destructive"
                                >
                                    Máximo {{ cant(loteDe(l)!.disponible) }}
                                </p>
                            </td>
                            <td class="px-1 py-2 whitespace-nowrap">
                                <button
                                    type="button"
                                    class="mt-0.5 inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground disabled:opacity-40"
                                    title="Agregar otro lote del producto"
                                    :aria-label="`Agregar otro lote de ${l.producto.nombre}`"
                                    :disabled="libres(l).length < 2"
                                    @click="otroLote(i)"
                                >
                                    <CopyPlus class="size-3.5" />
                                </button>
                                <button
                                    type="button"
                                    class="mt-0.5 inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                    :aria-label="`Quitar ${l.producto.nombre}`"
                                    title="Quitar"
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
                Busca los productos que vas a enviar.
            </div>
        </section>

        <div
            v-if="form.items.length"
            class="sticky bottom-0 z-10 -mx-3 flex flex-wrap items-center justify-end gap-x-4 gap-y-1 border-t bg-background/95 px-4 py-2 backdrop-blur md:-mx-4"
        >
            <span class="text-sm">
                Se envían
                <strong class="tabular-nums">{{ cant(unidades) }}</strong>
                unidades
            </span>
            <Button
                v-if="puedeActual('despachar')"
                type="button"
                size="sm"
                :disabled="bloqueado"
                @click="confirmarDespacho = true"
            >
                <Send /> Guardar y despachar
            </Button>
        </div>
    </form>

    <ConfirmarAccion
        v-model:abierto="confirmarDespacho"
        titulo="¿Despachar la transferencia?"
        texto-confirmar="Despachar"
        :procesando="form.processing"
        @confirmar="((confirmarDespacho = false), guardar(true))"
    >
        Saldrán {{ cant(unidades) }} unidades de
        <strong>{{ origen?.nombre ?? 'el origen' }}</strong> y quedarán en
        tránsito hasta que
        <strong>{{ destino?.nombre ?? 'el destino' }}</strong>
        las reciba.
    </ConfirmarAccion>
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
