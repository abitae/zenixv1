<script setup lang="ts">
import { puedeActual, puede } from '@/lib/permisos';
import { Link, router } from '@inertiajs/vue3';
import { PackageCheck, Printer, ShoppingCart, X } from '@lucide/vue';
import RecepcionController from '@/actions/App/Http/Controllers/Almacen/RecepcionController';
import { computed, ref } from 'vue';
import OrdenCompraController from '@/actions/App/Http/Controllers/Compras/OrdenCompraController';
import RequerimientoController from '@/actions/App/Http/Controllers/Compras/RequerimientoController';
import { condicionPago, ESTADOS_OC } from '@/components/compras/requerimientos';
import type { OrdenCompraResumen } from '@/components/compras/requerimientos';
import {
    BarraFiltros,
    BotonExportar,
    CampoSelect,
    Etiqueta,
    FiltroFechas,
    PaginaMaestro,
    Paginacion,
    PestanasEstado,
    TablaDatos,
    VacioListado,
} from '@/components/maestros';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import VistaPreviaPdf from '@/components/VistaPreviaPdf.vue';
import { useListado } from '@/composables/useListado';
import { fecha, num } from '@/lib/formato';
import type { Columna, FiltrosBase, Paginado } from '@/types/maestros';

type Fila = {
    id: number;
    numero: string;
    fecha: string;
    fecha_entrega: string | null;
    condicion_pago: string | null;
    total: string;
    estado: OrdenCompraResumen['estado'];
    observacion: string | null;
    proveedor: { id: number; numero_documento: string; razon_social: string };
    almacen: { id: number; codigo: string; nombre: string };
    moneda: { id: number; codigo: string; simbolo: string };
    solicitud_cotizacion: { id: number; numero: string } | null;
    usuario: { id: number; name: string } | null;
    detalles_count: number;
    compras_count: number;
    cantidad_total: string | null;
    cantidad_recibida_total: string | null;
};

type Total = {
    codigo: string;
    simbolo: string;
    documentos: number;
    total: number;
    saldo?: number;
};

const props = defineProps<{
    registros: Paginado<Fila>;
    totales: Total[];
    filtros: FiltrosBase & {
        proveedor_id: string;
        entrega: string;
        almacen_id: string;
        desde: string;
        hasta: string;
    };
    conteo: Record<string, number>;
    proveedores: { id: number; razon_social: string }[];
    almacenes: { id: number; codigo: string; nombre: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Compras' },
            {
                title: 'Órdenes de compra',
                href: OrdenCompraController.index().url,
            },
        ],
    },
});

const { filtros, ordenar, irA, hayFiltros, restablecer } = useListado(
    props.filtros,
);

const total = computed(() =>
    Object.values(props.conteo).reduce((a, b) => a + Number(b), 0),
);
const pestanas = computed(() => [
    { valor: '', label: 'Todas', cantidad: total.value },
    {
        valor: 'POR_RECIBIR',
        label: 'Por recibir',
        cantidad:
            Number(props.conteo.APROBADA ?? 0) +
            Number(props.conteo.PARCIAL ?? 0),
    },
    ...(Object.keys(ESTADOS_OC) as OrdenCompraResumen['estado'][]).map((e) => ({
        valor: e,
        label: ESTADOS_OC[e].label,
        cantidad: Number(props.conteo[e] ?? 0),
    })),
]);

const filtroProveedor = computed(() => [
    { value: '', label: 'Todos los proveedores' },
    ...props.proveedores.map((p) => ({
        value: String(p.id),
        label: p.razon_social,
    })),
]);
const filtroAlmacen = computed(() => [
    { value: '', label: 'Todas las sucursales' },
    ...props.almacenes.map((a) => ({ value: String(a.id), label: a.nombre })),
]);

/** Porcentaje recibido (0–100) según cantidades de las líneas. */
const avance = (f: Fila) => {
    const pedido = Number(f.cantidad_total ?? 0);

    return pedido > 0
        ? Math.min(100, (Number(f.cantidad_recibida_total ?? 0) / pedido) * 100)
        : 0;
};

