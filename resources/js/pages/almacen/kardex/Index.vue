<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { Link } from '@inertiajs/vue3';
import { FileText, History, PackageSearch, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import KardexController from '@/actions/App/Http/Controllers/Almacen/KardexController';
import { TIPOS_MOVIMIENTO } from '@/components/almacen/inventario';
import BuscadorProductos from '@/components/compras/BuscadorProductos.vue';
import type { ProductoOpcion } from '@/components/compras/requerimientos';
import {
    BarraFiltros,
    BotonExportar,
    CampoSelect,
    Etiqueta,
    FiltroFechas,
    PaginaMaestro,
    Paginacion,
    TablaDatos,
    VacioListado,
} from '@/components/maestros';
import { Button } from '@/components/ui/button';
import VistaPreviaPdf from '@/components/VistaPreviaPdf.vue';
import { useListado } from '@/composables/useListado';
import { cant, fecha, num } from '@/lib/formato';
import type { Columna, Paginado } from '@/types/maestros';

type Fila = {
    id: number;
    fecha: string;
    tipo_movimiento: string;
    documento_ref: string | null;
    documento_url: string | null;
    cantidad_entrada: string;
    cantidad_salida: string;
    saldo_cantidad: string;
    saldo_lote: string;
    costo_unitario: string;
    costo_total: string;
    costo_promedio: string;
    saldo_valorizado: string;
    observacion: string | null;
    almacen: { id: number; codigo: string; nombre: string };
    lote: { id: number; numero_lote: string; fecha_vencimiento: string };
    usuario: { id: number; name: string } | null;
};

type Saldo = {
    saldo_cantidad: string;
    costo_promedio: string;
    saldo_valorizado: string;
};

const props = defineProps<{
    producto: {
        id: number;
        codigo: string;
        nombre: string;
        concentracion: string | null;
        stock_minimo: string;
        laboratorio: { id: number; nombre: string } | null;
    } | null;
    registros: Paginado<Fila>;
    filtros: {
        producto_id: string;
        almacen_id: string;
        lote_id: string;
        tipo: string;
        desde: string;
        hasta: string;
        per_page: number;
    };
    inicial: Saldo | null;
    totales: { entradas: number; salidas: number } | null;
    almacenes: { id: number; codigo: string; nombre: string }[];
    lotes: { id: number; numero_lote: string; fecha_vencimiento: string }[];
    tipos: string[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Almacén' },
            { title: 'Kardex', href: KardexController.index().url },
        ],
    },
});

// El kardex no tiene búsqueda libre, pestañas ni orden: siempre es cronológico
const { filtros, irA, hayFiltros, restablecer } = useListado({
    q: '',
    estado: '',
    sort: '',
    dir: 'asc' as const,
    ...props.filtros,
});

const elegir = (p: ProductoOpcion) => {
    filtros.lote_id = '';
    filtros.producto_id = String(p.id);
};

const filtroAlmacen = computed(() => [
    { value: '', label: 'Todos los almacenes' },
    ...props.almacenes.map((a) => ({ value: String(a.id), label: a.nombre })),
]);
const filtroLote = computed(() => [
    { value: '', label: 'Todos los lotes' },
    ...props.lotes.map((l) => ({
        value: String(l.id),
        label: `${l.numero_lote} (vence ${fecha(l.fecha_vencimiento)})`,
    })),
]);
const filtroTipo = computed(() => [
    { value: '', label: 'Todos los movimientos' },
    ...props.tipos.map((t) => ({
        value: t,
        label: TIPOS_MOVIMIENTO[t]?.label ?? t,
    })),
]);

const pdfAbierto = ref(false);
function urlExportar(exportar: 'csv' | 'pdf') {
    const parametros = new URLSearchParams({ exportar });
    for (const [nombre, valor] of Object.entries(props.filtros))
        parametros.set(nombre, String(valor ?? ''));
    return window.location.pathname + '?' + parametros;
}

