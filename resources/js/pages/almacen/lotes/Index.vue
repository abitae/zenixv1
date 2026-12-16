<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import CeldaProducto from '@/components/almacen/CeldaProducto.vue';
import { Link, useForm } from '@inertiajs/vue3';
import { CalendarClock, History, ShieldCheck } from '@lucide/vue';
import { computed, ref } from 'vue';
import KardexController from '@/actions/App/Http/Controllers/Almacen/KardexController';
import LoteController from '@/actions/App/Http/Controllers/Almacen/LoteController';
import {
    diasHasta,
    ESTADOS_LOTE,
    vencimientoLote,
} from '@/components/almacen/inventario';
import {
    BarraFiltros,
    BotonExportar,
    Campo,
    CampoSelect,
    DialogoFormulario,
    Etiqueta,
    PaginaMaestro,
    Paginacion,
    PestanasEstado,
    TablaDatos,
    VacioListado,
} from '@/components/maestros';
import { Input } from '@/components/ui/input';
import { useListado } from '@/composables/useListado';
import { cant, fecha } from '@/lib/formato';
import type { Columna, FiltrosBase, Paginado } from '@/types/maestros';

type Fila = {
    id: number;
    numero_lote: string;
    fecha_vencimiento: string;
    estado: string;
    motivo_estado: string | null;
    estado_actualizado_at: string | null;
    stock: string | null;
    almacenes_count: number;
    producto: {
        id: number;
        codigo: string;
        nombre: string;
        concentracion: string | null;
        laboratorio: { id: number; nombre: string } | null;
    };
    proveedor: { id: number; razon_social: string } | null;
    actualizado_por: { id: number; name: string } | null;
};

const props = defineProps<{
    registros: Paginado<Fila>;
    filtros: FiltrosBase & { almacen_id: string };
    conteo: Record<string, number>;
    diasAlerta: number;
    almacenes: { id: number; codigo: string; nombre: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Almacén' },
            { title: 'Lotes y vencimientos', href: LoteController.index().url },
        ],
    },
});

const { filtros, ordenar, irA, hayFiltros, restablecer } = useListado(
    props.filtros,
);

const pestanas = computed(() => [
    {
        valor: 'con_stock',
        label: 'Con stock',
        cantidad: props.conteo.con_stock ?? 0,
    },
    {
        valor: 'por_vencer',
        label: `Por vencer (${props.diasAlerta} días)`,
        cantidad: props.conteo.por_vencer ?? 0,
    },
    {
        valor: 'vencidos',
        label: 'Vencidos con stock',
        cantidad: props.conteo.vencidos ?? 0,
    },
    {
        valor: 'cuarentena',
        label: 'En cuarentena',
        cantidad: props.conteo.cuarentena ?? 0,
    },
    {
        valor: 'bloqueados',
        label: 'Bloqueados',
        cantidad: props.conteo.bloqueados ?? 0,
    },
    { valor: '', label: 'Todos', cantidad: props.conteo[''] ?? 0 },
]);

const filtroAlmacen = computed(() => [
    { value: '', label: 'Todos los almacenes' },
    ...props.almacenes.map((a) => ({ value: String(a.id), label: a.nombre })),
]);

/* Cambio de estado */
const dialogo = ref(false);
const elegido = ref<Fila | null>(null);
const form = useForm({ estado: 'CUARENTENA', motivo: '' });
const vencido = computed(
    () => !!elegido.value && diasHasta(elegido.value.fecha_vencimiento) < 0,
);
const opcionesEstado = computed(() =>
    [
        { value: 'LIBERADO', label: 'Liberado (disponible)' },
        { value: 'CUARENTENA', label: 'Cuarentena (en revisión)' },
        { value: 'BLOQUEADO', label: 'Bloqueado (no se usa)' },
    ].filter((o) => !(vencido.value && o.value === 'LIBERADO')),
);
const abrir = (f: Fila) => {
    elegido.value = f;
    form.clearErrors();
    form.estado =
        f.estado === 'LIBERADO' || f.estado === 'VENCIDO'
            ? 'CUARENTENA'
            : diasHasta(f.fecha_vencimiento) < 0
              ? 'BLOQUEADO'
              : 'LIBERADO';
    form.motivo = '';
    dialogo.value = true;
};
const guardar = () => {
    if (!elegido.value) {
        return;
    }
    form.submit(LoteController.estado(elegido.value.id), {
        preserveScroll: true,
        onSuccess: () => (dialogo.value = false),
    });
};

