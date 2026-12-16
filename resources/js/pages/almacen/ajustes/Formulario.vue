<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import ResumenAjuste from '@/components/almacen/ResumenAjuste.vue';
import EstadoDocumento from '@/components/compras/EstadoDocumento.vue';
import {
    useTecladoDocumento,
    avanzarLinea,
} from '@/composables/useTecladoDocumento';
import CeldaProducto from '@/components/almacen/CeldaProducto.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    SlidersHorizontal,
    Download,
    Lock,
    PackageSearch,
    Printer,
    Save,
    Trash2,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AjusteController from '@/actions/App/Http/Controllers/Almacen/AjusteController';
import LoteController from '@/actions/App/Http/Controllers/Almacen/LoteController';
import { diasHasta, MOTIVOS_AJUSTE } from '@/components/almacen/inventario';
import type { LoteAlmacen } from '@/components/almacen/inventario';
import BuscadorProductos from '@/components/compras/BuscadorProductos.vue';
import SelectorLote from '@/components/almacen/SelectorLote.vue';
import CampoLote from '@/components/compras/CampoLote.vue';
import type { LoteExistente } from '@/components/compras/CampoLote.vue';
import type { ProductoOpcion } from '@/components/compras/requerimientos';
import { Campo, CampoSelect, ConfirmarAccion } from '@/components/maestros';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useCambiosSinGuardar } from '@/composables/useCambiosSinGuardar';
import { cant, fecha } from '@/lib/formato';

type Producto = LoteAlmacen['producto'];
type Linea = {
    producto: Producto;
    lote_id: number | null;
    /** Lotes del producto con stock en el almacén (salidas y "otro"). */
    lotes: LoteAlmacen[];
    cargando?: boolean;
    /** Cantidad que entra o sale (positiva). */
    cantidad: number | string;
    sentido: 'ENTRADA' | 'SALIDA';
    costo_unitario: number | string;
    /* Inventario inicial con lote nuevo */
    numero_lote: string;
    fecha_vencimiento: string;
    loteExistente: boolean;
    /* Inventario físico */
    sistema: number;
    cantidad_fisica: number | string;
    lote?: LoteAlmacen;
};

const props = defineProps<{
    motivoInicial: string;
    almacenes: { id: number; codigo: string; nombre: string }[];
    laboratorios: { id: number; nombre: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Almacén' },
            { title: 'Ajustes', href: AjusteController.index().url },
            { title: 'Nuevo ajuste' },
        ],
    },
});

const form = useForm({
    almacen_id: (props.almacenes.length === 1
        ? props.almacenes[0].id
        : null) as number | null,
    motivo: props.motivoInicial,
    observacion: '',
    items: [] as Linea[],
});

const motivo = computed(() => MOTIVOS_AJUSTE[form.motivo]);
const esSalida = computed(() => !!motivo.value?.salida);
const esInicial = computed(() => form.motivo === 'INVENTARIO_INICIAL');
const esFisico = computed(() => form.motivo === 'INVENTARIO_FISICO');
const esOtro = computed(() => form.motivo === 'OTRO');

/* Cambiar de almacén o de tipo de motivo invalida las líneas cargadas */
const grupo = (m: string) => (MOTIVOS_AJUSTE[m]?.salida ? 'SALIDA' : m);
watch(
    () => [form.almacen_id, grupo(form.motivo)],
    () => {
        form.items = [];
        form.clearErrors();
    },
);

const opcionesAlmacen = computed(() =>
    props.almacenes.map((a) => ({
        value: a.id,
        label: `${a.codigo} — ${a.nombre}`,
    })),
);
const opcionesMotivo = Object.entries(MOTIVOS_AJUSTE).map(([value, m]) => ({
    value,
    label: m.label,
}));
const opcionesLaboratorio = computed(() => [
    { value: '', label: 'Todos los laboratorios' },
    ...props.laboratorios.map((l) => ({
        value: String(l.id),
        label: l.nombre,
    })),
]);

const lotesDelAlmacen = async (
    filtros: Record<string, string | number | undefined>,
): Promise<LoteAlmacen[] | null> => {
    const almacen = form.almacen_id;
    const motivoActual = form.motivo;
    try {
        const r = await fetch(
            LoteController.conStock.url({
                query: { almacen_id: form.almacen_id ?? undefined, ...filtros },
            }),
            { headers: { Accept: 'application/json' } },
        );

        if (!r.ok) throw new Error();
        const datos = await r.json();
        if (almacen !== form.almacen_id || motivoActual !== form.motivo)
            return null;
        return datos as LoteAlmacen[];
    } catch {
        if (almacen === form.almacen_id)
            avisoSinLotes.value =
                'No se pudieron consultar los lotes. Vuelva a cargar o agregue el producto de nuevo.';
        return null;
    }
};

