<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import PestanasTablas from '@/components/almacen/PestanasTablas.vue';
import { Pill, Plus } from '@lucide/vue';
import FormaFarmaceuticaController from '@/actions/App/Http/Controllers/Maestros/FormaFarmaceuticaController';
import {
    AccionesFila,
    BarraFiltros,
    Campo,
    ConfirmarEliminar,
    DialogoFormulario,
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

type Forma = { id: number; nombre: string; productos_count: number };

const props = defineProps<{
    registros: Paginado<Forma>;
    filtros: FiltrosBase;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Almacén' },
            { title: 'Tablas de productos' },
            {
                title: 'Formas farmacéuticas',
                href: FormaFarmaceuticaController.index().url,
            },
        ],
    },
});

const { filtros, ordenar, irA } = useListado(props.filtros);

const m = useMantenimiento<Forma, { nombre: string }>({
    store: FormaFarmaceuticaController.store,
    update: FormaFarmaceuticaController.update,
    destroy: FormaFarmaceuticaController.destroy,
    vacio: () => ({ nombre: '' }),
    desde: (r) => ({ nombre: r.nombre }),
});
const { form } = m;

const columnas: Columna[] = [
    { key: 'nombre', label: 'Forma farmacéutica', sortable: true },
    {
        key: 'productos_count',
        label: 'Productos',
        sortable: true,
        align: 'right',
        class: 'w-32',
    },
];
</script>

<template>
    <PaginaMaestro
        titulo="Formas farmacéuticas"
        descripcion="Tabletas, cápsulas, jarabes, inyectables…"
        :icono="Pill"
    >
        <template #acciones>
            <Button v-if="puedeActual('crear')" size="sm" @click="m.nuevo()"
                ><Plus /> Nueva forma</Button
            >
        </template>

        <PestanasTablas />

        <BarraFiltros
            v-model:q="filtros.q"
            :con-estado="false"
            placeholder="Buscar forma farmacéutica…"
        />

        <TablaDatos
            :columnas="columnas"
            :filas="registros.data"
            :sort="filtros.sort"
            :dir="filtros.dir"
            @ordenar="ordenar"
            @fila="m.editar"
        >
            <template #cell-nombre="{ fila }"
                ><span class="font-medium">{{ fila.nombre }}</span></template
            >
            <template #cell-productos_count="{ fila }">{{
                cant(fila.productos_count)
            }}</template>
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
                        ? 'Editar forma farmacéutica'
                        : 'Nueva forma farmacéutica'
                "
                :procesando="form.processing"
                ancho="sm"
                @guardar="m.guardar"
            >
                <Campo label="Nombre" requerido :error="form.errors.nombre">
                    <Input v-model="form.nombre" v-focus maxlength="100" />
                </Campo>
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