const columnas: Columna[] = [
    { key: 'numero_lote', label: 'Lote', sortable: true, class: 'w-36' },
    { key: 'producto', label: 'Producto' },
    {
        key: 'fecha_vencimiento',
        label: 'Vencimiento',
        sortable: true,
        class: 'w-40',
    },
    {
        key: 'stock',
        label: 'Stock',
        sortable: true,
        align: 'right',
        class: 'w-28',
    },
    { key: 'estado', label: 'Estado', class: 'w-48' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Lotes y vencimientos"
        descripcion="Lotes con stock, alertas de vencimiento y control de cuarentena o bloqueo"
        :icono="CalendarClock"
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
            placeholder="Lote, código o nombre del producto…"
        >
            <CampoSelect
                v-model="filtros.almacen_id"
                :opciones="filtroAlmacen"
                class="w-44 bg-background"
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
            <template #cell-numero_lote="{ fila }">
                <span class="font-mono text-xs font-medium">{{
                    fila.numero_lote
                }}</span>
                <p
                    v-if="fila.proveedor"
                    class="line-clamp-1 text-[11px] text-muted-foreground"
                >
                    {{ fila.proveedor.razon_social }}
                </p>
            </template>
            <template #cell-producto="{ fila }">
                <CeldaProducto :producto="fila.producto" />
            </template>
            <template #cell-fecha_vencimiento="{ fila }">
                <div>{{ fecha(fila.fecha_vencimiento) }}</div>
                <p
                    class="text-[11px]"
                    :class="
                        vencimientoLote(fila.fecha_vencimiento, diasAlerta)
                            .clase
                    "
                >
                    {{
                        vencimientoLote(fila.fecha_vencimiento, diasAlerta)
                            .texto
                    }}
                </p>
            </template>
            <template #cell-stock="{ fila }">
                <p
                    v-if="
                        Number(fila.stock) > 0 &&
                        (fila.estado !== 'LIBERADO' ||
                            diasHasta(fila.fecha_vencimiento) < 0)
                    "
                    class="text-xs font-medium text-destructive"
                >
                    No disponible
                </p>
                <span class="font-semibold tabular-nums">{{
                    cant(fila.stock ?? 0)
                }}</span>
                <p
                    v-if="fila.almacenes_count > 1"
                    class="text-[11px] text-muted-foreground"
                >
                    en {{ fila.almacenes_count }} almacenes
                </p>
            </template>
            <template #cell-estado="{ fila }">
                <Etiqueta :tono="ESTADOS_LOTE[fila.estado]?.tono ?? 'gris'">{{
                    ESTADOS_LOTE[fila.estado]?.label ?? fila.estado
                }}</Etiqueta>
                <p
                    v-if="fila.motivo_estado"
                    class="mt-0.5 line-clamp-1 text-[11px] text-muted-foreground"
                    :title="fila.motivo_estado"
                >
                    {{ fila.motivo_estado }}
                </p>
            </template>
            <template #acciones="{ fila }">
                <div
                    class="inline-flex items-center gap-0.5 opacity-70 transition-opacity group-hover/fila:opacity-100"
                >
                    <button
                        v-if="puedeActual('estado')"
                        type="button"
                        class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                        title="Cambiar estado"
                        :aria-label="`Cambiar estado del lote ${fila.numero_lote}`"
                        @click="abrir(fila)"
                    >
                        <ShieldCheck class="size-3.5" />
                    </button>
                    <Link
                        :href="
                            KardexController.index({
                                query: {
                                    producto_id: fila.producto.id,
                                    lote_id: fila.id,
                                    desde: '',
                                    hasta: '',
                                },
                            })
                        "
                        class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                        title="Movimientos del lote"
                        :aria-label="`Movimientos del lote ${fila.numero_lote}`"
                    >
                        <History class="size-3.5" />
                    </Link>
                </div>
            </template>
            <template #vacio>
                <VacioListado mensaje="No hay lotes con estos filtros." />
            </template>
        </TablaDatos>

        <Paginacion
            v-model:por-pagina="filtros.per_page"
            :paginado="registros"
            @ir="irA"
        />

        <template #dialogos>
            <DialogoFormulario
                v-model:abierto="dialogo"
                titulo="Estado del lote"
                :descripcion="
                    elegido
                        ? `${elegido.numero_lote} · ${elegido.producto.nombre}`
                        : ''
                "
                :procesando="form.processing"
                texto-guardar="Guardar estado"
                @guardar="guardar"
            >
                <div v-if="elegido" class="grid gap-3">
                    <p class="text-sm">
                        Estado actual:
                        <Etiqueta
                            :tono="ESTADOS_LOTE[elegido.estado]?.tono ?? 'gris'"
                            >{{
                                ESTADOS_LOTE[elegido.estado]?.label ??
                                elegido.estado
                            }}</Etiqueta
                        >
                        <span
                            v-if="elegido.actualizado_por"
                            class="ml-1 text-xs text-muted-foreground"
                            >por {{ elegido.actualizado_por.name }}</span
                        >
                    </p>
                    <Campo
                        label="Nuevo estado"
                        requerido
                        :error="form.errors.estado"
                    >
                        <CampoSelect
                            v-model="form.estado"
                            :opciones="opcionesEstado"
                        />
                    </Campo>
                    <Campo
                        label="Motivo"
                        :requerido="form.estado !== 'LIBERADO'"
                        :error="form.errors.motivo"
                        :ayuda="
                            form.estado === 'LIBERADO'
                                ? 'El lote vuelve a estar disponible para vender y transferir.'
                                : 'El lote no se podrá vender ni transferir mientras tenga este estado.'
                        "
                    >
                        <Input
                            v-model="form.motivo"
                            maxlength="150"
                            placeholder="Ej.: pendiente de análisis de calidad"
                        />
                    </Campo>
                    <p v-if="vencido" class="text-xs text-destructive">
                        El lote está vencido: no se puede liberar.
                    </p>
                </div>
            </DialogoFormulario>
        </template>
    </PaginaMaestro>
</template>
