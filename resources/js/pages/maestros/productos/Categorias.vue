<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import PestanasTablas from '@/components/almacen/PestanasTablas.vue';
import { FolderTree, Plus } from '@lucide/vue';
import { computed } from 'vue';
import CategoriaController from '@/actions/App/Http/Controllers/Maestros/CategoriaController';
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
import { cant } from '@/lib/formato';
import type { Columna, FiltrosBase, Paginado, Ref } from '@/types/maestros';

type Categoria = {
    id: number;
    nombre: string;
    parent_id: number | null;
    padre: Ref | null;
    activo: boolean;
    productos_count: number;
    subcategorias_count: number;
};

const props = defineProps<{
    registros: Paginado<Categoria>;
    filtros: FiltrosBase & { parent_id: string };
    padres: Ref[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Almacén' },
            { title: 'Tablas de productos' },
            { title: 'Categorías', href: CategoriaController.index().url },
        ],
    },
});

const { filtros, ordenar, irA } = useListado(props.filtros);

const m = useMantenimiento<
    Categoria,
    { parent_id: number | null; nombre: string; activo: boolean }
>({
    store: CategoriaController.store,
    update: CategoriaController.update,
    destroy: CategoriaController.destroy,
    vacio: () => ({ parent_id: null, nombre: '', activo: true }),
    desde: (r) => ({
        parent_id: r.parent_id,
        nombre: r.nombre,
        activo: r.activo,
    }),
});
const { form } = m;

const opcionesFiltro = computed(() => [
    { value: '', label: 'Todos los niveles' },
    { value: 'raiz', label: 'Solo categorías principales' },
    ...props.padres.map((p) => ({
        value: String(p.id),
        label: `Subcategorías de ${p.nombre}`,
    })),
]);

const opcionesPadre = computed(() =>
    props.padres
        .filter((p) => p.id !== m.editando.value?.id)
        .map((p) => ({ value: p.id, label: p.nombre })),
);

const columnas: Columna[] = [
    { key: 'nombre', label: 'Categoría', sortable: true },
    { key: 'padre', label: 'Pertenece a', class: 'w-56' },
    {
        key: 'subcategorias_count',
        label: 'Subcat.',
        align: 'right',
        class: 'w-24',
    },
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
        titulo="Categorías"
        descripcion="Clasificación jerárquica de productos (categoría › subcategoría)"
        :icono="FolderTree"
    >
        <template #acciones>
            <Button v-if="puedeActual('crear')" size="sm" @click="m.nuevo()"
                ><Plus /> Nueva categoría</Button
            >
        </template>

        <PestanasTablas />

        <BarraFiltros
            v-model:q="filtros.q"
            v-model:estado="filtros.estado"
            placeholder="Buscar categoría…"
        >
            <CampoSelect
                v-model="filtros.parent_id"
                :opciones="opcionesFiltro"
                class="w-56 bg-background"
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
            <template #cell-nombre="{ fila }">
                <span
                    class="font-medium"
                    :class="{ 'pl-4 font-normal': fila.parent_id }"
                >
                    <span
                        v-if="fila.parent_id"
                        class="mr-1 text-muted-foreground"
                        >↳</span
                    >{{ fila.nombre }}
                </span>
            </template>
            <template #cell-padre="{ fila }">
                <span v-if="fila.padre" class="text-muted-foreground">{{
                    fila.padre.nombre
                }}</span>
                <span v-else class="text-xs text-muted-foreground/70"
                    >Principal</span
                >
            </template>
            <template #cell-subcategorias_count="{ fila }">{{
                fila.subcategorias_count || '—'
            }}</template>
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
                    m.editando.value ? 'Editar categoría' : 'Nueva categoría'
                "
                :procesando="form.processing"
                ancho="sm"
                @guardar="m.guardar"
            >
                <div class="grid gap-3">
                    <Campo label="Nombre" requerido :error="form.errors.nombre">
                        <Input v-model="form.nombre" v-focus maxlength="255" />
                    </Campo>
                    <Campo
                        label="Pertenece a"
                        :error="form.errors.parent_id"
                        ayuda="Déjalo vacío para crear una categoría principal."
                    >
                        <CampoSelect
                            v-model="form.parent_id"
                            :opciones="opcionesPadre"
                            vacio="— Categoría principal —"
                        />
                    </Campo>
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
