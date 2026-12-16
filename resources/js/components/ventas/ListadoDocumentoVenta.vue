<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { Link, router } from '@inertiajs/vue3';
import { Eye, Plus, Printer } from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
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
import VistaPreviaPdf from '@/components/VistaPreviaPdf.vue';
import { useListado } from '@/composables/useListado';
import { fecha, num } from '@/lib/formato';
import type { Columna, FiltrosBase, Paginado } from '@/types/maestros';
import type { Tono } from '@/components/compras/requerimientos';

export type FilaDocumentoVenta = {
    id: number;
    numero: string;
    fecha: string;
    valido_hasta: string | null;
    estado: string;
    total: string;
    condicion_pago: string;
    detalles_count: number;
    cliente: {
        id: number;
        numero_documento: string;
        razon_social: string;
    } | null;
    vendedor: { id: number; nombres: string } | null;
    almacen: { id: number; codigo: string; nombre: string };
    moneda: { id: number; codigo: string; simbolo: string } | null;
    origen: { id: number; numero: string } | null;
    derivados: { id: number; numero: string; estado: string }[];
};

type Href = {
    url: string;
    method: 'get' | 'post' | 'put' | 'patch' | 'delete';
};

const props = defineProps<{
    registros: Paginado<FilaDocumentoVenta>;
    filtros: FiltrosBase & {
        almacen_id: string;
        vendedor_id: string;
        desde: string;
        hasta: string;
    };
    conteo: Record<string, number>;
    almacenes: { id: number; codigo: string; nombre: string }[];
    vendedores: { id: number; nombres: string }[];
    titulo: string;
    descripcion: string;
    icono: Component;
    estados: Record<string, { label: string; tono: Tono }>;
    nuevo: string;
    crear: Href;
    ver: (id: number) => Href;
    pdf: (id: number) => string;
    /** Estados vigentes en los que se resalta el vencimiento. */
    vigentes: string[];
    relacion: { titulo: string; ver: (id: number) => Href };
}>();

const { filtros, ordenar, irA, hayFiltros, restablecer } = useListado(
    props.filtros,
);

const total = computed(() =>
    Object.values(props.conteo).reduce((a, b) => a + Number(b), 0),
);
const pestanas = computed(() => [
    { valor: '', label: 'Todos', cantidad: total.value },
    ...Object.entries(props.estados).map(([valor, e]) => ({
        valor,
        label: e.label,
        cantidad: Number(props.conteo[valor] ?? 0),
    })),
]);

const filtroAlmacen = computed(() => [
    { value: '', label: 'Todos los almacenes' },
    ...props.almacenes.map((a) => ({ value: String(a.id), label: a.nombre })),
]);
const filtroVendedor = computed(() => [
    { value: '', label: 'Todos los vendedores' },
    ...props.vendedores.map((v) => ({ value: String(v.id), label: v.nombres })),
]);

const hoy = new Date().toISOString().slice(0, 10);
const vencido = (f: FilaDocumentoVenta) =>
    !!f.valido_hasta &&
    f.valido_hasta.slice(0, 10) < hoy &&
    props.vigentes.includes(f.estado);

const abrir = (f: FilaDocumentoVenta) => router.visit(props.ver(f.id));

const pdfFila = ref<FilaDocumentoVenta | null>(null);
const pdfAbierto = ref(false);
const imprimir = (f: FilaDocumentoVenta) => {
    pdfFila.value = f;
    pdfAbierto.value = true;
};

const columnas: Columna[] = [
    { key: 'numero', label: 'Número', sortable: true, class: 'w-32' },
    { key: 'fecha', label: 'Fecha', sortable: true, class: 'w-24' },
    { key: 'cliente', label: 'Cliente' },
    { key: 'relacion', label: props.relacion.titulo, class: 'w-32' },
    {
        key: 'valido_hasta',
        label: 'Válido hasta',
        sortable: true,
        class: 'w-28',
    },
    {
        key: 'total',
        label: 'Total',
        sortable: true,
        align: 'right',
        class: 'w-32',
    },
    { key: 'estado', label: 'Estado', sortable: true, class: 'w-32' },
];

