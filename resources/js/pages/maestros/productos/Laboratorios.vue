<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import PestanasTablas from '@/components/almacen/PestanasTablas.vue';
import { FlaskConical, Plus } from '@lucide/vue';
import LaboratorioController from '@/actions/App/Http/Controllers/Maestros/LaboratorioController';
import {
    AccionesFila,
    BarraFiltros,
    Campo,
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
import { cant } from '@/lib/formato';
import type { Columna, FiltrosBase, Paginado } from '@/types/maestros';

type Laboratorio = {
    id: number;
    nombre: string;
    pais: string | null;
    activo: boolean;
    productos_count: number;
};

const props = defineProps<{
    registros: Paginado<Laboratorio>;
    filtros: FiltrosBase;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Almacén' },
            { title: 'Tablas de productos' },
            { title: 'Laboratorios', href: LaboratorioController.index().url },
        ],
    },
});

const { filtros, ordenar, irA } = useListado(props.filtros);

const m = useMantenimiento<
    Laboratorio,
    { nombre: string; pais: string; activo: boolean }
>({
    store: LaboratorioController.store,
    update: LaboratorioController.update,
    destroy: LaboratorioController.destroy,
    vacio: () => ({ nombre: '', pais: 'Perú', activo: true }),
    desde: (r) => ({ nombre: r.nombre, pais: r.pais ?? '', activo: r.activo }),
});
const { form } = m;

const columnas: Columna[] = [
    { key: 'nombre', label: 'Laboratorio', sortable: true },
    { key: 'pais', label: 'País', sortable: true, class: 'w-40' },
    {
        key: 'productos_count',
        label: 'Productos',
        sortable: true,
        align: 'right',
        class: 'w-28',
    },
    { key: 'activo', label: 'Estado', class: 'w-28' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Laboratorios"
        descripcion="Fabricantes y titulares de los productos"
        :icono="FlaskConical"
    >
        <template #acciones>
            <Button v-if="puedeActual('crear')" size="sm" @click="m.nuevo()"
                ><Plus /> Nuevo laboratorio</Button
            >
        </template>

        <PestanasTablas />

        <BarraFiltros
            v-model:q="filtros.q"
            v-model:estado="filtros.estado"
            placeholder="Buscar por nombre o país…"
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
                <span class="font-medium">{{ fila.nombre }}</span>
            </template>
            <template #cell-productos_count="{ fila }">{{
                cant(fila.productos_count)
            }}</template>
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
                        ? 'Editar laboratorio'
                        : 'Nuevo laboratorio'
                "
                :procesando="form.processing"
                ancho="sm"
                @guardar="m.guardar"
            >
                <div class="grid gap-3">
                    <Campo label="Nombre" requerido :error="form.errors.nombre">
                        <Input v-model="form.nombre" v-focus maxlength="255" />
                    </Campo>
                    <Campo label="País" :error="form.errors.pais">
                        <Input v-model="form.pais" maxlength="100" />
                    </Campo>
                    <Interruptor v-model="form.activo" label="Activo" />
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
