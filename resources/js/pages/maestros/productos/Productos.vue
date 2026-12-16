<script setup lang="ts">
import { Package, Plus, Snowflake, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import ProductoController from '@/actions/App/Http/Controllers/Maestros/ProductoController';
import {
    AccionesFila,
    BarraFiltros,
    CampoSelect,
    ConfirmarEliminar,
    DialogoFormulario,
    EstadoActivo,
    Etiqueta,
    PaginaMaestro,
    Paginacion,
    TablaDatos,
} from '@/components/maestros';
import FormularioProducto from '@/components/maestros/productos/FormularioProducto.vue';
import { CONDICIONES_VENTA } from '@/components/maestros/productos/tipos';
import type {
    DatosProducto,
    Producto,
    Unidad,
} from '@/components/maestros/productos/tipos';
import { Button } from '@/components/ui/button';
import { useListado } from '@/composables/useListado';
import { useMantenimiento } from '@/composables/useMantenimiento';
import { cant, soles } from '@/lib/formato';
import type { Columna, FiltrosBase, Paginado, Ref } from '@/types/maestros';

const props = defineProps<{
    registros: Paginado<Producto>;
    filtros: FiltrosBase & {
        categoria_id: string;
        laboratorio_id: string;
        condicion_venta: string;
    };
    categorias: Ref[];
    laboratorios: Ref[];
    formas: Ref[];
    unidades: Unidad[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Productos' },
            {
                title: 'Catálogo de productos',
                href: ProductoController.index().url,
            },
        ],
    },
});

const { filtros, ordenar, irA } = useListado(props.filtros);

const catalogos = computed(() => ({
    categorias: props.categorias,
    laboratorios: props.laboratorios,
    formas: props.formas,
    unidades: props.unidades,
}));

const unidadNIU = () =>
    props.unidades.find((u) => u.codigo === 'NIU')?.id ??
    props.unidades[0]?.id ??
    null;

const m = useMantenimiento<Producto, DatosProducto>({
    store: ProductoController.store,
    update: ProductoController.update,
    destroy: ProductoController.destroy,
    vacio: () => ({
        codigo: '',
        codigo_digemid: null,
        nombre: '',
        principio_activo: null,
        concentracion: null,
        categoria_id: null,
        laboratorio_id: null,
        forma_farmaceutica_id: null,
        registro_sanitario: null,
        vencimiento_registro: null,
        tipo_afectacion_igv: '10',
        condicion_venta: 'LIBRE',
        controlado: false,
        condicion_almacenamiento: 'AMBIENTE',
        temperatura_min: null,
        temperatura_max: null,
        stock_minimo: '0',
        stock_maximo: null,
        activo: true,
        presentaciones: [
            {
                id: null,
                unidad_medida_id: unidadNIU(),
                nombre: 'Unidad',
                factor: 1,
                codigo_barras: null,
                precio_venta: '',
                es_compra: true,
                es_venta: true,
                activo: true,
            },
        ],
    }),
    desde: (r) => ({
        codigo: r.codigo,
        codigo_digemid: r.codigo_digemid,
        nombre: r.nombre,
        principio_activo: r.principio_activo,
        concentracion: r.concentracion,
        categoria_id: r.categoria_id,
        laboratorio_id: r.laboratorio_id,
        forma_farmaceutica_id: r.forma_farmaceutica_id,
        registro_sanitario: r.registro_sanitario,
        vencimiento_registro: r.vencimiento_registro?.slice(0, 10) ?? null,
        tipo_afectacion_igv: r.tipo_afectacion_igv,
        condicion_venta: r.condicion_venta,
        controlado: r.controlado,
        condicion_almacenamiento: r.condicion_almacenamiento,
        temperatura_min: r.temperatura_min,
        temperatura_max: r.temperatura_max,
        stock_minimo: r.stock_minimo,
        stock_maximo: r.stock_maximo,
        activo: r.activo,
        presentaciones: [...r.presentaciones]
            .sort((a, b) => Number(a.factor) - Number(b.factor))
            .map((p) => ({
                id: p.id,
                unidad_medida_id: p.unidad_medida_id,
                nombre: p.nombre,
                factor: Number(p.factor),
                codigo_barras: p.codigo_barras,
                precio_venta: Number(p.precio_venta).toFixed(2),
                es_compra: p.es_compra,
                es_venta: p.es_venta,
                activo: p.activo,
            })),
    }),
});
const { form } = m;

