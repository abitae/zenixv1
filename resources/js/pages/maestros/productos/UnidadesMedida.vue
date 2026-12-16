<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import PestanasTablas from '@/components/almacen/PestanasTablas.vue';
import { Plus, Ruler } from '@lucide/vue';
import UnidadMedidaController from '@/actions/App/Http/Controllers/Maestros/UnidadMedidaController';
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

type Unidad = {
    id: number;
    codigo: string;
    nombre: string;
    presentaciones_count: number;
};

const props = defineProps<{
    registros: Paginado<Unidad>;
    filtros: FiltrosBase;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Almacén' },
            { title: 'Tablas de productos' },
            {
                title: 'Unidades de medida',
                href: UnidadMedidaController.index().url,
            },
        ],
    },
});

const { filtros, ordenar, irA } = useListado(props.filtros);

const m = useMantenimiento<Unidad, { codigo: string; nombre: string }>({
    store: UnidadMedidaController.store,
    update: UnidadMedidaController.update,
    destroy: UnidadMedidaController.destroy,
    vacio: () => ({ codigo: '', nombre: '' }),
    desde: (r) => ({ codigo: r.codigo, nombre: r.nombre }),
});
const { form } = m;

const columnas: Columna[] = [
    { key: 'codigo', label: 'Código SUNAT', sortable: true, class: 'w-36' },
    { key: 'nombre', label: 'Unidad', sortable: true },
    {
        key: 'presentaciones_count',
        label: 'Presentaciones',
        sortable: true,
        align: 'right',
        class: 'w-36',
    },
];
</script>

<template>
    <PaginaMaestro
        titulo="Unidades de medida"
        descripcion="Catálogo 03 de SUNAT usado en presentaciones y comprobantes"
        :icono="Ruler"
    >
        <template #acciones>
            <Button v-if="puedeActual('crear')" size="sm" @click="m.nuevo()"
                ><Plus /> Nueva unidad</Button
            >
        </template>

        <PestanasTablas />

        <BarraFiltros
            v-model:q="filtros.q"
            :con-estado="false"
            placeholder="Buscar por código o nombre…"
        />

        <TablaDatos
            :columnas="columnas"
            :filas="registros.data"
            :sort="filtros.sort"
            :dir="filtros.dir"
            @ordenar="ordenar"
            @fila="m.editar"
        >
            <template #cell-codigo="{ fila }">
                <code
                    class="rounded bg-muted px-1.5 py-0.5 font-mono text-xs"
                    >{{ fila.codigo }}</code
                >
            </template>
            <template #cell-nombre="{ fila }"
                ><span class="font-medium">{{ fila.nombre }}</span></template
            >
            <template #cell-presentaciones_count="{ fila }">{{
                cant(fila.presentaciones_count)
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
                        ? 'Editar unidad'
                        : 'Nueva unidad de medida'
                "
                :procesando="form.processing"
                ancho="sm"
                @guardar="m.guardar"
            >
                <div class="grid grid-cols-3 gap-3">
                    <Campo
                        label="Código"
                        requerido
                        :error="form.errors.codigo"
                        ayuda="Ej.: NIU, BX"
                    >
                        <Input
                            v-model="form.codigo"
                            v-focus
                            maxlength="10"
                            class="font-mono uppercase"
                        />
                    </Campo>
                    <Campo
                        label="Nombre"
                        requerido
                        :error="form.errors.nombre"
                        class="col-span-2"
                    >
                        <Input v-model="form.nombre" maxlength="50" />
                    </Campo>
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
