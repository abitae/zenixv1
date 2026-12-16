<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Eye, FileSpreadsheet } from '@lucide/vue';
import { computed } from 'vue';
import CotizacionCompraController from '@/actions/App/Http/Controllers/Compras/CotizacionCompraController';
import RequerimientoController from '@/actions/App/Http/Controllers/Compras/RequerimientoController';
import { condicionPago } from '@/components/compras/requerimientos';
import type { Tono } from '@/components/compras/requerimientos';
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
import { useListado } from '@/composables/useListado';
import { fecha, num } from '@/lib/formato';
import type { Columna, FiltrosBase, Paginado } from '@/types/maestros';

type Resultado = 'EN_EVALUACION' | 'GANADORA' | 'NO_ADJUDICADA' | 'ANULADA';

type Fila = {
    id: number;
    numero_proveedor: string | null;
    fecha: string;
    valida_hasta: string | null;
    condicion_pago: string | null;
    dias_entrega: number | null;
    total: string;
    resultado: Resultado;
    ofertados_count: number;
    ganados_count: number;
    items_count: number;
    solicitud: {
        id: number;
        numero: string;
        estado: string;
        observacion: string | null;
        almacen: { id: number; codigo: string; nombre: string };
    };
    proveedor: { id: number; numero_documento: string; razon_social: string };
    moneda: { id: number; codigo: string; simbolo: string };
};

const props = defineProps<{
    registros: Paginado<Fila>;
    filtros: FiltrosBase & {
        proveedor_id: string;
        desde: string;
        hasta: string;
    };
    conteo: Record<string, number>;
    proveedores: { id: number; razon_social: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Compras' },
            {
                title: 'Cotizaciones',
                href: CotizacionCompraController.index().url,
            },
        ],
    },
});

const { filtros, ordenar, irA, hayFiltros, restablecer } = useListado(
    props.filtros,
);

const RESULTADOS: Record<Resultado, { label: string; tono: Tono }> = {
    EN_EVALUACION: { label: 'En evaluación', tono: 'ambar' },
    GANADORA: { label: 'Ganadora', tono: 'verde' },
    NO_ADJUDICADA: { label: 'No adjudicada', tono: 'gris' },
    ANULADA: { label: 'Anulada', tono: 'rojo' },
};

const pestanas = computed(() => [
    { valor: '', label: 'Todas', cantidad: Number(props.conteo[''] ?? 0) },
    ...(Object.keys(RESULTADOS) as Resultado[]).map((r) => ({
        valor: r,
        label: RESULTADOS[r].label,
        cantidad: Number(props.conteo[r] ?? 0),
    })),
]);

const filtroProveedor = computed(() => [
    { value: '', label: 'Todos los proveedores' },
    ...props.proveedores.map((p) => ({
        value: String(p.id),
        label: p.razon_social,
    })),
]);

const hoy = new Date().toISOString().slice(0, 10);
const vencida = (f: Fila) =>
    !!f.valida_hasta &&
    f.valida_hasta.slice(0, 10) < hoy &&
    f.resultado === 'EN_EVALUACION';

const verEnRequerimiento = (f: Fila) =>
    RequerimientoController.show(f.solicitud.id, {
        query: { pestana: 'cotizaciones' },
    });
const abrir = (f: Fila) => router.visit(verEnRequerimiento(f));

