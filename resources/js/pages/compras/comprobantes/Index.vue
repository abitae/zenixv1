<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { Link, router } from '@inertiajs/vue3';
import { Eye, Plus, Receipt } from '@lucide/vue';
import { computed } from 'vue';
import ComprobanteCompraController from '@/actions/App/Http/Controllers/Compras/ComprobanteCompraController';
import OrdenCompraController from '@/actions/App/Http/Controllers/Compras/OrdenCompraController';
import {
    ESTADOS_COMPROBANTE,
    ESTADOS_PAGO,
    TIPOS_COMPROBANTE,
} from '@/components/compras/comprobantes';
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
import { fecha, num } from '@/lib/formato';
import type { Columna, FiltrosBase, Paginado } from '@/types/maestros';

type Fila = {
    id: number;
    tipo_comprobante: string;
    serie: string;
    numero: string;
    fecha_emision: string;
    fecha_vencimiento_pago: string | null;
    total: string;
    saldo: string;
    estado: string;
    estado_pago: string;
    proveedor: { id: number; numero_documento: string; razon_social: string };
    almacen: { id: number; codigo: string; nombre: string };
    moneda: { id: number; codigo: string; simbolo: string };
    orden_compra: { id: number; numero: string } | null;
    usuario: { id: number; name: string } | null;
    detalles_count: number;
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
        tipo: string;
        proveedor_id: string;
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
                title: 'Comprobantes de compra',
                href: ComprobanteCompraController.index().url,
            },
        ],
    },
});

const { filtros, ordenar, irA, hayFiltros, restablecer } = useListado(
    props.filtros,
);

const pestanas = computed(() => [
    {
        valor: '',
        label: 'Todos',
        cantidad: Object.values(props.conteo).reduce(
            (a, b) => a + Number(b),
            0,
        ),
    },
    ...Object.entries(ESTADOS_COMPROBANTE).map(([valor, e]) => ({
        valor,
        label: e.label + 's',
        cantidad: Number(props.conteo[valor] ?? 0),
    })),
]);

const filtroTipo = [
    { value: '', label: 'Todos los tipos' },
    { value: 'BOLETA', label: 'Boletas' },
    { value: 'FACTURA', label: 'Facturas' },
    { value: 'NOTA_VENTA', label: 'Notas de venta' },
    { value: 'OTRO', label: 'Otros' },
    { value: 'NOTA_CREDITO', label: 'Notas de crédito' },
    { value: 'NOTA_DEBITO', label: 'Notas de débito' },
];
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

const abrir = (f: Fila) => router.visit(ComprobanteCompraController.show(f.id));

