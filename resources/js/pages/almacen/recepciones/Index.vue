<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { Link, router } from '@inertiajs/vue3';
import { Eye, PackageCheck, Plus } from '@lucide/vue';
import { computed } from 'vue';
import RecepcionController from '@/actions/App/Http/Controllers/Almacen/RecepcionController';
import OrdenCompraController from '@/actions/App/Http/Controllers/Compras/OrdenCompraController';
import { estadoRecepcion } from '@/components/almacen/recepciones';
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

type Fila = {
    id: number;
    numero: string;
    fecha: string;
    guia_remision: string | null;
    estado: string;
    estado_facturacion: string;
    proveedor: { id: number; numero_documento: string; razon_social: string };
    almacen: { id: number; codigo: string; nombre: string };
    orden_compra: { id: number; numero: string };
    usuario: { id: number; name: string } | null;
    detalles_count: number;
    unidades: string | null;
};

const props = defineProps<{
    registros: Paginado<Fila>;
    filtros: FiltrosBase & {
        proveedor_id: string;
        almacen_id: string;
        desde: string;
        hasta: string;
    };
    conteo: Record<string, number>;
    ordenesPorRecibir: number;
    proveedores: { id: number; razon_social: string }[];
    almacenes: { id: number; codigo: string; nombre: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Almacén' },
            { title: 'Recepciones', href: RecepcionController.index().url },
        ],
    },
});

const { filtros, ordenar, irA, hayFiltros, restablecer } = useListado(
    props.filtros,
);

const pestanas = computed(() => [
    { valor: '', label: 'Todas', cantidad: props.conteo[''] ?? 0 },
    {
        valor: 'POR_FACTURAR',
        label: 'Por facturar',
        cantidad: props.conteo.POR_FACTURAR ?? 0,
    },
    {
        valor: 'FACTURADA',
        label: 'Facturadas',
        cantidad: props.conteo.FACTURADA ?? 0,
    },
    {
        valor: 'ANULADA',
        label: 'Anuladas',
        cantidad: props.conteo.ANULADA ?? 0,
    },
]);

const filtroProveedor = computed(() => [
    { value: '', label: 'Todos los proveedores' },
    ...props.proveedores.map((p) => ({
        value: String(p.id),
        label: p.razon_social,
    })),
]);
const filtroAlmacen = computed(() => [
    { value: '', label: 'Todos los almacenes' },
    ...props.almacenes.map((a) => ({ value: String(a.id), label: a.nombre })),
]);

const abrir = (f: Fila) => router.visit(RecepcionController.show(f.id));

const columnas: Columna[] = [
    { key: 'numero', label: 'Nota de ingreso', sortable: true, class: 'w-36' },
    { key: 'fecha', label: 'Fecha', sortable: true, class: 'w-24' },
    { key: 'proveedor', label: 'Proveedor' },
    { key: 'orden', label: 'Orden de compra', class: 'w-32' },
    { key: 'guia', label: 'Guía', class: 'w-32' },
    { key: 'unidades', label: 'Unidades', align: 'right', class: 'w-28' },
    { key: 'estado', label: 'Estado', class: 'w-36' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Recepciones"
        descripcion="Notas de ingreso: el almacén recibe las órdenes de compra y el stock entra en ese momento"
        :icono="PackageCheck"
    >
        <template #acciones>
            <BotonExportar />
            <Button v-if="puedeActual('crear')" size="sm" as-child>
                <Link :href="RecepcionController.create()">
                    <Plus /> Recibir orden de compra
                    <span
                        v-if="ordenesPorRecibir"
                        class="rounded-full bg-primary-foreground/20 px-1.5 text-[10px]"
                        >{{ ordenesPorRecibir }}</span
                    >
                </Link>
            </Button>
        </template>

        <PestanasEstado v-model="filtros.estado" :pestanas="pestanas" />

        <BarraFiltros
            v-model:q="filtros.q"
            :con-estado="false"
            :limpiable="hayFiltros"
            @limpiar="restablecer"
            placeholder="Nota, guía, orden, proveedor o RUC…"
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
                <p class="text-[11px] text-muted-foreground">
                    {{ fila.almacen.nombre }}
                </p>
            </template>
            <template #cell-fecha="{ fila }">{{ fecha(fila.fecha) }}</template>
            <template #cell-proveedor="{ fila }">
                <div class="line-clamp-1 font-medium">
                    {{ fila.proveedor.razon_social }}
                </div>
                <p class="font-mono text-xs text-muted-foreground">
                    {{ fila.proveedor.numero_documento }}
                </p>
            </template>
            <template #cell-orden="{ fila }">
                <Link
                    :href="OrdenCompraController.show(fila.orden_compra.id)"
                    class="font-mono text-xs text-primary hover:underline"
                    >{{ fila.orden_compra.numero }}</Link
                >
            </template>
            <template #cell-guia="{ fila }">
                <span class="font-mono text-xs">{{
                    fila.guia_remision ?? '—'
                }}</span>
            </template>
            <template #cell-unidades="{ fila }">
                <span class="tabular-nums">{{ cant(fila.unidades ?? 0) }}</span>
                <p class="text-[11px] text-muted-foreground">
                    {{ fila.detalles_count }}
                    {{ fila.detalles_count === 1 ? 'línea' : 'líneas' }}
                </p>
            </template>
            <template #cell-estado="{ fila }">
                <Etiqueta :tono="estadoRecepcion(fila).tono">{{
                    estadoRecepcion(fila).label
                }}</Etiqueta>
            </template>
            <template #acciones="{ fila }">
                <Link
                    :href="RecepcionController.show(fila.id)"
                    class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground opacity-70 transition-opacity group-hover/fila:opacity-100 hover:bg-accent hover:text-foreground"
                    :aria-label="`Ver ${fila.numero}`"
                    :title="`Ver ${fila.numero}`"
                >
                    <Eye class="size-3.5" />
                </Link>
            </template>
            <template #vacio>
                <VacioListado
                    mensaje="No hay recepciones en este periodo."
                    :ampliable="!!(filtros.desde || filtros.hasta)"
                    @ampliar="((filtros.desde = ''), (filtros.hasta = ''))"
                >
                    <Button v-if="puedeActual('crear')" size="sm" as-child>
                        <Link :href="RecepcionController.create()">
                            <Plus /> Recibir orden de compra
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