const lineaVacia = (producto: Producto): Linea => ({
    producto,
    lote_id: null,
    lotes: [],
    cantidad: '',
    sentido: esOtro.value ? 'ENTRADA' : 'SALIDA',
    costo_unitario: '',
    numero_lote: '',
    fecha_vencimiento: '',
    loteExistente: false,
    sistema: 0,
    cantidad_fisica: '',
});

const lineaFisica = (l: LoteAlmacen): Linea => ({
    ...lineaVacia(l.producto),
    lote_id: l.lote_id,
    sistema: l.cantidad,
    cantidad_fisica: l.cantidad,
    costo_unitario: l.costo_unitario,
    lote: l,
});

/* Agregar un producto desde el buscador */
const agregar = async (p: ProductoOpcion) => {
    const producto: Producto = {
        id: p.id,
        codigo: p.codigo,
        nombre: p.nombre,
        concentracion: p.concentracion,
        laboratorio: p.laboratorio,
    };

    if (esInicial.value) {
        form.items.push(lineaVacia(producto));

        return;
    }

    if (esFisico.value) {
        const lotes = await lotesDelAlmacen({ producto_id: p.id });
        if (!lotes) return;
        const nuevos = lotes.filter((x) => !ocupados.value.has(x.lote_id));
        form.items.push(...nuevos.map(lineaFisica));
        if (!lotes.length) {
            avisoSinLotes.value = `${p.nombre} no tiene lotes con stock en este almacén.`;
        }

        return;
    }

    form.items.push(lineaVacia(producto));
    const linea = form.items[form.items.length - 1];
    linea.cargando = true;
    try {
        const datos = await lotesDelAlmacen({ producto_id: p.id });
        if (!datos) {
            form.items = form.items.filter((l) => l !== linea);
            return;
        }
        linea.lotes = datos;
        linea.lote_id = libres(linea)[0]?.lote_id ?? null;
    } finally {
        linea.cargando = false;
    }
};
const avisoSinLotes = ref('');

/** Lotes elegidos en las demás líneas. */
const ocupados = computed(() => new Set(form.items.map((l) => l.lote_id)));
const libres = (l: Linea) =>
    l.lotes.filter(
        (x) => x.lote_id === l.lote_id || !ocupados.value.has(x.lote_id),
    );
const loteDe = (l: Linea) =>
    l.lote ?? l.lotes.find((x) => x.lote_id === l.lote_id);

const quitar = (i: number) => form.items.splice(i, 1);

/* Inventario inicial: lote existente completa y bloquea el vencimiento */
const alElegirLote = (l: Linea, lote: LoteExistente | null) => {
    if (lote) {
        l.fecha_vencimiento = lote.fecha_vencimiento;
    } else if (l.loteExistente) {
        l.fecha_vencimiento = '';
    }
    l.lote_id = lote?.id ?? null;
    l.loteExistente = !!lote;
};

/* Inventario físico y "vencido": carga de lotes del almacén */
const filtroToma = ref({ q: '', laboratorio_id: '' });
const cargando = ref(false);
const cargarLotes = async (soloVencidos = false) => {
    if (!form.almacen_id) {
        return;
    }
    cargando.value = true;
    try {
        const datos = await lotesDelAlmacen(
            soloVencidos
                ? {}
                : {
                      q: filtroToma.value.q || undefined,
                      laboratorio_id:
                          filtroToma.value.laboratorio_id || undefined,
                  },
        );
        if (!datos) return;
        const lotes = datos.filter(
            (x) =>
                (!soloVencidos || diasHasta(x.fecha_vencimiento) < 0) &&
                !ocupados.value.has(x.lote_id),
        );
        if (soloVencidos) {
            form.items.push(
                ...lotes.map((x) => ({
                    ...lineaVacia(x.producto),
                    lote_id: x.lote_id,
                    lotes: [x],
                    cantidad: x.cantidad,
                })),
            );
        } else {
            form.items.push(...lotes.map(lineaFisica));
        }
        avisoSinLotes.value = lotes.length
            ? ''
            : soloVencidos
              ? 'No hay lotes vencidos con stock en este almacén.'
              : 'No se encontraron más lotes con stock para esos filtros.';
    } finally {
        cargando.value = false;
    }
};

