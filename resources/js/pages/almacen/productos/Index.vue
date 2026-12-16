<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { Link, router } from '@inertiajs/vue3';
import {
    Eye,
    History,
    Package,
    Pencil,
    Plus,
    Snowflake,
    Trash2,
} from '@lucide/vue';
import { computed } from 'vue';
import KardexController from '@/actions/App/Http/Controllers/Almacen/KardexController';
import ProductoController from '@/actions/App/Http/Controllers/Maestros/ProductoController';
import { vencimientoLote } from '@/components/almacen/inventario';
import {
    BarraFiltros,
    BotonExportar,
    CampoSelect,
    ConfirmarEliminar,
    DialogoFormulario,
    EstadoActivo,
    Etiqueta,
    PaginaMaestro,
    Paginacion,
    PestanasEstado,
    TablaDatos,
    VacioListado,
} from '@/components/maestros';
import FormularioProducto from '@/components/maestros/productos/FormularioProducto.vue';
import { CONDICIONES_VENTA } from '@/components/maestros/productos/tipos';
import type {
    DatosProducto,
    FilaProducto,
    Unidad,
} from '@/components/maestros/productos/tipos';
import { Button } from '@/components/ui/button';
import { useListado } from '@/composables/useListado';
import { useProductoFormulario } from '@/composables/useProductoFormulario';
import { cant, fecha, num, soles } from '@/lib/formato';
import type { Columna, FiltrosBase, Paginado, Ref } from '@/types/maestros';

const props = defineProps<{
    registros: Paginado<FilaProducto>;
    filtros: FiltrosBase & {
        stock: string;
        almacen_id: string;
        categoria_id: string;
        laboratorio_id: string;
        condicion_venta: string;
    };
    conteo: Record<string, number>;
    valorizado: number;
    diasAlerta: number;
    almacenes: { id: number; codigo: string; nombre: string }[];
    categorias: Ref[];
    laboratorios: Ref[];
    formas: Ref[];
    unidades: Unidad[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Almacén' },
            { title: 'Productos', href: ProductoController.index().url },
        ],
    },
});

const { filtros, ordenar, irA, hayFiltros, restablecer } = useListado(
    props.filtros,
);

const { m, form, catalogos } = useProductoFormulario(props);

const pestanas = computed(() => [
    { valor: '', label: 'Todos', cantidad: props.conteo[''] ?? 0 },
    {
        valor: 'con_stock',
        label: 'Con stock',
        cantidad: props.conteo.con_stock ?? 0,
    },
    {
        valor: 'bajo_minimo',
        label: 'Bajo el mínimo',
        cantidad: props.conteo.bajo_minimo ?? 0,
    },
    {
        valor: 'sin_stock',
        label: 'Sin stock',
        cantidad: props.conteo.sin_stock ?? 0,
    },
    {
        valor: 'sobre_maximo',
        label: 'Sobre el máximo',
        cantidad: props.conteo.sobre_maximo ?? 0,
    },
]);

const opciones = (lista: { id: number; nombre: string }[], todos: string) => [
    { value: '', label: todos },
    ...lista.map((x) => ({ value: String(x.id), label: x.nombre })),
];
const filtroAlmacen = computed(() =>
    opciones(props.almacenes, 'Todos los almacenes'),
);
const filtroCategoria = computed(() =>
    opciones(props.categorias, 'Todas las categorías'),
);
const filtroLaboratorio = computed(() =>
    opciones(props.laboratorios, 'Todos los laboratorios'),
);
const filtroCondicion = [
    { value: '', label: 'Toda condición' },
    ...CONDICIONES_VENTA,
];
const almacenElegido = computed(() =>
    props.almacenes.find((a) => String(a.id) === String(filtros.almacen_id)),
);

const presentacionVenta = (p: FilaProducto) =>
    p.presentaciones.find((x) => x.es_venta) ?? p.presentaciones[0];

const abrir = (p: FilaProducto) => router.visit(ProductoController.show(p.id));
const urlKardex = (p: FilaProducto) =>
    KardexController.index({
        query: {
            producto_id: p.id,
            ...(filtros.almacen_id ? { almacen_id: filtros.almacen_id } : {}),
        },
    });

