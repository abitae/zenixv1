<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { Link, router } from '@inertiajs/vue3';
import { SlidersHorizontal, Eye, Plus } from '@lucide/vue';
import { computed } from 'vue';
import AjusteController from '@/actions/App/Http/Controllers/Almacen/AjusteController';
import {
    ESTADOS_AJUSTE,
    MOTIVOS_AJUSTE,
} from '@/components/almacen/inventario';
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
import { Button } from '@/components/ui/button';
import { useListado } from '@/composables/useListado';
import { cant, fecha, soles } from '@/lib/formato';
import type { Columna, FiltrosBase, Paginado } from '@/types/maestros';

type Fila = {
    id: number;
    numero: string;
    fecha: string;
    motivo: string;
    estado: string;
    observacion: string | null;
    almacen: { id: number; codigo: string; nombre: string };
    usuario: { id: number; name: string } | null;
    aprobador: { id: number; name: string } | null;
    detalles_count: number;
    entradas: string | number;
    salidas: string | number;
    valor: string | number;
};

const props = defineProps<{
    registros: Paginado<Fila>;
    filtros: FiltrosBase & {
        almacen_id: string;
        motivo: string;
        desde: string;
        hasta: string;
    };
    conteo: Record<string, number>;
    almacenes: { id: number; codigo: string; nombre: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Almacén' },
            { title: 'Ajustes', href: AjusteController.index().url },
        ],
    },
});

const { filtros, ordenar, irA, hayFiltros, restablecer } = useListado(
    props.filtros,
);

const pestanas = computed(() => [
    { valor: '', label: 'Todos', cantidad: props.conteo[''] ?? 0 },
    ...Object.entries(ESTADOS_AJUSTE).map(([valor, e]) => ({
        valor,
        label: e.label,
        cantidad: props.conteo[valor] ?? 0,
    })),
]);

const filtroAlmacen = computed(() => [
    { value: '', label: 'Todos los almacenes' },
    ...props.almacenes.map((a) => ({ value: String(a.id), label: a.nombre })),
]);
const filtroMotivo = [
    { value: '', label: 'Todos los motivos' },
    ...Object.entries(MOTIVOS_AJUSTE).map(([value, m]) => ({
        value,
        label: m.label,
    })),
];

const abrir = (f: Fila) => router.visit(AjusteController.show(f.id));

const columnas: Columna[] = [
    { key: 'numero', label: 'Ajuste', sortable: true, class: 'w-36' },
    { key: 'fecha', label: 'Fecha', sortable: true, class: 'w-24' },
    { key: 'motivo', label: 'Motivo', class: 'w-40' },
    { key: 'detalle', label: 'Observación' },
    { key: 'unidades', label: 'Unidades', align: 'right', class: 'w-32' },
    { key: 'valor', label: 'Valor', align: 'right', class: 'w-28' },
    { key: 'estado', label: 'Estado', class: 'w-32' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Ajustes de inventario"
        descripcion="Mermas, vencidos, inventario inicial y físico: mueven el stock cuando otra persona los aprueba"
        :icono="SlidersHorizontal"
    >
        <template #acciones>
            <BotonExportar />
            <Button v-if="puedeActual('crear')" size="sm" as-child>
                <Link :href="AjusteController.create()">
                    <Plus /> Nuevo ajuste
                </Link>
            </Button>
        </template>

        <PestanasEstado v-model="filtros.estado" :pestanas="pestanas" />

        <BarraFiltros
            v-model:q="filtros.q"
            :con-estado="false"
            :limpiable="hayFiltros"
            @limpiar="restablecer"
            placeholder="Número, producto u observación…"
        >
            <CampoSelect
                v-model="filtros.almacen_id"
                :opciones="filtroAlmacen"
                class="w-44 bg-background"
            />
            <CampoSelect
                v-model="filtros.motivo"
                :opciones="filtroMotivo"
                class="w-44 bg-background"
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
                (f) => (f.estado === 'ANULADO' ? 'opacity-60' : undefined)
            "
            @ordenar="ordenar"
            @fila="abrir"
        >
            <template #cell-numero="{ fila }">
                <span class="font-mono text-xs font-medium">{{
                    fila.numero
                }}</span>
                <p class="text-[11px] text-muted-foreground">
                    {{ fila.almacen.nombre }}
                </p>
            </template>
            <template #cell-fecha="{ fila }">{{ fecha(fila.fecha) }}</template>
            <template #cell-motivo="{ fila }">
                <Etiqueta :tono="MOTIVOS_AJUSTE[fila.motivo]?.tono ?? 'gris'">{{
                    MOTIVOS_AJUSTE[fila.motivo]?.label ?? fila.motivo
                }}</Etiqueta>
            </template>
            <template #cell-detalle="{ fila }">
                <div class="line-clamp-1">{{ fila.observacion ?? '—' }}</div>
                <p class="text-[11px] text-muted-foreground">
                    {{ fila.usuario?.name }}
                    <template v-if="fila.aprobador">
                        · aprobó {{ fila.aprobador.name }}</template
                    >
                </p>
            </template>
            <template #cell-unidades="{ fila }">
                <span
                    v-if="Number(fila.entradas)"
                    class="block text-emerald-600 tabular-nums dark:text-emerald-400"
                    >+{{ cant(fila.entradas) }}</span
                >
                <span
                    v-if="Number(fila.salidas)"
                    class="block text-destructive tabular-nums"
                    >−{{ cant(fila.salidas) }}</span
                >
                <span
                    v-if="!Number(fila.entradas) && !Number(fila.salidas)"
                    class="text-muted-foreground"
                    >Sin diferencias</span
                >
            </template>
            <template #cell-valor="{ fila }">
                <span
                    class="tabular-nums"
                    :class="Number(fila.valor) < 0 ? 'text-destructive' : ''"
                    >{{ soles(fila.valor) }}</span
                >
            </template>
            <template #cell-estado="{ fila }">
                <Etiqueta :tono="ESTADOS_AJUSTE[fila.estado]?.tono ?? 'gris'">{{
                    ESTADOS_AJUSTE[fila.estado]?.label ?? fila.estado
                }}</Etiqueta>
            </template>
            <template #acciones="{ fila }">
                <Link
                    :href="AjusteController.show(fila.id)"
                    class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground opacity-70 transition-opacity group-hover/fila:opacity-100 hover:bg-accent hover:text-foreground"
                    :aria-label="`Ver ${fila.numero}`"
                    :title="`Ver ${fila.numero}`"
                >
                    <Eye class="size-3.5" />
                </Link>
            </template>
            <template #vacio>
                <VacioListado
                    mensaje="No hay ajustes en este periodo."
                    :ampliable="!!(filtros.desde || filtros.hasta)"
                    @ampliar="((filtros.desde = ''), (filtros.hasta = ''))"
                >
                    <Button v-if="puedeActual('crear')" size="sm" as-child>
                        <Link :href="AjusteController.create()">
                            <Plus /> Nuevo ajuste
                        </Link>
                    </Button>
                </VacioListado>
            </template>
        </TablaDatos>

        <Paginacion
            v-model:por-pagina="filtros.per_page"
            :paginado="registros"
            @ir="irA"
        />
    </PaginaMaestro>
</template>