const hojaConteo = computed(() =>
    form.almacen_id
        ? AjusteController.hojaConteo.url({
              query: {
                  almacen_id: form.almacen_id,
                  q: filtroToma.value.q || undefined,
                  laboratorio_id: filtroToma.value.laboratorio_id || undefined,
              },
          })
        : null,
);

/* Diferencia y valor de cada línea */
const diferencia = (l: Linea): number => {
    if (esFisico.value) {
        return l.cantidad_fisica === ''
            ? 0
            : Number(l.cantidad_fisica) - l.sistema;
    }
    const c = Number(l.cantidad || 0);

    return esInicial.value || (esOtro.value && l.sentido === 'ENTRADA')
        ? c
        : -c;
};
const costoDe = (l: Linea): number =>
    diferencia(l) > 0 && l.costo_unitario !== ''
        ? Number(l.costo_unitario)
        : (loteDe(l)?.costo_unitario ?? Number(l.costo_unitario || 0));
const excede = (l: Linea) => {
    const lote = loteDe(l);

    return (
        !esFisico.value &&
        !esInicial.value &&
        !!lote &&
        diferencia(l) < 0 &&
        -diferencia(l) > lote.cantidad + 0.0005
    );
};

const resumen = computed(() => {
    let entran = 0;
    let salen = 0;
    let valor = 0;
    let conDiferencia = 0;
    for (const l of form.items) {
        const d = diferencia(l);
        if (d > 0) {
            entran += d;
        } else {
            salen -= d;
        }
        if (Math.abs(d) > 0.0005) {
            conDiferencia++;
        }
        valor += d * costoDe(l);
    }

    return { entran, salen, valor, conDiferencia };
});

const errores = computed(
    () => form.errors as Record<string, string | undefined>,
);
const error = (i: number, ...campos: string[]) =>
    campos.map((c) => errores.value[`items.${i}.${c}`]).find(Boolean);

const bloqueado = computed(
    () =>
        form.processing ||
        !form.items.length ||
        cargando.value ||
        form.items.some((l) => l.cargando),
);
const guardar = () =>
    !bloqueado.value &&
    form
        .transform((d) => ({
            almacen_id: d.almacen_id,
            motivo: d.motivo,
            observacion: d.observacion,
            items: d.items.map((l) => {
                if (esFisico.value) {
                    return {
                        lote_id: l.lote_id,
                        cantidad_fisica: l.cantidad_fisica,
                    };
                }
                if (esInicial.value) {
                    return {
                        lote_id: l.lote_id,
                        producto_id: l.producto.id,
                        numero_lote: l.numero_lote,
                        fecha_vencimiento: l.fecha_vencimiento,
                        diferencia: l.cantidad === '' ? '' : diferencia(l),
                        costo_unitario: l.costo_unitario,
                    };
                }

                return {
                    lote_id: l.lote_id,
                    diferencia: l.cantidad === '' ? '' : diferencia(l),
                    costo_unitario: esOtro.value ? l.costo_unitario : '',
                };
            }),
        }))
        .submit(AjusteController.store(), { preserveScroll: true });

const salida = useCambiosSinGuardar(
    () => form.items.length > 0 && !form.processing && !form.wasSuccessful,
);
const teclaDocumento = useTecladoDocumento(() => form.errors);
</script>