const columnas: Columna[] = [
    { key: 'codigo', label: 'Código', sortable: true, class: 'w-24' },
    { key: 'nombre', label: 'Producto', sortable: true },
    { key: 'precio', label: 'Precio venta', align: 'right', class: 'w-32' },
    {
        key: 'stock',
        label: 'Stock',
        sortable: true,
        align: 'right',
        class: 'w-32',
    },
    {
        key: 'proximo_vencimiento',
        label: 'Próx. vencimiento',
        sortable: true,
        class: 'hidden w-36 lg:table-cell',
    },
    {
        key: 'valorizado',
        label: 'Valorizado',
        sortable: true,
        align: 'right',
        class: 'hidden w-28 xl:table-cell',
    },
    { key: 'activo', label: 'Estado', class: 'w-24' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Productos"
        descripcion="Catálogo, precios y existencias en unidad mínima, con alertas de mínimo, máximo y vencimiento"
        :icono="Package"
    >
        <template #acciones>
            <BotonExportar />
            <Button v-if="puedeActual('crear')" size="sm" @click="m.nuevo()"
                ><Plus /> Nuevo producto</Button
            >
        </template>

        <PestanasEstado v-model="filtros.stock" :pestanas="pestanas" />

        <BarraFiltros
            v-model:q="filtros.q"
            v-model:estado="filtros.estado"
            :limpiable="hayFiltros"
            @limpiar="restablecer"
            placeholder="Código, nombre, principio activo, registro…"
        >
            <CampoSelect
                v-model="filtros.almacen_id"
                :opciones="filtroAlmacen"
                class="w-44 bg-background"
            />
            <CampoSelect
                v-model="filtros.laboratorio_id"
                :opciones="filtroLaboratorio"
                class="w-48 bg-background"
            />
            <CampoSelect
                v-model="filtros.categoria_id"
                :opciones="filtroCategoria"
                class="w-44 bg-background"
            />
            <CampoSelect
                v-model="filtros.condicion_venta"
                :opciones="filtroCondicion"
                class="w-40 bg-background"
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
            <template #cell-codigo="{ fila }">
                <span class="font-mono text-xs">{{ fila.codigo }}</span>
            </template>
            <template #cell-nombre="{ fila }">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="font-medium">{{ fila.nombre }}</span>
                        <Etiqueta
                            v-if="fila.condicion_venta !== 'LIBRE'"
                            tono="violeta"
                            >{{
                                fila.condicion_venta === 'RECETA'
                                    ? 'Receta'
                                    : 'Receta retenida'
                            }}</Etiqueta
                        >
                        <Etiqueta v-if="fila.controlado" tono="rojo"
                            >Controlado</Etiqueta
                        >
                        <Etiqueta
                            v-if="fila.condicion_almacenamiento !== 'AMBIENTE'"
                            tono="cian"
                            ><Snowflake />
                            {{
                                fila.condicion_almacenamiento === 'REFRIGERADO'
                                    ? '2–8 °C'
                                    : 'Congelado'
                            }}</Etiqueta
                        >
                    </div>
                    <p class="truncate text-xs text-muted-foreground">
                        {{
                            [
                                fila.principio_activo,
                                fila.concentracion,
                                fila.forma_farmaceutica?.nombre,
                                fila.laboratorio?.nombre,
                            ]
                                .filter(Boolean)
                                .join(' · ') || '—'
                        }}
                    </p>
                </div>
            </template>
            <template #cell-precio="{ fila }">
                <template v-if="presentacionVenta(fila)">
                    <div class="font-medium tabular-nums">
                        {{ soles(presentacionVenta(fila)!.precio_venta) }}
                    </div>
                    <div class="text-[11px] text-muted-foreground">
                        {{ presentacionVenta(fila)!.nombre }}
                    </div>
                </template>
                <span v-else>—</span>
            </template>
            <template #cell-stock="{ fila }">
                <span
                    class="font-semibold tabular-nums"
                    :class="{ 'text-destructive': Number(fila.stock) <= 0 }"
                    >{{ cant(fila.stock) }}</span
                >
                <span class="ml-1 text-[11px] text-muted-foreground">{{
                    fila.unidad_minima?.codigo
                }}</span>
                <p
                    title="Lotes liberados y vigentes, menos reservas"
                    class="text-[11px] text-muted-foreground tabular-nums"
                >
                    {{ cant(fila.disponible) }} disponible
                    <span v-if="Number(fila.reservado)">
                        · {{ cant(fila.reservado) }} reservado</span
                    >
                </p>
                <div
                    v-if="
                        fila.almacenes_bajo_minimo ||
                        fila.almacenes_sobre_maximo
                    "
                    class="mt-0.5 flex justify-end"
                >
                    <Etiqueta
                        v-if="fila.almacenes_bajo_minimo"
                        tono="rojo"
                        :title="`Mínimo ${cant(fila.stock_minimo)} por almacén`"
                    >
                        Bajo mínimo{{
                            almacenElegido
                                ? ''
                                : ` (${fila.almacenes_bajo_minimo})`
                        }}
                    </Etiqueta>
                    <Etiqueta
                        v-else
                        tono="violeta"
                        :title="`Máximo ${cant(fila.stock_maximo)} por almacén`"
                    >
                        Sobre máx.{{
                            almacenElegido
                                ? ''
                                : ` (${fila.almacenes_sobre_maximo})`
                        }}
                    </Etiqueta>
                </div>
            </template>
            <template #cell-proximo_vencimiento="{ fila }">
                <template v-if="fila.proximo_vencimiento">
                    <div>{{ fecha(fila.proximo_vencimiento) }}</div>
                    <p
                        class="text-[11px]"
                        :class="
                            vencimientoLote(
                                fila.proximo_vencimiento,
                                diasAlerta,
                            ).clase
                        "
                    >
                        {{
                            vencimientoLote(
                                fila.proximo_vencimiento,
                                diasAlerta,
                            ).texto
                        }}
                    </p>
                </template>
                <span v-else class="text-xs text-muted-foreground">—</span>
            </template>
            <template #cell-valorizado="{ fila }">
                <span class="tabular-nums">S/ {{ num(fila.valorizado) }}</span>
            </template>
            <template #cell-activo="{ fila }">
                <EstadoActivo :activo="fila.activo" />
            </template>
            <template #acciones="{ fila }">
                <div
                    class="inline-flex items-center gap-0.5 opacity-70 transition-opacity group-hover/fila:opacity-100"
                >
                    <Link
                        :href="ProductoController.show(fila.id)"
                        class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                        title="Ver ficha"
                        :aria-label="`Ver ficha de ${fila.nombre}`"
                    >
                        <Eye class="size-3.5" />
                    </Link>
                    <Link
                        :href="urlKardex(fila)"
                        class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                        title="Ver kardex"
                        :aria-label="`Ver kardex de ${fila.nombre}`"
                    >
                        <History class="size-3.5" />
                    </Link>
                    <button
                        v-if="puedeActual('editar')"
                        type="button"
                        class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                        title="Editar"
                        :aria-label="`Editar ${fila.nombre}`"
                        @click="m.editar(fila)"
                    >
                        <Pencil class="size-3.5" />
                    </button>
                    <button
                        v-if="puedeActual('eliminar')"
                        type="button"
                        class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                        title="Eliminar"
                        :aria-label="`Eliminar ${fila.nombre}`"
                        @click="m.confirmarEliminar(fila)"
                    >
                        <Trash2 class="size-3.5" />
                    </button>
                </div>
            </template>
            <template #vacio>
                <VacioListado mensaje="No hay productos con estos filtros.">
                    <Button
                        v-if="puedeActual('crear')"
                        size="sm"
                        @click="m.nuevo()"
                        ><Plus /> Nuevo producto</Button
                    >
                </VacioListado>
            </template>
            <template #pie>
                <tr class="border-t bg-muted/30 text-sm">
                    <td
                        :colspan="columnas.length + 1"
                        class="px-3 py-2 text-right"
                    >
                        <span class="text-muted-foreground"
                            >Inventario valorizado{{
                                almacenElegido
                                    ? ` (${almacenElegido.nombre})`
                                    : ''
                            }}:</span
                        >
                        <strong class="ml-2 tabular-nums"
                            >S/ {{ num(valorizado) }}</strong
                        >
                        <span class="ml-3 text-xs text-muted-foreground"
                            >El mínimo y el máximo son por almacén.</span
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
            <DialogoFormulario
                v-model:abierto="m.abierto.value"
                :titulo="
                    m.editando.value
                        ? `Editar producto ${m.editando.value.codigo}`
                        : 'Nuevo producto'
                "
                descripcion="El stock se controla en la presentación de factor 1 (unidad mínima)."
                :procesando="form.processing"
                ancho="xl"
                @guardar="m.guardar"
            >
                <FormularioProducto :form="form" :catalogos="catalogos" />
            </DialogoFormulario>

            <ConfirmarEliminar
                :nombre="m.aEliminar.value?.nombre"
                :procesando="m.eliminando.value"
                @confirmar="m.eliminar"
                @cancelar="m.aEliminar.value = null"
            />
        </template>
    </PaginaMaestro>
</template>