const columnas: Columna[] = [
    { key: 'fecha', label: 'Fecha', sortable: true, class: 'w-24' },
    { key: 'proveedor', label: 'Proveedor' },
    { key: 'requerimiento', label: 'Requerimiento', class: 'w-56' },
    { key: 'condiciones', label: 'Condiciones', class: 'w-36' },
    { key: 'cobertura', label: 'Productos', class: 'w-36' },
    {
        key: 'valida_hasta',
        label: 'Válida hasta',
        sortable: true,
        class: 'w-24',
    },
    {
        key: 'total',
        label: 'Total',
        sortable: true,
        align: 'right',
        class: 'w-32',
    },
    { key: 'resultado', label: 'Resultado', class: 'w-32' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Cotizaciones"
        descripcion="Ofertas recibidas de los proveedores en todos los requerimientos y su resultado en la adjudicación"
        :icono="FileSpreadsheet"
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
            placeholder="Proveedor, RUC, N° de cotización o requerimiento…"
        >
            <CampoSelect
                v-model="filtros.proveedor_id"
                :opciones="filtroProveedor"
                class="w-52 bg-background"
            />
            <FiltroFechas
                v-model:desde="filtros.desde"
                v-model:hasta="filtros.hasta"
            />
        </BarraFiltros>

        <TablaDatos
            :columnas="columnas"
            :filas="registros.data"
            :sort="filtros.sort"
            :dir="filtros.dir"
            :fila-clase="
                (f) => (f.resultado === 'ANULADA' ? 'opacity-60' : undefined)
            "
            @ordenar="ordenar"
            @fila="abrir"
        >
            <template #cell-fecha="{ fila }">{{ fecha(fila.fecha) }}</template>
            <template #cell-proveedor="{ fila }">
                <div class="line-clamp-1 font-medium">
                    {{ fila.proveedor.razon_social }}
                </div>
                <p class="text-xs text-muted-foreground">
                    <span class="font-mono">{{
                        fila.proveedor.numero_documento
                    }}</span>
                    <template v-if="fila.numero_proveedor">
                        · Cot. N° {{ fila.numero_proveedor }}</template
                    >
                </p>
            </template>
            <template #cell-requerimiento="{ fila }">
                <Link
                    :href="verEnRequerimiento(fila)"
                    class="font-mono text-xs font-medium text-primary hover:underline"
                    >{{ fila.solicitud.numero }}</Link
                >
                <p class="line-clamp-1 text-xs text-muted-foreground">
                    {{
                        fila.solicitud.observacion ||
                        fila.solicitud.almacen.nombre
                    }}
                </p>
            </template>
            <template #cell-condiciones="{ fila }">
                <div class="text-xs">
                    {{ condicionPago(fila.condicion_pago) }}
                </div>
                <p class="text-[11px] text-muted-foreground">
                    {{
                        fila.dias_entrega !== null
                            ? `Entrega en ${fila.dias_entrega} días`
                            : 'Entrega sin indicar'
                    }}
                </p>
            </template>
            <template #cell-cobertura="{ fila }">
                <div class="text-xs tabular-nums">
                    Ofertó {{ fila.ofertados_count }} de {{ fila.items_count }}
                </div>
                <p
                    v-if="fila.ganados_count"
                    class="text-[11px] font-medium text-emerald-700 tabular-nums dark:text-emerald-400"
                >
                    Ganó {{ fila.ganados_count }}
                </p>
            </template>
            <template #cell-valida_hasta="{ fila }">
                <span
                    :class="
                        vencida(fila)
                            ? 'font-medium text-destructive'
                            : 'text-muted-foreground'
                    "
                    :title="vencida(fila) ? 'Oferta vencida' : undefined"
                    >{{ fecha(fila.valida_hasta) }}</span
                >
            </template>
            <template #cell-total="{ fila }">
                <span class="font-semibold tabular-nums"
                    >{{ fila.moneda.simbolo }} {{ num(fila.total) }}</span
                >
            </template>
            <template #cell-resultado="{ fila }">
                <Etiqueta :tono="RESULTADOS[fila.resultado].tono">{{
                    RESULTADOS[fila.resultado].label
                }}</Etiqueta>
            </template>
            <template #acciones="{ fila }">
                <Link
                    :href="verEnRequerimiento(fila)"
                    class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground opacity-70 transition-opacity group-hover/fila:opacity-100 hover:bg-accent hover:text-foreground"
                    :aria-label="`Ver cotización de ${fila.proveedor.razon_social}`"
                    title="Ver en el requerimiento"
                >
                    <Eye class="size-3.5" />
                </Link>
            </template>
            <template #vacio>
                <VacioListado
                    mensaje="No se recibieron cotizaciones en este periodo."
                    :ampliable="!!(filtros.desde || filtros.hasta)"
                    @ampliar="((filtros.desde = ''), (filtros.hasta = ''))"
                />
            </template>
        </TablaDatos>

        <Paginacion
            v-model:por-pagina="filtros.per_page"
            :paginado="registros"
            @ir="irA"
        />
    </PaginaMaestro>
</template>
