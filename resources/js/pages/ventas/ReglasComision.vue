<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { Link } from '@inertiajs/vue3';
import { BadgePercent, Plus, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import ComisionController from '@/actions/App/Http/Controllers/Ventas/ComisionController';
import ReglaComisionController from '@/actions/App/Http/Controllers/Ventas/ReglaComisionController';
import SelectorVentaController from '@/actions/App/Http/Controllers/Ventas/SelectorVentaController';
import BuscadorProductos from '@/components/compras/BuscadorProductos.vue';
import type { ProductoOpcion } from '@/components/compras/requerimientos';
import {
    AccionesFila,
    BarraFiltros,
    Campo,
    CampoSelect,
    ConfirmarEliminar,
    DialogoFormulario,
    EstadoActivo,
    Interruptor,
    PaginaMaestro,
    Paginacion,
    TablaDatos,
} from '@/components/maestros';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useListado } from '@/composables/useListado';
import { useMantenimiento } from '@/composables/useMantenimiento';
import { fecha, num } from '@/lib/formato';
import type { Columna, FiltrosBase, Paginado } from '@/types/maestros';

type Regla = {
    id: number;
    vendedor_id: number | null;
    categoria_id: number | null;
    laboratorio_id: number | null;
    producto_id: number | null;
    porcentaje: string;
    prioridad: number;
    vigente_desde: string | null;
    vigente_hasta: string | null;
    activo: boolean;
    vendedor: { id: number; nombres: string } | null;
    categoria: { id: number; nombre: string } | null;
    laboratorio: { id: number; nombre: string } | null;
    producto: { id: number; codigo: string; nombre: string } | null;
};

type Datos = {
    vendedor_id: number | null;
    categoria_id: number | null;
    laboratorio_id: number | null;
    producto_id: number | null;
    porcentaje: number | string;
    prioridad: number | string;
    vigente_desde: string | null;
    vigente_hasta: string | null;
    activo: boolean;
};

const props = defineProps<{
    registros: Paginado<Regla>;
    filtros: FiltrosBase & { vendedor_id?: string };
    vendedores: {
        id: number;
        nombres: string;
        comision_porcentaje: string;
        base_comision: string;
    }[];
    categorias: { id: number; nombre: string }[];
    laboratorios: { id: number; nombre: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Ventas' },
            { title: 'Comisiones', href: ComisionController.index().url },
            {
                title: 'Reglas de comisión',
                href: ReglaComisionController.index().url,
            },
        ],
    },
});

const { filtros, ordenar, irA } = useListado(props.filtros);

const producto = ref<{ id: number; codigo: string; nombre: string } | null>(
    null,
);
const m = useMantenimiento<Regla, Datos>({
    store: ReglaComisionController.store,
    update: ReglaComisionController.update,
    destroy: ReglaComisionController.destroy,
    vacio: () => {
        producto.value = null;

        return {
            vendedor_id: null,
            categoria_id: null,
            laboratorio_id: null,
            producto_id: null,
            porcentaje: '',
            prioridad: 0,
            vigente_desde: null,
            vigente_hasta: null,
            activo: true,
        };
    },
    desde: (r) => {
        producto.value = r.producto;

        return {
            vendedor_id: r.vendedor_id,
            categoria_id: r.categoria_id,
            laboratorio_id: r.laboratorio_id,
            producto_id: r.producto_id,
            porcentaje: r.porcentaje,
            prioridad: r.prioridad,
            vigente_desde: r.vigente_desde?.slice(0, 10) ?? null,
            vigente_hasta: r.vigente_hasta?.slice(0, 10) ?? null,
            activo: r.activo,
        };
    },
});
const { form } = m;

const elegirProducto = (p: ProductoOpcion) => {
    producto.value = { id: p.id, codigo: p.codigo, nombre: p.nombre };
    form.producto_id = p.id;
};
const quitarProducto = () => {
    producto.value = null;
    form.producto_id = null;
};
const urlProductos = (q: string) =>
    SelectorVentaController.productos.url({ query: { q } });

const opciones = <T extends { id: number }>(
    lista: T[],
    label: (x: T) => string,
) => lista.map((x) => ({ value: x.id, label: label(x) }));
const opcionesVendedor = computed(() =>
    opciones(
        props.vendedores,
        (v) => `${v.nombres} (base ${num(v.comision_porcentaje)} %)`,
    ),
);
const opcionesCategoria = computed(() =>
    opciones(props.categorias, (c) => c.nombre),
);
const opcionesLaboratorio = computed(() =>
    opciones(props.laboratorios, (l) => l.nombre),
);
const filtroVendedor = computed(() => [
    { value: '', label: 'Todas las reglas' },
    { value: 'todos', label: 'Generales (todos los vendedores)' },
    ...props.vendedores.map((v) => ({ value: String(v.id), label: v.nombres })),
]);

const alcance = (r: Regla) =>
    r.producto
        ? `Producto ${r.producto.codigo} · ${r.producto.nombre}`
        : r.laboratorio
          ? `Laboratorio ${r.laboratorio.nombre}`
          : r.categoria
            ? `Categoría ${r.categoria.nombre}`
            : 'Todos los productos';