<template>
    <Head title="Nuevo ajuste de inventario" />
    <form
        ref="documento"
        @keydown.capture="teclaDocumento"
        class="compacto flex flex-1 flex-col gap-3 p-3 md:p-4"
        novalidate
        @submit.prevent="guardar"
    >
        <EstadoDocumento :errores="form.errors" :producto="!!form.almacen_id" />
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
                <div
                    class="flex size-8 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                >
                    <SlidersHorizontal class="size-4" />
                </div>
                <div>
                    <h1
                        class="text-base leading-tight font-semibold tracking-tight"
                    >
                        Nuevo ajuste de inventario
                    </h1>
                    <p class="text-xs text-muted-foreground">
                        Queda por aprobar: el stock cambia cuando otra persona
                        lo aprueba
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="AjusteController.index()">Cancelar</Link>
                </Button>
                <Button type="submit" size="sm" :disabled="bloqueado">
                    <Spinner v-if="form.processing" />
                    <Save v-else />
                    Registrar ajuste
                </Button>
            </div>
        </div>

        <section class="rounded-lg border bg-card shadow-xs">
            <header class="border-b px-4 py-2.5">
                <h2 class="text-sm font-semibold">Datos del ajuste</h2>
            </header>
            <div class="grid grid-cols-12 gap-3 p-4">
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
                        :invalido="!!form.errors.almacen_id"
                    />
                </Campo>
                <Campo
                    label="Motivo"
                    requerido
                    :error="form.errors.motivo"
                    :ayuda="motivo?.ayuda"
                    class="col-span-12 sm:col-span-6 lg:col-span-4"
                >
                    <CampoSelect
                        v-model="form.motivo"
                        :opciones="opcionesMotivo"
                    />
                </Campo>
                <Campo
                    label="Observación"
                    :requerido="esOtro"
                    :error="form.errors.observacion"
                    class="col-span-12 lg:col-span-5"
                >
                    <Input
                        v-model="form.observacion"
                        maxlength="255"
                        :aria-invalid="!!form.errors.observacion"
                        :placeholder="
                            esFisico
                                ? 'Ej.: inventario de cierre de diciembre'
                                : ''
                        "
                    />
                </Campo>
            </div>
        </section>

        <section class="rounded-lg border bg-card shadow-xs">
            <header
                class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5"
            >
                <h2 class="text-sm font-semibold">
                    {{ esFisico ? 'Conteo por lote' : 'Lotes' }}
                    <span class="font-normal text-muted-foreground"
                        >({{ form.items.length }})</span
                    >
                </h2>
                <p v-if="form.errors.items" class="text-xs text-destructive">
                    {{ form.errors.items }}
                </p>
            </header>

            <div
                v-if="!form.almacen_id"
                class="p-3 text-sm text-muted-foreground"
            >
                Elige el almacén para agregar lotes.
            </div>
            <div v-else class="flex flex-wrap items-center gap-2 border-b p-3">
                <template v-if="esFisico">
                    <Input
                        v-model="filtroToma.q"
                        placeholder="Producto, código o lote (opcional)"
                        class="w-64"
                        @keydown.enter.prevent="cargarLotes()"
                    />
                    <CampoSelect
                        v-model="filtroToma.laboratorio_id"
                        :opciones="opcionesLaboratorio"
                        class="w-52"
                    />
                    <Button
                        type="button"
                        size="sm"
                        variant="secondary"
                        :disabled="cargando"
                        @click="cargarLotes()"
                    >
                        <Spinner v-if="cargando" />
                        <Download v-else />
                        Cargar lotes
                    </Button>
                    <Button
                        v-if="puedeActual('exportar') && hojaConteo"
                        type="button"
                        size="sm"
                        variant="outline"
                        as-child
                    >
                        <a :href="hojaConteo" target="_blank" rel="noopener">
                            <Printer /> Hoja de conteo
                        </a>
                    </Button>
                    <span class="text-xs text-muted-foreground">
                        o agrega un producto:
                    </span>
                </template>
                <div class="min-w-64 flex-1">
                    <BuscadorProductos
                        :almacen-id="form.almacen_id"
                        :agregados="
                            esFisico ? form.items.map((l) => l.producto.id) : []
                        "
                        placeholder="Buscar producto por nombre o código…"
                        @elegir="agregar"
                    />
                </div>
                <Button
                    v-if="form.motivo === 'VENCIDO'"
                    type="button"
                    size="sm"
                    variant="secondary"
                    :disabled="cargando"
                    @click="cargarLotes(true)"
                >
                    <Spinner v-if="cargando" />
                    <Download v-else />
                    Cargar lotes vencidos
                </Button>
                <p
                    v-if="avisoSinLotes"
                    class="w-full text-xs text-amber-600 dark:text-amber-400"
                >
                    {{ avisoSinLotes }}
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
                            <template v-if="esFisico">
                                <th class="w-36 px-2 py-2 text-left">Lote</th>
                                <th class="w-24 px-2 py-2 text-right">
                                    Sistema
                                </th>
                                <th class="w-28 px-2 py-2 text-right">
                                    Contado
                                </th>
                                <th class="w-24 px-2 py-2 text-right">
                                    Diferencia
                                </th>
                            </template>
                            <template v-else-if="esInicial">
                                <th class="w-36 px-2 py-2 text-left">Lote</th>
                                <th class="w-40 px-2 py-2 text-left">Vence</th>
                                <th class="w-28 px-2 py-2 text-right">
                                    Cantidad
                                </th>
                                <th class="w-28 px-2 py-2 text-right">
                                    Costo unit.
                                </th>
                            </template>
                            <template v-else>
                                <th class="w-80 px-2 py-2 text-left">Lote</th>
                                <th
                                    v-if="esOtro"
                                    class="w-28 px-2 py-2 text-left"
                                >
                                    Tipo
                                </th>
                                <th class="w-28 px-2 py-2 text-right">
                                    {{ esSalida ? 'Retirar' : 'Cantidad' }}
                                </th>
                                <th
                                    v-if="esOtro"
                                    class="w-28 px-2 py-2 text-right"
                                >
                                    Costo unit.
                                </th>
                            </template>
                            <th class="w-10" />
                        </tr>
                    </thead>
                    <tbody @keydown.enter="avanzarLinea">
                        <tr
                            v-for="(l, i) in form.items"
                            :key="i"
                            class="border-t align-top"
                            :class="{
                                'bg-amber-50/50 dark:bg-amber-950/20':
                                    esFisico &&
                                    Math.abs(diferencia(l)) > 0.0005,
                            }"
                        >
                            <td class="px-3 py-2">
                                <CeldaProducto :producto="l.producto" />
                            </td>

                            <!-- Inventario físico -->
                            <template v-if="esFisico">
                                <td class="px-2 py-2 pt-3">
                                    <span class="font-mono text-xs">{{
                                        l.lote?.numero_lote
                                    }}</span>
                                    <p
                                        class="text-[11px] text-muted-foreground"
                                    >
                                        Vence
                                        {{ fecha(l.lote?.fecha_vencimiento) }}
                                    </p>
                                </td>
                                <td
                                    class="px-2 py-2 pt-3 text-right text-muted-foreground tabular-nums"
                                >
                                    {{ cant(l.sistema) }}
                                </td>
                                <td class="px-2 py-2">
                                    <Input
                                        v-model="l.cantidad_fisica"
                                        type="number"
                                        min="0"
                                        step="any"
                                        class="text-right"
                                        :aria-invalid="
                                            !!error(i, 'cantidad_fisica')
                                        "
                                    />
                                    <p
                                        v-if="error(i, 'cantidad_fisica')"
                                        class="text-xs text-destructive"
                                    >
                                        {{ error(i, 'cantidad_fisica') }}
                                    </p>
                                </td>
                                <td
                                    class="px-2 py-2 pt-3 text-right font-medium tabular-nums"
                                    :class="
                                        diferencia(l) > 0.0005
                                            ? 'text-emerald-600 dark:text-emerald-400'
                                            : diferencia(l) < -0.0005
                                              ? 'text-destructive'
                                              : 'text-muted-foreground'
                                    "
                                >
                                    {{ diferencia(l) > 0 ? '+' : ''
                                    }}{{ cant(diferencia(l)) }}
                                </td>
                            </template>

                            <!-- Inventario inicial -->
                            <template v-else-if="esInicial">
                                <td class="px-2 py-2">
                                    <CampoLote
                                        v-model="l.numero_lote"
                                        :producto-id="l.producto.id"
                                        :invalido="
                                            !!error(i, 'numero_lote', 'lote_id')
                                        "
                                        @existente="alElegirLote(l, $event)"
                                    />
                                    <p
                                        v-if="l.loteExistente"
                                        class="mt-0.5 flex items-center gap-1 text-[11px] text-muted-foreground"
                                    >
                                        <Lock class="size-3" /> Lote existente
                                    </p>
                                    <p
                                        v-if="
                                            error(i, 'numero_lote', 'lote_id')
                                        "
                                        class="text-xs text-destructive"
                                    >
                                        {{ error(i, 'numero_lote', 'lote_id') }}
                                    </p>
                                </td>
                                <td class="px-2 py-2">
                                    <Input
                                        v-model="l.fecha_vencimiento"
                                        type="date"
                                        :disabled="l.loteExistente"
                                        :aria-invalid="
                                            !!error(i, 'fecha_vencimiento')
                                        "
                                    />
                                    <p
                                        v-if="error(i, 'fecha_vencimiento')"
                                        class="text-xs text-destructive"
                                    >
                                        {{ error(i, 'fecha_vencimiento') }}
                                    </p>
                                </td>
                                <td class="px-2 py-2">
                                    <Input
                                        v-model="l.cantidad"
                                        type="number"
                                        min="0"
                                        step="any"
                                        class="text-right"
                                        :aria-invalid="!!error(i, 'diferencia')"
                                    />
                                    <p
                                        v-if="error(i, 'diferencia')"
                                        class="text-xs text-destructive"
                                    >
                                        {{ error(i, 'diferencia') }}
                                    </p>
                                </td>
                                <td class="px-2 py-2">
                                    <Input
                                        v-model="l.costo_unitario"
                                        type="number"
                                        min="0"
                                        step="any"
                                        class="text-right"
                                        placeholder="Promedio"
                                        :aria-invalid="
                                            !!error(i, 'costo_unitario')
                                        "
                                    />
                                    <p
                                        v-if="error(i, 'costo_unitario')"
                                        class="text-xs text-destructive"
                                    >
                                        {{ error(i, 'costo_unitario') }}
                                    </p>
                                </td>
                            </template>

                            <!-- Salidas y otro -->
                            <template v-else>
                                <td class="px-2 py-2">
                                    <SelectorLote
                                        v-model="l.lote_id"
                                        :lotes="l.lotes"
                                        :ocupados="ocupados"
                                        :cargando="l.cargando"
                                        :invalido="!!error(i, 'lote_id')"
                                    />
                                    <template v-if="!l.cargando">
                                        <p
                                            v-if="
                                                loteDe(l) &&
                                                diasHasta(
                                                    loteDe(l)!
                                                        .fecha_vencimiento,
                                                ) < 0
                                            "
                                            class="mt-0.5 flex items-center gap-1 text-[11px] text-destructive"
                                        >
                                            <AlertTriangle class="size-3" />
                                            Lote vencido
                                        </p>
                                    </template>
                                    <p
                                        v-if="error(i, 'lote_id')"
                                        class="text-xs text-destructive"
                                    >
                                        {{ error(i, 'lote_id') }}
                                    </p>
                                </td>
                                <td v-if="esOtro" class="px-2 py-2">
                                    <CampoSelect
                                        v-model="l.sentido"
                                        :opciones="[
                                            {
                                                value: 'ENTRADA',
                                                label: 'Entrada',
                                            },
                                            {
                                                value: 'SALIDA',
                                                label: 'Salida',
                                            },
                                        ]"
                                    />
                                </td>
                                <td class="px-2 py-2">
                                    <Input
                                        v-model="l.cantidad"
                                        type="number"
                                        min="0"
                                        step="any"
                                        class="text-right"
                                        :aria-invalid="
                                            !!error(i, 'diferencia') ||
                                            excede(l)
                                        "
                                    />
                                    <p
                                        v-if="error(i, 'diferencia')"
                                        class="text-xs text-destructive"
                                    >
                                        {{ error(i, 'diferencia') }}
                                    </p>
                                    <p
                                        v-else-if="excede(l)"
                                        class="text-xs text-destructive"
                                    >
                                        Máximo {{ cant(loteDe(l)!.cantidad) }}
                                    </p>
                                </td>
                                <td v-if="esOtro" class="px-2 py-2">
                                    <Input
                                        v-model="l.costo_unitario"
                                        type="number"
                                        min="0"
                                        step="any"
                                        class="text-right"
                                        :disabled="l.sentido === 'SALIDA'"
                                        :placeholder="
                                            loteDe(l)
                                                ? String(
                                                      loteDe(l)!.costo_unitario,
                                                  )
                                                : 'Promedio'
                                        "
                                    />
                                </td>
                            </template>

                            <td class="px-1 py-2">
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
                {{
                    esFisico
                        ? 'Carga los lotes del almacén (puedes filtrar por laboratorio) y anota lo contado.'
                        : esInicial
                          ? 'Busca los productos que ingresan con su lote, vencimiento y costo.'
                          : 'Busca los productos y elige de qué lote se ajusta.'
                }}
            </div>
        </section>

        <div
            v-if="form.items.length"
            class="sticky bottom-0 z-10 -mx-3 flex flex-wrap items-center justify-end gap-x-4 gap-y-1 border-t bg-background/95 px-4 py-2 backdrop-blur md:-mx-4"
        >
            <ResumenAjuste
                :es-fisico="esFisico"
                :motivo="motivo"
                :total="form.items.length"
                :sin-contar="
                    form.items.filter((l) => l.cantidad_fisica === '').length
                "
                :resumen="resumen"
            />
            <Button type="submit" size="sm" :disabled="bloqueado">
                <Spinner v-if="form.processing" />
                <Save v-else />
                Registrar ajuste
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