const relacionados = (f: FilaDocumentoVenta) =>
    f.origen
        ? [{ id: f.origen.id, numero: f.origen.numero }]
        : f.derivados.filter((x) => !x.estado.startsWith('ANULAD'));
</script>

<template>
    <PaginaMaestro :titulo="titulo" :descripcion="descripcion" :icono="icono">
        <template #acciones>
            <BotonExportar />
            <Button v-if="puedeActual('crear')" size="sm" as-child>
                <Link :href="crear"> <Plus /> {{ nuevo }} </Link>
            </Button>
        </template>

        <PestanasEstado v-model="filtros.estado" :pestanas="pestanas" />

        <BarraFiltros
            v-model:q="filtros.q"
            :con-estado="false"
            :limpiable="hayFiltros"
            placeholder="Número, cliente, RUC/DNI u observación…"
            @limpiar="restablecer"
        >
            <CampoSelect
                v-model="filtros.almacen_id"
                :opciones="filtroAlmacen"
                class="w-40 bg-background"
            />
            <CampoSelect
                v-model="filtros.vendedor_id"
                :opciones="filtroVendedor"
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
            <template #cell-cliente="{ fila }">
                <div class="line-clamp-1 font-medium">
                    {{ fila.cliente?.razon_social ?? '—' }}
                </div>
                <p class="text-xs text-muted-foreground">
                    {{ fila.cliente?.numero_documento }} ·
                    {{ fila.vendedor?.nombres ?? 'Sin vendedor' }} ·
                    {{ fila.detalles_count }} ítem(s)
                </p>
            </template>
            <template #cell-relacion="{ fila }">
                <div class="flex flex-col">
                    <Link
                        v-for="r in relacionados(fila)"
                        :key="r.id"
                        :href="relacion.ver(r.id)"
                        class="font-mono text-xs hover:underline"
                        @click.stop
                        >{{ r.numero }}</Link
                    >
                    <span
                        v-if="!relacionados(fila).length"
                        class="text-xs text-muted-foreground"
                        >—</span
                    >
                </div>
            </template>
            <template #cell-valido_hasta="{ fila }">
                <span
                    :class="
                        vencido(fila)
                            ? 'font-medium text-destructive'
                            : 'text-muted-foreground'
                    "
                    >{{ fecha(fila.valido_hasta) }}</span
                >
            </template>
            <template #cell-total="{ fila }">
                <span class="tabular-nums"
                    >{{ fila.moneda?.simbolo }} {{ num(fila.total) }}</span
                >
            </template>
            <template #cell-estado="{ fila }">
                <Etiqueta :tono="estados[fila.estado]?.tono ?? 'gris'">{{
                    estados[fila.estado]?.label ?? fila.estado
                }}</Etiqueta>
            </template>
            <template #acciones="{ fila }">
                <div
                    class="inline-flex items-center gap-0.5 opacity-70 transition-opacity group-hover/fila:opacity-100"
                >
                    <Link
                        :href="ver(fila.id)"
                        class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                        :aria-label="`Ver ${fila.numero}`"
                        @click.stop
                    >
                        <Eye class="size-3.5" />
                    </Link>
                    <button
                        v-if="puedeActual('exportar')"
                        type="button"
                        class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                        :aria-label="`Imprimir ${fila.numero}`"
                        @click.stop="imprimir(fila)"
                    >
                        <Printer class="size-3.5" />
                    </button>
                </div>
            </template>
            <template #vacio>
                <VacioListado
                    mensaje="No hay documentos en este periodo."
                    :ampliable="!!(filtros.desde || filtros.hasta)"
                    @ampliar="((filtros.desde = ''), (filtros.hasta = ''))"
                >
                    <Button v-if="puedeActual('crear')" size="sm" as-child>
                        <Link :href="crear"> <Plus /> {{ nuevo }} </Link>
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
                :titulo="pdfFila?.numero ?? ''"
                :url="pdfFila ? pdf(pdfFila.id) : null"
            />
        </template>
    </PaginaMaestro>
</template>
