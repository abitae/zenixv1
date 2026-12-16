<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { Link, router } from '@inertiajs/vue3';
import { ArrowRight, ArrowRightLeft, Eye, Plus } from '@lucide/vue';
import { computed } from 'vue';
import TransferenciaController from '@/actions/App/Http/Controllers/Almacen/TransferenciaController';
import { ESTADOS_TRANSFERENCIA } from '@/components/almacen/inventario';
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
import { cant, fecha } from '@/lib/formato';
import type { Columna, FiltrosBase, Paginado } from '@/types/maestros';

type Almacen = { id: number; codigo: string; nombre: string };
type Fila = {
    id: number;
    numero: string;
    fecha: string;
    estado: string;
    observacion: string | null;
    almacen_origen: Almacen;
    almacen_destino: Almacen;
    usuario: { id: number; name: string } | null;
    detalles_count: number;
    unidades: string | null;
    recibidas: string | null;
};

const props = defineProps<{
    registros: Paginado<Fila>;
    filtros: FiltrosBase & {
        origen_id: string;
        destino_id: string;
        desde: string;
        hasta: string;
    };
    conteo: Record<string, number>;
    almacenes: Almacen[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Almacén' },
            {
                title: 'Transferencias',
                href: TransferenciaController.index().url,
            },
        ],
    },
});

const { filtros, ordenar, irA, hayFiltros, restablecer } = useListado(
    props.filtros,
);

const pestanas = computed(() => [
    { valor: '', label: 'Todas', cantidad: props.conteo[''] ?? 0 },
    ...Object.entries(ESTADOS_TRANSFERENCIA).map(([valor, e]) => ({
        valor,
        label: e.label,
        cantidad: props.conteo[valor] ?? 0,
    })),
]);

const opcionesAlmacen = (todos: string) =>
    computed(() => [
        { value: '', label: todos },
        ...props.almacenes.map((a) => ({
            value: String(a.id),
            label: a.nombre,
        })),
    ]);
const filtroOrigen = opcionesAlmacen('Cualquier origen');
const filtroDestino = opcionesAlmacen('Cualquier destino');

const faltante = (f: Fila) =>
    f.estado === 'RECIBIDA'
        ? Number(f.unidades ?? 0) - Number(f.recibidas ?? 0)
        : 0;

const abrir = (f: Fila) => router.visit(TransferenciaController.show(f.id));

const columnas: Columna[] = [
    { key: 'numero', label: 'Transferencia', sortable: true, class: 'w-36' },
    { key: 'fecha', label: 'Fecha', sortable: true, class: 'w-24' },
    { key: 'ruta', label: 'Origen → destino' },
    { key: 'unidades', label: 'Unidades', align: 'right', class: 'w-32' },
    { key: 'estado', label: 'Estado', class: 'w-32' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Transferencias"
        descripcion="Traslado de mercadería entre almacenes: sale al despachar y entra al recibirla en el destino"
        :icono="ArrowRightLeft"
    >
        <template #acciones>
            <BotonExportar />
            <Button v-if="puedeActual('crear')" size="sm" as-child>
                <Link :href="TransferenciaController.create()">
                    <Plus /> Nueva transferencia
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
                v-model="filtros.origen_id"
                :opciones="filtroOrigen"
                class="w-44 bg-background"
            />
            <CampoSelect
                v-model="filtros.destino_id"
                :opciones="filtroDestino"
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
                (f) => (f.estado === 'ANULADA' ? 'opacity-60' : undefined)
            "
            @ordenar="ordenar"
            @fila="abrir"
        >
            <template #cell-numero="{ fila }">
                <span class="font-mono text-xs font-medium">{{
                    fila.numero
                }}</span>
                <p
                    v-if="fila.usuario"
                    class="text-[11px] text-muted-foreground"
                >
                    {{ fila.usuario.name }}
                </p>
            </template>
            <template #cell-fecha="{ fila }">{{ fecha(fila.fecha) }}</template>
            <template #cell-ruta="{ fila }">
                <div class="flex items-center gap-1.5 font-medium">
                    {{ fila.almacen_origen.nombre }}
                    <ArrowRight class="size-3.5 text-muted-foreground" />
                    {{ fila.almacen_destino.nombre }}
                </div>
                <p
                    v-if="fila.observacion"
                    class="line-clamp-1 text-[11px] text-muted-foreground"
                >
                    {{ fila.observacion }}
                </p>
            </template>
            <template #cell-unidades="{ fila }">
                <span class="tabular-nums">{{ cant(fila.unidades ?? 0) }}</span>
                <p
                    v-if="faltante(fila) > 0"
                    class="text-[11px] font-medium text-amber-600 dark:text-amber-400"
                >
                    Faltaron {{ cant(faltante(fila)) }}
                </p>
                <p v-else class="text-[11px] text-muted-foreground">
                    {{ fila.detalles_count }}
                    {{ fila.detalles_count === 1 ? 'línea' : 'líneas' }}
                </p>
            </template>
            <template #cell-estado="{ fila }">
                <Etiqueta
                    :tono="ESTADOS_TRANSFERENCIA[fila.estado]?.tono ?? 'gris'"
                    >{{
                        ESTADOS_TRANSFERENCIA[fila.estado]?.label ?? fila.estado
                    }}</Etiqueta
                >
            </template>
            <template #acciones="{ fila }">
                <Link
                    :href="TransferenciaController.show(fila.id)"
                    class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground opacity-70 transition-opacity group-hover/fila:opacity-100 hover:bg-accent hover:text-foreground"
                    :aria-label="`Ver ${fila.numero}`"
                    :title="`Ver ${fila.numero}`"
                >
                    <Eye class="size-3.5" />
                </Link>
            </template>
            <template #vacio>
                <VacioListado
                    mensaje="No hay transferencias en este periodo."
                    :ampliable="!!(filtros.desde || filtros.hasta)"
                    @ampliar="((filtros.desde = ''), (filtros.hasta = ''))"
                >
                    <Button v-if="puedeActual('crear')" size="sm" as-child>
                        <Link :href="TransferenciaController.create()">
                            <Plus /> Nueva transferencia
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
