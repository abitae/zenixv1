<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { Link, router } from '@inertiajs/vue3';
import { ClipboardList, Eye, Plus, Printer } from '@lucide/vue';
import { computed, ref } from 'vue';
import RequerimientoController from '@/actions/App/Http/Controllers/Compras/RequerimientoController';
import { ESTADOS } from '@/components/compras/requerimientos';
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
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import VistaPreviaPdf from '@/components/VistaPreviaPdf.vue';
import { useListado } from '@/composables/useListado';
import { fecha } from '@/lib/formato';
import type { Columna, FiltrosBase, Paginado } from '@/types/maestros';

type Fila = {
    id: number;
    numero: string;
    fecha: string;
    fecha_limite: string | null;
    estado: string;
    observacion: string | null;
    almacen: { id: number; codigo: string; nombre: string };
    usuario: { id: number; name: string } | null;
    detalles_count: number;
    invitaciones_count: number;
    cotizaciones_count: number;
    adjudicados_count: number;
};

const props = defineProps<{
    registros: Paginado<Fila>;
    filtros: FiltrosBase & { almacen_id: string; desde: string; hasta: string };
    conteo: Record<string, number>;
    almacenes: { id: number; codigo: string; nombre: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Compras' },
            {
                title: 'Requerimientos',
                href: RequerimientoController.index().url,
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
    { valor: '', label: 'Todos', cantidad: total.value },
    ...['BORRADOR', 'ENVIADA', 'EN_EVALUACION', 'ADJUDICADA', 'ANULADA'].map(
        (e) => ({
            valor: e,
            label: ESTADOS[e].label,
            cantidad: Number(props.conteo[e] ?? 0),
        }),
    ),
]);

const filtroAlmacen = computed(() => [
    { value: '', label: 'Todas las sucursales' },
    ...props.almacenes.map((a) => ({ value: String(a.id), label: a.nombre })),
]);

const hoy = new Date().toISOString().slice(0, 10);
const vencido = (f: Fila) =>
    !!f.fecha_limite &&
    f.fecha_limite.slice(0, 10) < hoy &&
    ['BORRADOR', 'ENVIADA'].includes(f.estado);

const abrir = (f: Fila) => router.visit(RequerimientoController.show(f.id));

/* Vista previa del PDF */
const pdfAbierto = ref(false);
const pdfFila = ref<Fila | null>(null);
const imprimir = (f: Fila) => {
    pdfFila.value = f;
    pdfAbierto.value = true;
};

const columnas: Columna[] = [
    { key: 'numero', label: 'Número', sortable: true, class: 'w-32' },
    { key: 'fecha', label: 'Fecha', sortable: true, class: 'w-24' },
    { key: 'observacion', label: 'Requerimiento' },
    { key: 'items', label: 'Productos', align: 'right', class: 'w-24' },
    { key: 'respuestas', label: 'Cotizaciones', class: 'w-36' },
    { key: 'adjudicacion', label: 'Adjudicado', class: 'w-36' },
    {
        key: 'fecha_limite',
        label: 'Límite',
        sortable: true,
        class: 'w-24',
    },
    { key: 'estado', label: 'Estado', sortable: true, class: 'w-32' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Requerimientos de compra"
        descripcion="Solicita cotizaciones a varios proveedores, compáralas producto por producto y adjudica la mejor oferta"
        :icono="ClipboardList"
    >
        <template #acciones>
            <BotonExportar />
            <Button v-if="puedeActual('crear')" size="sm" as-child>
                <Link :href="RequerimientoController.create()">
                    <Plus /> Nuevo requerimiento
                </Link>
            </Button>
        </template>

        <PestanasEstado v-model="filtros.estado" :pestanas="pestanas" />

        <BarraFiltros
            v-model:q="filtros.q"
            :con-estado="false"
            :limpiable="hayFiltros"
            @limpiar="restablecer"
            placeholder="Número, observación o producto…"
        >
            <CampoSelect
                v-model="filtros.almacen_id"
                :opciones="filtroAlmacen"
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
            @ordenar="ordenar"
            @fila="abrir"
        >
            <template #cell-numero="{ fila }">
                <span class="font-mono text-xs font-medium">{{
                    fila.numero
                }}</span>
            </template>
            <template #cell-fecha="{ fila }">{{ fecha(fila.fecha) }}</template>
            <template #cell-observacion="{ fila }">
                <div class="line-clamp-1">
                    {{ fila.observacion || 'Sin observación' }}
                </div>
                <p class="text-xs text-muted-foreground">
                    {{ fila.almacen.nombre }} · {{ fila.usuario?.name ?? '—' }}
                </p>
            </template>
            <template #cell-items="{ fila }">{{
                fila.detalles_count
            }}</template>
            <template #cell-respuestas="{ fila }">
                <div class="flex items-center gap-2 text-xs">
                    <span class="tabular-nums"
                        ><strong class="font-semibold">{{
                            fila.cotizaciones_count
                        }}</strong>
                        de {{ fila.invitaciones_count }}</span
                    >
                    <div
                        class="h-1.5 flex-1 overflow-hidden rounded-full bg-muted"
                    >
                        <div
                            class="h-full rounded-full bg-primary"
                            :style="{
                                width: `${fila.invitaciones_count ? (fila.cotizaciones_count / fila.invitaciones_count) * 100 : 0}%`,
                            }"
                        />
                    </div>
                </div>
            </template>
            <template #cell-adjudicacion="{ fila }">
                <span v-if="fila.adjudicados_count" class="text-xs tabular-nums"
                    >{{ fila.adjudicados_count }} de
                    {{ fila.detalles_count }} productos</span
                >
                <span v-else class="text-xs text-muted-foreground">—</span>
            </template>
            <template #cell-fecha_limite="{ fila }">
                <span
                    :class="
                        vencido(fila)
                            ? 'font-medium text-destructive'
                            : 'text-muted-foreground'
                    "
                    >{{ fecha(fila.fecha_limite) }}</span
                >
            </template>
            <template #cell-estado="{ fila }">
                <Etiqueta :tono="ESTADOS[fila.estado]?.tono ?? 'gris'">{{
                    ESTADOS[fila.estado]?.label ?? fila.estado
                }}</Etiqueta>
            </template>
            <template #acciones="{ fila }">
                <div
                    class="inline-flex items-center gap-0.5 opacity-70 transition-opacity group-hover/fila:opacity-100"
                >
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <Link
                                :href="RequerimientoController.show(fila.id)"
                                class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                                :aria-label="`Ver ${fila.numero}`"
                            >
                                <Eye class="size-3.5" />
                            </Link>
                        </TooltipTrigger>
                        <TooltipContent>Ver requerimiento</TooltipContent>
                    </Tooltip>
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <button
                                v-if="puedeActual('exportar')"
                                type="button"
                                class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                                :aria-label="`Imprimir ${fila.numero}`"
                                @click="imprimir(fila)"
                            >
                                <Printer class="size-3.5" />
                            </button>
                        </TooltipTrigger>
                        <TooltipContent>Imprimir</TooltipContent>
                    </Tooltip>
                </div>
            </template>
            <template #vacio>
                <VacioListado
                    mensaje="No hay requerimientos en este periodo."
                    :ampliable="!!(filtros.desde || filtros.hasta)"
                    @ampliar="((filtros.desde = ''), (filtros.hasta = ''))"
                >
                    <Button v-if="puedeActual('crear')" size="sm" as-child>
                        <Link :href="RequerimientoController.create()">
                            <Plus /> Nuevo requerimiento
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

        <template #dialogos>
            <VistaPreviaPdf
                v-model:abierto="pdfAbierto"
                :titulo="`Solicitud de cotización ${pdfFila?.numero ?? ''}`"
                :url="
                    pdfFila ? RequerimientoController.pdf(pdfFila.id).url : null
                "
            />
        </template>
    </PaginaMaestro>
</template>