const columnas: Columna[] = [
    { key: 'comprobante', label: 'Comprobante', class: 'w-40' },
    {
        key: 'fecha_emision',
        label: 'Emisión',
        sortable: true,
        class: 'w-24',
    },
    { key: 'proveedor', label: 'Proveedor' },
    { key: 'orden', label: 'Orden de compra', class: 'w-32' },
    { key: 'items', label: 'Líneas', align: 'right', class: 'w-20' },
    {
        key: 'total',
        label: 'Total',
        sortable: true,
        align: 'right',
        class: 'w-32',
    },
    { key: 'pago', label: 'Pago', class: 'w-32' },
    { key: 'estado', label: 'Estado', sortable: true, class: 'w-28' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Comprobantes de compra"
        descripcion="Facturas y boletas de proveedores: ingreso de mercadería al almacén y origen de las cuentas por pagar"
        :icono="Receipt"
    >
        <template #acciones>
            <BotonExportar />
            <Button v-if="puedeActual('crear')" size="sm" as-child>
                <Link :href="ComprobanteCompraController.create()">
                    <Plus /> Registrar comprobante
                </Link>
            </Button>
        </template>

        <PestanasEstado v-model="filtros.estado" :pestanas="pestanas" />

        <BarraFiltros
            v-model:q="filtros.q"
            :con-estado="false"
            :limpiable="hayFiltros"
            @limpiar="restablecer"
            placeholder="Comprobante, proveedor, RUC u orden…"
        >
            <CampoSelect
                v-model="filtros.tipo"
                :opciones="filtroTipo"
                class="w-40 bg-background"
            />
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
            <template #cell-comprobante="{ fila }">
                <span class="font-mono text-xs font-medium"
                    >{{ fila.serie }}-{{ fila.numero }}</span
                >
                <p class="text-[11px] text-muted-foreground">
                    {{
                        TIPOS_COMPROBANTE[fila.tipo_comprobante] ??
                        fila.tipo_comprobante
                    }}
                </p>
            </template>
            <template #cell-fecha_emision="{ fila }">{{
                fecha(fila.fecha_emision)
            }}</template>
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
            <template #cell-orden="{ fila }">
                <Link
                    v-if="fila.orden_compra"
                    :href="OrdenCompraController.show(fila.orden_compra.id)"
                    class="font-mono text-xs text-primary hover:underline"
                    >{{ fila.orden_compra.numero }}</Link
                >
                <span v-else class="text-xs text-muted-foreground">—</span>
            </template>
            <template #cell-items="{ fila }">{{
                fila.detalles_count
            }}</template>
            <template #cell-total="{ fila }">
                <span class="font-semibold tabular-nums"
                    >{{ fila.moneda.simbolo }} {{ num(fila.total) }}</span
                >
            </template>
            <template #cell-pago="{ fila }">
                <Etiqueta
                    v-if="fila.estado !== 'ANULADA'"
                    :tono="ESTADOS_PAGO[fila.estado_pago]?.tono ?? 'gris'"
                    >{{
                        ESTADOS_PAGO[fila.estado_pago]?.label ??
                        fila.estado_pago
                    }}</Etiqueta
                >
                <span v-else class="text-xs text-muted-foreground">—</span>
            </template>
            <template #cell-estado="{ fila }">
                <Etiqueta
                    :tono="ESTADOS_COMPROBANTE[fila.estado]?.tono ?? 'gris'"
                    >{{
                        ESTADOS_COMPROBANTE[fila.estado]?.label ?? fila.estado
                    }}</Etiqueta
                >
            </template>
            <template #acciones="{ fila }">
                <Link
                    :href="ComprobanteCompraController.show(fila.id)"
                    class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground opacity-70 transition-opacity group-hover/fila:opacity-100 hover:bg-accent hover:text-foreground"
                    :aria-label="`Ver ${fila.serie}-${fila.numero}`"
                    :title="`Ver ${fila.serie}-${fila.numero}`"
                >
                    <Eye class="size-3.5" />
                </Link>
            </template>
            <template #vacio>
                <VacioListado
                    mensaje="No hay comprobantes registrados en este periodo."
                    :ampliable="!!(filtros.desde || filtros.hasta)"
                    @ampliar="((filtros.desde = ''), (filtros.hasta = ''))"
                >
                    <Button v-if="puedeActual('crear')" size="sm" as-child>
                        <Link :href="ComprobanteCompraController.create()">
                            <Plus /> Registrar comprobante
                        </Link>
                    </Button>
                </VacioListado>
            </template>
            <template #pie>
                <tr v-for="t in totales" :key="t.codigo">
                    <td
                        colspan="5"
                        class="px-3 py-1.5 text-right text-xs text-muted-foreground"
                    >
                        Total {{ t.codigo }} ({{ t.documentos }} comprobantes
                        vigentes)
                    </td>
                    <td
                        class="px-3 py-1.5 text-right font-semibold tabular-nums"
                    >
                        {{ t.simbolo }} {{ num(t.total) }}
                    </td>
                    <td
                        colspan="3"
                        class="px-3 py-1.5 text-xs text-muted-foreground tabular-nums"
                    >
                        Saldo {{ t.simbolo }} {{ num(t.saldo) }}
                    </td>
                </tr>
            </template>
        </TablaDatos>

        <Paginacion
            v-model:por-pagina="filtros.per_page"
            :paginado="registros"
            @ir="irA"
        />
    </PaginaMaestro>
</template>