const columnas: Columna[] = [
    { key: 'alcance', label: 'Aplica a' },
    { key: 'vendedor', label: 'Vendedor', class: 'w-44' },
    {
        key: 'porcentaje',
        label: '%',
        sortable: true,
        align: 'right',
        class: 'w-20',
    },
    {
        key: 'prioridad',
        label: 'Prioridad',
        sortable: true,
        align: 'right',
        class: 'w-24',
    },
    { key: 'vigencia', label: 'Vigencia', class: 'w-44' },
    { key: 'activo', label: 'Estado', class: 'w-24' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Reglas de comisión"
        descripcion="Porcentajes por producto, laboratorio o categoría. Gana la regla vigente más específica; sin regla se usa el porcentaje del vendedor"
        :icono="BadgePercent"
    >
        <template #acciones>
            <Button variant="outline" size="sm" as-child>
                <Link :href="ComisionController.index()">Comisiones</Link>
            </Button>
            <Button v-if="puedeActual('crear')" size="sm" @click="m.nuevo()"
                ><Plus /> Nueva regla</Button
            >
        </template>

        <BarraFiltros
            v-model:q="filtros.q"
            v-model:estado="filtros.estado"
            placeholder="Producto, laboratorio o categoría…"
        >
            <CampoSelect
                v-model="filtros.vendedor_id"
                :opciones="filtroVendedor"
                class="w-52 bg-background"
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
            <template #cell-alcance="{ fila }">
                <span class="font-medium">{{ alcance(fila) }}</span>
            </template>
            <template #cell-vendedor="{ fila }">{{
                fila.vendedor?.nombres ?? 'Todos'
            }}</template>
            <template #cell-porcentaje="{ fila }">
                <span class="tabular-nums">{{ num(fila.porcentaje) }}</span>
            </template>
            <template #cell-vigencia="{ fila }">
                <span class="text-xs text-muted-foreground">
                    {{
                        fila.vigente_desde || fila.vigente_hasta
                            ? `${fecha(fila.vigente_desde)} – ${fecha(fila.vigente_hasta)}`
                            : 'Siempre'
                    }}
                </span>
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
                :titulo="m.editando.value ? 'Editar regla' : 'Nueva regla'"
                :procesando="form.processing"
                @guardar="m.guardar"
            >
                <div class="grid grid-cols-2 gap-3">
                    <Campo
                        label="Vendedor"
                        :error="form.errors.vendedor_id"
                        class="col-span-2"
                    >
                        <CampoSelect
                            v-model="form.vendedor_id"
                            :opciones="opcionesVendedor"
                            vacio="Todos los vendedores"
                        />
                    </Campo>
                    <Campo
                        label="Producto"
                        :error="form.errors.producto_id"
                        ayuda="Si indica un producto, la regla solo aplica a él."
                        class="col-span-2"
                    >
                        <div
                            v-if="producto"
                            class="flex h-8 items-center justify-between rounded-md border px-2 text-sm"
                        >
                            <span class="truncate"
                                ><span class="font-mono text-xs">{{
                                    producto.codigo
                                }}</span>
                                · {{ producto.nombre }}</span
                            >
                            <button
                                type="button"
                                class="text-muted-foreground hover:text-foreground"
                                aria-label="Quitar producto"
                                @click="quitarProducto"
                            >
                                <X class="size-3.5" />
                            </button>
                        </div>
                        <BuscadorProductos
                            v-else
                            :almacen-id="null"
                            :agregados="[]"
                            :url="urlProductos"
                            placeholder="Buscar producto (opcional)…"
                            @elegir="elegirProducto"
                        />
                    </Campo>
                    <Campo
                        label="Laboratorio"
                        :error="form.errors.laboratorio_id"
                    >
                        <CampoSelect
                            v-model="form.laboratorio_id"
                            :opciones="opcionesLaboratorio"
                            vacio="Todos"
                        />
                    </Campo>
                    <Campo label="Categoría" :error="form.errors.categoria_id">
                        <CampoSelect
                            v-model="form.categoria_id"
                            :opciones="opcionesCategoria"
                            vacio="Todas"
                        />
                    </Campo>
                    <Campo
                        label="Porcentaje"
                        requerido
                        :error="form.errors.porcentaje"
                    >
                        <Input
                            v-model="form.porcentaje"
                            type="number"
                            min="0"
                            max="100"
                            step="0.01"
                        />
                    </Campo>
                    <Campo
                        label="Prioridad"
                        :error="form.errors.prioridad"
                        ayuda="Desempata reglas del mismo nivel."
                    >
                        <Input
                            v-model="form.prioridad"
                            type="number"
                            min="0"
                            max="9999"
                        />
                    </Campo>
                    <Campo
                        label="Vigente desde"
                        :error="form.errors.vigente_desde"
                    >
                        <Input v-model="form.vigente_desde" type="date" />
                    </Campo>
                    <Campo
                        label="Vigente hasta"
                        :error="form.errors.vigente_hasta"
                    >
                        <Input v-model="form.vigente_hasta" type="date" />
                    </Campo>
                    <Interruptor v-model="form.activo" label="Activa" />
                </div>
            </DialogoFormulario>

            <ConfirmarEliminar
                :nombre="m.aEliminar.value ? alcance(m.aEliminar.value) : ''"
                :procesando="m.eliminando.value"
                @confirmar="m.eliminar"
                @cancelar="m.aEliminar.value = null"
            />
        </template>
    </PaginaMaestro>
</template>