const columnas: Columna[] = [
    { key: 'fecha', label: 'Fecha', class: 'w-28' },
    { key: 'movimiento', label: 'Movimiento' },
    { key: 'lote', label: 'Lote', class: 'w-32' },
    { key: 'entrada', label: 'Entrada', align: 'right', class: 'w-24' },
    { key: 'salida', label: 'Salida', align: 'right', class: 'w-24' },
    { key: 'saldo', label: 'Saldo', align: 'right', class: 'w-24' },
    { key: 'costo', label: 'Costo unit.', align: 'right', class: 'w-24' },
    { key: 'promedio', label: 'C. promedio', align: 'right', class: 'w-24' },
    { key: 'valorizado', label: 'Valorizado', align: 'right', class: 'w-28' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Kardex"
        descripcion="Movimientos valorizados de un producto con saldo y costo promedio"
        :icono="History"
    >
        <template v-if="producto" #acciones>
            <BotonExportar :href="urlExportar('csv')" />
            <span
                v-if="registros.total > 2000"
                role="status"
                class="text-xs text-muted-foreground"
                >PDF hasta 2000 movimientos. Reduzca el período o exporte el CSV
                completo.</span
            >
            <Button
                v-else-if="puedeActual('exportar')"
                variant="outline"
                size="sm"
                @click="pdfAbierto = true"
            >
                <FileText /> PDF
            </Button>
        </template>

        <div class="flex flex-wrap items-center gap-3 border-b px-4 py-3">
            <div v-if="producto" class="flex min-w-0 flex-1 items-center gap-2">
                <div class="min-w-0">
                    <p class="truncate font-semibold">
                        {{ producto.nombre }}
                        <span
                            v-if="producto.concentracion"
                            class="font-normal text-muted-foreground"
                            >{{ producto.concentracion }}</span
                        >
                    </p>
                    <p class="text-xs text-muted-foreground">
                        <span class="font-mono">{{ producto.codigo }}</span>
                        <template v-if="producto.laboratorio">
                            · {{ producto.laboratorio.nombre }}</template
                        >
                    </p>
                </div>
                <button
                    type="button"
                    class="inline-flex size-7 shrink-0 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                    title="Cambiar de producto"
                    aria-label="Cambiar de producto"
                    @click="
                        ((filtros.producto_id = ''), (filtros.lote_id = ''))
                    "
                >
                    <X class="size-3.5" />
                </button>
            </div>
            <div
                class="w-full sm:w-[28rem]"
                :class="{ 'sm:ml-auto': producto }"
            >
                <BuscadorProductos
                    :almacen-id="
                        filtros.almacen_id ? Number(filtros.almacen_id) : null
                    "
                    :agregados="producto ? [producto.id] : []"
                    placeholder="Buscar el producto por código, nombre o principio activo…"
                    @elegir="elegir"
                />
            </div>
        </div>

        <template v-if="producto">
            <BarraFiltros
                :con-busqueda="false"
                :con-estado="false"
                :limpiable="hayFiltros"
                @limpiar="restablecer"
            >
                <CampoSelect
                    v-model="filtros.almacen_id"
                    :opciones="filtroAlmacen"
                    class="w-44 bg-background"
                />
                <CampoSelect
                    v-model="filtros.lote_id"
                    :opciones="filtroLote"
                    class="w-56 bg-background"
                />
                <CampoSelect
                    v-model="filtros.tipo"
                    :opciones="filtroTipo"
                    class="w-48 bg-background"
                />
                <FiltroFechas
                    v-model:desde="filtros.desde"
                    v-model:hasta="filtros.hasta"
                />
            </BarraFiltros>

            <div
                v-if="inicial || totales"
                class="flex flex-wrap gap-x-6 gap-y-1 border-b bg-muted/20 px-4 py-2 text-xs"
            >
                <span v-if="inicial">
                    Saldo inicial:
                    <strong class="tabular-nums">{{
                        cant(inicial.saldo_cantidad)
                    }}</strong>
                    unidades · S/
                    <strong class="tabular-nums">{{
                        num(inicial.saldo_valorizado)
                    }}</strong>
                </span>
                <span
                    v-else-if="!filtros.almacen_id"
                    class="text-muted-foreground"
                    >Elige un almacén para ver el saldo inicial (los saldos son
                    por almacén).</span
                >
                <span v-if="totales">
                    Entradas
                    <strong class="text-emerald-600 tabular-nums">{{
                        cant(totales.entradas)
                    }}</strong>
                    · Salidas
                    <strong class="text-destructive tabular-nums">{{
                        cant(totales.salidas)
                    }}</strong>
                </span>
            </div>

            <TablaDatos :columnas="columnas" :filas="registros.data">
                <template #cell-fecha="{ fila }">
                    <div>{{ fecha(fila.fecha) }}</div>
                    <p class="text-[11px] text-muted-foreground">
                        {{ fila.fecha.slice(11, 16) }}
                    </p>
                </template>
                <template #cell-movimiento="{ fila }">
                    <Etiqueta
                        :tono="
                            TIPOS_MOVIMIENTO[fila.tipo_movimiento]?.tono ??
                            'gris'
                        "
                        >{{
                            TIPOS_MOVIMIENTO[fila.tipo_movimiento]?.label ??
                            fila.tipo_movimiento
                        }}</Etiqueta
                    >
                    <p class="mt-0.5 text-[11px] text-muted-foreground">
                        <Link
                            v-if="fila.documento_url"
                            :href="fila.documento_url"
                            class="font-mono text-primary hover:underline"
                            >{{ fila.documento_ref }}</Link
                        >
                        <span v-else class="font-mono">{{
                            fila.documento_ref ?? '—'
                        }}</span>
                        <template v-if="!filtros.almacen_id">
                            · {{ fila.almacen.nombre }}</template
                        >
                        <template v-if="fila.usuario">
                            · {{ fila.usuario.name }}</template
                        >
                    </p>
                </template>
                <template #cell-lote="{ fila }">
                    <span class="font-mono text-xs">{{
                        fila.lote.numero_lote
                    }}</span>
                    <p class="text-[11px] text-muted-foreground">
                        Saldo lote {{ cant(fila.saldo_lote) }}
                    </p>
                </template>
                <template #cell-entrada="{ fila }">
                    <span
                        v-if="Number(fila.cantidad_entrada)"
                        class="text-emerald-600 tabular-nums dark:text-emerald-400"
                        >{{ cant(fila.cantidad_entrada) }}</span
                    >
                </template>
                <template #cell-salida="{ fila }">
                    <span
                        v-if="Number(fila.cantidad_salida)"
                        class="text-destructive tabular-nums"
                        >{{ cant(fila.cantidad_salida) }}</span
                    >
                </template>
                <template #cell-saldo="{ fila }">
                    <span class="font-semibold tabular-nums">{{
                        cant(fila.saldo_cantidad)
                    }}</span>
                </template>
                <template #cell-costo="{ fila }">
                    <span class="text-muted-foreground tabular-nums">{{
                        fila.tipo_movimiento === 'AJUSTE_COSTO'
                            ? `${Number(fila.costo_total) > 0 ? '+' : ''}${num(fila.costo_total)}`
                            : num(fila.costo_unitario, 4)
                    }}</span>
                </template>
                <template #cell-promedio="{ fila }">
                    <span class="tabular-nums">{{
                        num(fila.costo_promedio, 4)
                    }}</span>
                </template>
                <template #cell-valorizado="{ fila }">
                    <span class="tabular-nums">{{
                        num(fila.saldo_valorizado)
                    }}</span>
                </template>
                <template #vacio>
                    <VacioListado
                        mensaje="No hay movimientos con estos filtros."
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
        </template>

        <div
            v-else
            class="flex flex-col items-center gap-2 px-4 py-16 text-center text-sm text-muted-foreground"
        >
            <PackageSearch class="size-8 opacity-50" />
            Busca un producto para ver sus movimientos. También puedes abrir el
            kardex desde la pantalla de Stock.
        </div>

        <template #dialogos>
            <VistaPreviaPdf
                v-if="producto"
                v-model:abierto="pdfAbierto"
                :titulo="`Kardex ${producto.codigo}`"
                :url="pdfAbierto ? urlExportar('pdf') : null"
            />
        </template>
    </PaginaMaestro>
</template>
