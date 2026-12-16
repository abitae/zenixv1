<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { Link, router } from '@inertiajs/vue3';
import { Eye, FileMinus, Plus, Printer, Receipt } from '@lucide/vue';
import { computed, ref } from 'vue';
import ComprobanteVentaController from '@/actions/App/Http/Controllers/Ventas/ComprobanteVentaController';
import NotaCreditoController from '@/actions/App/Http/Controllers/Ventas/NotaCreditoController';
import PedidoVentaController from '@/actions/App/Http/Controllers/Ventas/PedidoVentaController';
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
import { TIPOS_COMPROBANTE, estadoComprobante } from './ventas';

export type FilaComprobante = {
    id: number;
    numero_completo: string;
    tipo_comprobante: string;
    fecha_emision: string;
    fecha_vencimiento: string | null;
    estado: string;
    estado_pago: string;
    total: string;
    saldo: string;
    cliente: {
        id: number;
        numero_documento: string;
        razon_social: string;
    } | null;
    vendedor: { id: number; nombres: string } | null;
    almacen: { id: number; codigo: string; nombre: string };
    moneda: { id: number; codigo: string; simbolo: string } | null;
    pedido: { id: number; numero: string } | null;
    referencia: { id: number; numero_completo: string } | null;
};

export type PropsListadoComprobantes = {
    registros: Paginado<FilaComprobante>;
    filtros: FiltrosBase & {
        tipo: string;
        estado_pago: string;
        almacen_id: string;
        vendedor_id: string;
        desde: string;
        hasta: string;
    };
    conteo: Record<string, number>;
    totales: {
        codigo: string;
        simbolo: string;
        documentos: number;
        total: number;
        saldo: number;
    }[];
    almacenes: { id: number; codigo: string; nombre: string }[];
    vendedores: { id: number; nombres: string }[];
};

const props = defineProps<PropsListadoComprobantes & { notas?: boolean }>();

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
    {
        valor: 'EMITIDA',
        label: props.notas ? 'Emitidas' : 'Emitidos',
        cantidad: Number(props.conteo.EMITIDA ?? 0),
    },
    {
        valor: 'ANULADA',
        label: props.notas ? 'Anuladas' : 'Anulados',
        cantidad: Number(props.conteo.ANULADA ?? 0),
    },
]);

const opciones = (vacio: string, lista: { value: string; label: string }[]) => [
    { value: '', label: vacio },
    ...lista,
];
const filtroTipo = opciones(
    'Todos los tipos',
    ['FACTURA', 'BOLETA', 'NOTA_VENTA'].map((t) => ({
        value: t,
        label: TIPOS_COMPROBANTE[t],
    })),
);
const filtroPago = opciones('Cualquier cobro', [
    { value: 'PENDIENTE', label: 'Por cobrar' },
    { value: 'PARCIAL', label: 'Cobro parcial' },
    { value: 'PAGADO', label: 'Cobrado' },
]);
const filtroAlmacen = computed(() =>
    opciones(
        'Todos los almacenes',
        props.almacenes.map((a) => ({ value: String(a.id), label: a.nombre })),
    ),
);
const filtroVendedor = computed(() =>
    opciones(
        'Todos los vendedores',
        props.vendedores.map((v) => ({
            value: String(v.id),
            label: v.nombres,
        })),
    ),
);

const ver = (id: number) =>
    props.notas
        ? NotaCreditoController.show(id)
        : ComprobanteVentaController.show(id);
const abrir = (f: FilaComprobante) => router.visit(ver(f.id));

const pdfFila = ref<FilaComprobante | null>(null);
const pdfAbierto = ref(false);
const pdfUrl = computed(() =>
    !pdfFila.value
        ? null
        : props.notas
          ? NotaCreditoController.pdf(pdfFila.value.id).url
          : ComprobanteVentaController.pdf(pdfFila.value.id).url,
);

const columnas: Columna[] = [
    { key: 'numero', label: 'Comprobante', sortable: true, class: 'w-36' },
    { key: 'fecha_emision', label: 'Emisión', sortable: true, class: 'w-24' },
    { key: 'cliente', label: 'Cliente' },
    {
        key: 'relacion',
        label: props.notas ? 'Modifica' : 'Pedido',
        class: 'w-32',
    },
    {
        key: 'total',
        label: 'Total',
        sortable: true,
        align: 'right',
        class: 'w-32',
    },
    ...(props.notas
        ? []
        : [
              {
                  key: 'saldo',
                  label: 'Saldo',
                  sortable: true,
                  align: 'right' as const,
                  class: 'w-28',
              },
          ]),
    { key: 'estado', label: 'Estado', class: 'w-28' },
];
</script>

