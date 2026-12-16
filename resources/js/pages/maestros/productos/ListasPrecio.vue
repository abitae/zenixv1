<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import PestanasTablas from '@/components/almacen/PestanasTablas.vue';
import { Plus, Star, Tags } from '@lucide/vue';
import { computed } from 'vue';
import ListaPrecioController from '@/actions/App/Http/Controllers/Maestros/ListaPrecioController';
import {
    AccionesFila,
    BarraFiltros,
    Campo,
    CampoSelect,
    ConfirmarEliminar,
    DialogoFormulario,
    EstadoActivo,
    Etiqueta,
    Interruptor,
    PaginaMaestro,
    Paginacion,
    TablaDatos,
} from '@/components/maestros';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useListado } from '@/composables/useListado';
import { useMantenimiento } from '@/composables/useMantenimiento';
import { cant } from '@/lib/formato';
import type { Columna, FiltrosBase, Paginado } from '@/types/maestros';

type Moneda = { id: number; codigo: string; nombre: string };
type Lista = {
    id: number;
    nombre: string;
    moneda_id: number;
    moneda: { id: number; codigo: string; simbolo: string };
    es_defecto: boolean;
    activo: boolean;
    detalles_count: number;
    clientes_count: number;
};

const props = defineProps<{
    registros: Paginado<Lista>;
    filtros: FiltrosBase;
    monedas: Moneda[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Almacén' },
            { title: 'Tablas de productos' },
            {
                title: 'Listas de precio',
                href: ListaPrecioController.index().url,
            },
        ],
    },
});

const { filtros, ordenar, irA } = useListado(props.filtros);

type Form = {
    nombre: string;
    moneda_id: number | null;
    es_defecto: boolean;
    activo: boolean;
};
const m = useMantenimiento<Lista, Form>({
    store: ListaPrecioController.store,
    update: ListaPrecioController.update,
    destroy: ListaPrecioController.destroy,
    vacio: () => ({
        nombre: '',
        moneda_id: props.monedas[0]?.id ?? null,
        es_defecto: false,
        activo: true,
    }),
    desde: (r) => ({
        nombre: r.nombre,
        moneda_id: r.moneda_id,
        es_defecto: r.es_defecto,
        activo: r.activo,
    }),
});
const { form } = m;

const opcionesMoneda = computed(() =>
    props.monedas.map((x) => ({
        value: x.id,
        label: `${x.codigo} — ${x.nombre}`,
    })),
);

const columnas: Columna[] = [
    { key: 'nombre', label: 'Lista de precio', sortable: true },
    { key: 'moneda', label: 'Moneda', class: 'w-24' },
    {
        key: 'detalles_count',
        label: 'Precios especiales',
        sortable: true,
        align: 'right',
        class: 'w-40',
    },
    {
        key: 'clientes_count',
        label: 'Clientes',
        sortable: true,
        align: 'right',
        class: 'w-28',
    },
    { key: 'activo', label: 'Estado', class: 'w-28' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Listas de precio"
        descripcion="Tarifas por tipo de cliente; los precios no definidos usan el precio base del producto"
        :icono="Tags"
    >
        <template #acciones>
            <Button v-if="puedeActual('crear')" size="sm" @click="m.nuevo()"
                ><Plus /> Nueva lista</Button
            >
        </template>

        <PestanasTablas />

        <BarraFiltros
            v-model:q="filtros.q"
            v-model:estado="filtros.estado"
            placeholder="Buscar lista…"
        />

        <TablaDatos
            :columnas="columnas"
            :filas="registros.data"
            :sort="filtros.sort"
            :dir="filtros.dir"
            @ordenar="ordenar"
            @fila="m.editar"
        >
            <template #cell-nombre="{ fila }">
                <span class="inline-flex items-center gap-2 font-medium">
                    {{ fila.nombre }}
                    <Etiqueta v-if="fila.es_defecto" tono="ambar"
                        ><Star /> Por defecto</Etiqueta
                    >
                </span>
            </template>
            <template #cell-moneda="{ fila }">
                <span class="font-mono text-xs">{{ fila.moneda.codigo }}</span>
            </template>
            <template #cell-detalles_count="{ fila }">{{
                cant(fila.detalles_count)
            }}</template>
            <template #cell-clientes_count="{ fila }">{{
                cant(fila.clientes_count)
            }}</template>
            <template #cell-activo="{ fila }"
                ><EstadoActivo :activo="fila.activo" si="Activa" no="Inactiva"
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
                        ? 'Editar lista de precio'
                        : 'Nueva lista de precio'
                "
                :procesando="form.processing"
                ancho="sm"
                @guardar="m.guardar"
            >
                <div class="grid gap-3">
                    <Campo label="Nombre" requerido :error="form.errors.nombre">
                        <Input v-model="form.nombre" v-focus maxlength="100" />
                    </Campo>
                    <Campo
                        label="Moneda"
                        requerido
                        :error="form.errors.moneda_id"
                    >
                        <CampoSelect
                            v-model="form.moneda_id"
                            :opciones="opcionesMoneda"
                        />
                    </Campo>
                    <Interruptor
                        v-model="form.es_defecto"
                        label="Lista por defecto"
                        descripcion="Se asigna a los clientes sin lista."
                    />
                    <Interruptor v-model="form.activo" label="Activa" />
                </div>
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