const hoy = new Date().toISOString().slice(0, 10);
const entregaVencida = (f: Fila) =>
    !!f.fecha_entrega &&
    f.fecha_entrega.slice(0, 10) < hoy &&
    ['BORRADOR', 'APROBADA', 'PARCIAL'].includes(f.estado);

/* Vista previa del PDF */
const pdfAbierto = ref(false);
const pdfFila = ref<Fila | null>(null);
const abrir = (f: Fila) => router.visit(OrdenCompraController.show(f.id));
const imprimir = (f: Fila) => {
    pdfFila.value = f;
    pdfAbierto.value = true;
};

const columnas: Columna[] = [
    { key: 'numero', label: 'Número', sortable: true, class: 'w-32' },
    { key: 'fecha', label: 'Emisión', sortable: true, class: 'w-24' },
    { key: 'proveedor', label: 'Proveedor' },
    { key: 'requerimiento', label: 'Requerimiento', class: 'w-32' },
    { key: 'condicion', label: 'Condición', class: 'w-32' },
    { key: 'fecha_entrega', label: 'Entrega', sortable: true, class: 'w-24' },
    { key: 'recepcion', label: 'Recepción', class: 'w-36' },
    {
        key: 'total',
        label: 'Total',
        sortable: true,
        align: 'right',
        class: 'w-32',
    },
    { key: 'estado', label: 'Estado', sortable: true, class: 'w-36' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Órdenes de compra"
        descripcion="Órdenes emitidas a proveedores y su estado de aprobación y recepción"
        :icono="ShoppingCart"
    >
        <template #acciones>
            <BotonExportar />
        </template>

        <PestanasEstado v-model="filtros.estado" :pestanas="pestanas" />

        <BarraFiltros
            v-model:q="filtros.q"
            :con-estado="false"
            :limpiable="hayFiltros"
            @limpiar="restablecer"
            placeholder="Número, proveedor, RUC o requerimiento…"
        >
            <CampoSelect
                v-model="filtros.proveedor_id"
                :opciones="filtroProveedor"
                class="w-52 bg-background"
            />
            <CampoSelect
                v-model="filtros.almacen_id"
                :opciones="filtroAlmacen"
                class="w-44 bg-background"
            />
            <FiltroFechas
                v-model:desde="filtros.desde"
                v-model:hasta="filtros.hasta"
            />
            <button
                v-if="filtros.entrega === 'vencida'"
                type="button"
                class="inline-flex h-7 items-center gap-1 rounded-full border border-red-200 bg-red-50 px-2.5 text-xs font-medium text-red-700 hover:bg-red-100 dark:border-red-900 dark:bg-red-950/50 dark:text-red-400"
                title="Quitar filtro"
                @click="filtros.entrega = ''"
            >
                Entrega vencida <X class="size-3" />
            </button>
        </BarraFiltros>

        <TablaDatos
            :columnas="columnas"
            :filas="registros.data"
            :sort="filtros.sort"
            :dir="filtros.dir"
            :fila-clase="
                (f) => (f.estado === 'ANULADA' ? 'opacity-60' : undefined)
            "
            @ordenar="ordenar"
            @fila="abrir"
        >
            <template #cell-numero="{ fila }">
                <span class="font-mono text-xs font-medium">{{
                    fila.numero
                }}</span>
            </template>
            <template #cell-fecha="{ fila }">{{ fecha(fila.fecha) }}</template>
            <template #cell-proveedor="{ fila }">
                <div class="line-clamp-1 font-medium">
                    {{ fila.proveedor.razon_social }}
                </div>
                <p class="text-xs text-muted-foreground">
                    <span class="font-mono">{{
                        fila.proveedor.numero_documento
                    }}</span>
                    · {{ fila.almacen.nombre }}
                </p>
            </template>
            <template #cell-requerimiento="{ fila }">
                <Link
                    v-if="fila.solicitud_cotizacion"
                    :href="
                        RequerimientoController.show(
                            fila.solicitud_cotizacion.id,
                        )
                    "
                    class="font-mono text-xs text-primary hover:underline"
                    @click.stop
                    >{{ fila.solicitud_cotizacion.numero }}</Link
                >
                <span v-else class="text-xs text-muted-foreground">—</span>
            </template>
            <template #cell-condicion="{ fila }">
                <span class="text-xs">{{
                    condicionPago(fila.condicion_pago)
                }}</span>
            </template>
            <template #cell-fecha_entrega="{ fila }">
                <span
                    :class="
                        entregaVencida(fila)
                            ? 'font-medium text-destructive'
                            : 'text-muted-foreground'
                    "
                    >{{ fecha(fila.fecha_entrega) }}</span
                >
            </template>
            <template #cell-recepcion="{ fila }">
                <div class="flex items-center gap-2 text-xs">
                    <span class="w-9 text-right tabular-nums"
                        >{{ Math.round(avance(fila)) }}%</span
                    >
                    <div
                        class="h-1.5 flex-1 overflow-hidden rounded-full bg-muted"
                    >
                        <div
                            class="h-full rounded-full"
                            :class="
                                avance(fila) >= 100
                                    ? 'bg-emerald-500'
                                    : 'bg-primary'
                            "
                            :style="{ width: `${avance(fila)}%` }"
                        />
                    </div>
                </div>
                <p class="text-[11px] text-muted-foreground">
                    {{ fila.detalles_count }} líneas ·
                    {{ fila.compras_count }} comprobantes
                </p>
            </template>
            <template #cell-total="{ fila }">
                <span class="font-semibold tabular-nums"
                    >{{ fila.moneda.simbolo }} {{ num(fila.total) }}</span
                >
            </template>
            <template #cell-estado="{ fila }">
                <Etiqueta :tono="ESTADOS_OC[fila.estado]?.tono ?? 'gris'">{{
                    ESTADOS_OC[fila.estado]?.label ?? fila.estado
                }}</Etiqueta>
            </template>
            <template #acciones="{ fila }">
                <div
                    class="inline-flex items-center gap-0.5 opacity-70 transition-opacity group-hover/fila:opacity-100"
                >
                    <Tooltip
                        v-if="
                            puede('almacen.recepciones.crear') &&
                            ['APROBADA', 'PARCIAL'].includes(fila.estado)
                        "
                    >
                        <TooltipTrigger as-child>
                            <Link
                                :href="
                                    RecepcionController.create({
                                        query: { orden: fila.id },
                                    })
                                "
                                class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                                :aria-label="`Recibir mercadería de ${fila.numero}`"
                            >
                                <PackageCheck class="size-3.5" />
                            </Link>
                        </TooltipTrigger>
                        <TooltipContent>Recibir mercadería</TooltipContent>
                    </Tooltip>
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <button
                                v-if="puedeActual('exportar')"
                                type="button"
                                class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                                :aria-label="`Imprimir ${fila.numero}`"
                                @click.stop="imprimir(fila)"
                            >
                                <Printer class="size-3.5" />
                            </button>
                        </TooltipTrigger>
                        <TooltipContent>Ver / imprimir</TooltipContent>
                    </Tooltip>
                </div>
            </template>
            <template #vacio>
                <VacioListado
                    mensaje="No hay órdenes de compra en este periodo."
                    :ampliable="!!(filtros.desde || filtros.hasta)"
                    @ampliar="((filtros.desde = ''), (filtros.hasta = ''))"
                />
            </template>
            <template #pie>
                <tr v-for="t in totales" :key="t.codigo">
                    <td
                        colspan="7"
                        class="px-3 py-1.5 text-right text-xs text-muted-foreground"
                    >
                        Total {{ t.codigo }} ({{ t.documentos }} órdenes
                        vigentes)
                    </td>
                    <td
                        class="px-3 py-1.5 text-right font-semibold tabular-nums"
                    >
                        {{ t.simbolo }} {{ num(t.total) }}
                    </td>
                    <td colspan="2" />
                </tr>
            </template>
        </TablaDatos>

        <Paginacion
            v-model:por-pagina="filtros.per_page"
            :paginado="registros"
            @ir="irA"
        />

        <template #dialogos>
            <VistaPreviaPdf
                v-model:abierto="pdfAbierto"
                :titulo="`Orden de compra ${pdfFila?.numero ?? ''}`"
                :url="
                    pdfFila ? OrdenCompraController.pdf(pdfFila.id).url : null
                "
            />
        </template>
    </PaginaMaestro>
</template>