const filtroCategoria = computed(() => [
    { value: '', label: 'Todas las categorías' },
    ...props.categorias.map((c) => ({ value: String(c.id), label: c.nombre })),
]);
const filtroLaboratorio = computed(() => [
    { value: '', label: 'Todos los laboratorios' },
    ...props.laboratorios.map((l) => ({
        value: String(l.id),
        label: l.nombre,
    })),
]);
const filtroCondicion = [
    { value: '', label: 'Toda condición' },
    ...CONDICIONES_VENTA,
];

const presentacionVenta = (p: Producto) =>
    p.presentaciones.find((x) => x.es_venta) ?? p.presentaciones[0];
const bajoMinimo = (p: Producto) =>
    Number(p.stock_total ?? 0) < Number(p.stock_minimo);

const columnas: Columna[] = [
    { key: 'codigo', label: 'Código', sortable: true, class: 'w-24' },
    { key: 'nombre', label: 'Producto', sortable: true },
    {
        key: 'laboratorio',
        label: 'Laboratorio',
        class: 'hidden w-40 lg:table-cell',
    },
    {
        key: 'categoria',
        label: 'Categoría',
        class: 'hidden w-40 xl:table-cell',
    },
    { key: 'precio', label: 'Precio venta', align: 'right', class: 'w-36' },
    {
        key: 'stock_total',
        label: 'Stock',
        sortable: true,
        align: 'right',
        class: 'w-28',
    },
    { key: 'activo', label: 'Estado', class: 'w-24' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Catálogo de productos"
        descripcion="Productos farmacéuticos, presentaciones, precios y condiciones de almacenamiento"
        :icono="Package"
    >
        <template #acciones>
            <Button size="sm" @click="m.nuevo()"
                ><Plus /> Nuevo producto</Button
            >
        </template>

        <BarraFiltros
            v-model:q="filtros.q"
            v-model:estado="filtros.estado"
            placeholder="Código, nombre, principio activo, registro…"
        >
            <CampoSelect
                v-model="filtros.categoria_id"
                :opciones="filtroCategoria"
                class="w-48 bg-background"
            />
            <CampoSelect
                v-model="filtros.laboratorio_id"
                :opciones="filtroLaboratorio"
                class="w-48 bg-background"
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
            @fila="m.editar"
        >
            <template #cell-codigo="{ fila }"
                ><span class="font-mono text-xs">{{
                    fila.codigo
                }}</span></template
            >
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
                            ]
                                .filter(Boolean)
                                .join(' · ') || '—'
                        }}
                    </p>
                </div>
            </template>
            <template #cell-laboratorio="{ fila }"
                ><span class="line-clamp-1">{{
                    fila.laboratorio?.nombre ?? '—'
                }}</span></template
            >
            <template #cell-categoria="{ fila }"
                ><span class="line-clamp-1 text-muted-foreground">{{
                    fila.categoria?.nombre ?? '—'
                }}</span></template
            >
            <template #cell-precio="{ fila }">
                <template v-if="presentacionVenta(fila)">
                    <div class="font-medium">
                        {{ soles(presentacionVenta(fila)!.precio_venta) }}
                    </div>
                    <div class="text-[11px] text-muted-foreground">
                        {{ presentacionVenta(fila)!.nombre }}
                    </div>
                </template>
                <span v-else>—</span>
            </template>
            <template #cell-stock_total="{ fila }">
                <span
                    class="inline-flex items-center gap-1"
                    :class="{
                        'font-medium text-amber-600 dark:text-amber-400':
                            bajoMinimo(fila),
                    }"
                >
                    <TriangleAlert v-if="bajoMinimo(fila)" class="size-3" />
                    {{ cant(fila.stock_total ?? 0) }}
                </span>
                <div class="text-[11px] text-muted-foreground">
                    {{ fila.unidad_minima?.codigo }}
                </div>
            </template>
            <template #cell-activo="{ fila }"
                ><EstadoActivo :activo="fila.activo"
            /></template>
            <template #acciones="{ fila }">
                <AccionesFila
                    @editar="m.editar(fila)"
                    @eliminar="m.confirmarEliminar(fila)"
                />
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