<template>
    <PaginaMaestro
        :titulo="notas ? 'Notas de crédito' : 'Comprobantes de venta'"
        :descripcion="
            notas
                ? 'Devoluciones y descuentos sobre comprobantes emitidos: reducen el saldo y reingresan la mercadería devuelta'
                : 'Facturas, boletas y notas de venta: descuentan el stock por lote y quedan como cuenta por cobrar'
        "
        :icono="notas ? FileMinus : Receipt"
    >
        <template #acciones>
            <BotonExportar />
            <Button v-if="puedeActual('crear')" size="sm" as-child>
                <Link
                    :href="
                        notas
                            ? NotaCreditoController.create()
                            : ComprobanteVentaController.create()
                    "
                >
                    <Plus /> {{ notas ? 'Nueva nota' : 'Emitir comprobante' }}
                </Link>
            </Button>
        </template>

        <PestanasEstado v-model="filtros.estado" :pestanas="pestanas" />

        <BarraFiltros
            v-model:q="filtros.q"
            :con-estado="false"
            :limpiable="hayFiltros"
            placeholder="Serie-número, cliente o RUC/DNI…"
            @limpiar="restablecer"
        >
            <CampoSelect
                v-if="!notas"
                v-model="filtros.tipo"
                :opciones="filtroTipo"
                class="w-36 bg-background"
            />
            <CampoSelect
                v-if="!notas"
                v-model="filtros.estado_pago"
                :opciones="filtroPago"
                class="w-36 bg-background"
            />
            <CampoSelect
                v-model="filtros.almacen_id"
                :opciones="filtroAlmacen"
                class="w-40 bg-background"
            />
            <CampoSelect
                v-model="filtros.vendedor_id"
                :opciones="filtroVendedor"
                class="w-40 bg-background"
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
                    fila.numero_completo
                }}</span>
                <p class="text-[11px] text-muted-foreground">
                    {{ TIPOS_COMPROBANTE[fila.tipo_comprobante] }}
                </p>
            </template>
            <template #cell-fecha_emision="{ fila }">{{
                fecha(fila.fecha_emision)
            }}</template>
            <template #cell-cliente="{ fila }">
                <div class="line-clamp-1 font-medium">
                    {{ fila.cliente?.razon_social ?? '—' }}
                </div>
                <p class="text-xs text-muted-foreground">
                    {{ fila.cliente?.numero_documento }} ·
                    {{ fila.vendedor?.nombres ?? 'Sin vendedor' }}
                </p>
            </template>
            <template #cell-relacion="{ fila }">
                <Link
                    v-if="notas && fila.referencia"
                    :href="ComprobanteVentaController.show(fila.referencia.id)"
                    class="font-mono text-xs hover:underline"
                    @click.stop
                    >{{ fila.referencia.numero_completo }}</Link
                >
                <Link
                    v-else-if="!notas && fila.pedido"
                    :href="PedidoVentaController.show(fila.pedido.id)"
                    class="font-mono text-xs hover:underline"
                    @click.stop
                    >{{ fila.pedido.numero }}</Link
                >
                <span v-else class="text-xs text-muted-foreground">{{
                    notas ? '—' : 'Venta directa'
                }}</span>
            </template>
            <template #cell-total="{ fila }">
                <span class="tabular-nums"
                    >{{ fila.moneda?.simbolo }} {{ num(fila.total) }}</span
                >
            </template>
            <template #cell-saldo="{ fila }">
                <span
                    class="tabular-nums"
                    :class="
                        Number(fila.saldo) > 0 && fila.estado === 'EMITIDA'
                            ? 'font-medium'
                            : 'text-muted-foreground'
                    "
                    >{{ num(fila.saldo) }}</span
                >
            </template>
            <template #cell-estado="{ fila }">
                <Etiqueta :tono="estadoComprobante(fila).tono">{{
                    estadoComprobante(fila).label
                }}</Etiqueta>
            </template>
            <template #acciones="{ fila }">
                <div
                    class="inline-flex items-center gap-0.5 opacity-70 transition-opacity group-hover/fila:opacity-100"
                >
                    <Link
                        :href="ver(fila.id)"
                        class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                        :aria-label="`Ver ${fila.numero_completo}`"
                        @click.stop
                    >
                        <Eye class="size-3.5" />
                    </Link>
                    <button
                        v-if="puedeActual('exportar')"
                        type="button"
                        class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                        :aria-label="`Imprimir ${fila.numero_completo}`"
                        @click.stop="((pdfFila = fila), (pdfAbierto = true))"
                    >
                        <Printer class="size-3.5" />
                    </button>
                </div>
            </template>
            <template #vacio>
                <VacioListado
                    :mensaje="
                        notas
                            ? 'No hay notas de crédito en este periodo.'
                            : 'No hay comprobantes emitidos en este periodo.'
                    "
                    :ampliable="!!(filtros.desde || filtros.hasta)"
                    @ampliar="((filtros.desde = ''), (filtros.hasta = ''))"
                />
            </template>
            <template #pie>
                <tr v-for="t in totales" :key="t.codigo">
                    <td
                        colspan="4"
                        class="px-3 py-1.5 text-right text-xs text-muted-foreground"
                    >
                        Total {{ t.codigo }} ({{ t.documentos }} vigentes)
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
                        <template v-if="!notas"
                            >Saldo {{ t.simbolo }} {{ num(t.saldo) }}</template
                        >
                    </td>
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
                :titulo="pdfFila?.numero_completo ?? ''"
                :url="pdfUrl"
            />
        </template>
    </PaginaMaestro>
</template>
