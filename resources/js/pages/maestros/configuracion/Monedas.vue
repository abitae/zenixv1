<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { Coins, Plus } from '@lucide/vue';
import MonedaController from '@/actions/App/Http/Controllers/Maestros/MonedaController';
import {
    AccionesFila,
    BarraFiltros,
    Campo,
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
import type { Columna, FiltrosBase, Paginado } from '@/types/maestros';

type Moneda = {
    id: number;
    codigo: string;
    nombre: string;
    simbolo: string;
    es_base: boolean;
    activo: boolean;
};

const props = defineProps<{
    registros: Paginado<Moneda>;
    filtros: FiltrosBase;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Configuración' },
            { title: 'Monedas', href: MonedaController.index().url },
        ],
    },
});

const { filtros, ordenar, irA, hayFiltros, restablecer } = useListado(
    props.filtros,
);

type Form = Omit<Moneda, 'id'>;
const m = useMantenimiento<Moneda, Form>({
    store: MonedaController.store,
    update: MonedaController.update,
    destroy: MonedaController.destroy,
    vacio: () => ({
        codigo: '',
        nombre: '',
        simbolo: '',
        es_base: false,
        activo: true,
    }),
    desde: (r) => ({
        codigo: r.codigo,
        nombre: r.nombre,
        simbolo: r.simbolo,
        es_base: r.es_base,
        activo: r.activo,
    }),
});
const { form } = m;

const columnas: Columna[] = [
    { key: 'codigo', label: 'ISO', sortable: true, class: 'w-24' },
    { key: 'nombre', label: 'Moneda', sortable: true },
    { key: 'simbolo', label: 'Símbolo', class: 'w-24' },
    { key: 'activo', label: 'Estado', class: 'w-28' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Monedas"
        descripcion="Monedas de operación; la moneda base es la de contabilidad y kardex"
        :icono="Coins"
    >
        <template #acciones>
            <Button v-if="puedeActual('crear')" size="sm" @click="m.nuevo()"
                ><Plus /> Nueva moneda</Button
            >
        </template>

        <BarraFiltros
            :limpiable="hayFiltros || !!filtros.estado"
            @limpiar="restablecer"
            v-model:q="filtros.q"
            v-model:estado="filtros.estado"
            placeholder="Buscar moneda…"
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
            <template #cell-nombre="{ fila }">
                <span class="inline-flex items-center gap-2 font-medium">
                    {{ fila.nombre }}
                    <Etiqueta v-if="fila.es_base" tono="azul"
                        >Moneda base</Etiqueta
                    >
                </span>
            </template>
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
                :titulo="m.editando.value ? 'Editar moneda' : 'Nueva moneda'"
                :procesando="form.processing"
                :cambios="form.isDirty"
                :errores="form.errors"
                ancho="sm"
                @guardar="m.guardar"
            >
                <div class="grid grid-cols-4 gap-3">
                    <Campo
                        label="Código ISO"
                        requerido
                        :error="form.errors.codigo"
                        class="col-span-2"
                    >
                        <Input
                            v-model="form.codigo"
                            v-focus
                            maxlength="3"
                            class="font-mono uppercase"
                            placeholder="PEN"
                        />
                    </Campo>
                    <Campo
                        label="Símbolo"
                        requerido
                        :error="form.errors.simbolo"
                        class="col-span-2"
                    >
                        <Input
                            v-model="form.simbolo"
                            maxlength="5"
                            placeholder="S/"
                        />
                    </Campo>
                    <Campo
                        label="Nombre"
                        requerido
                        :error="form.errors.nombre"
                        class="col-span-4"
                    >
                        <Input v-model="form.nombre" maxlength="50" />
                    </Campo>
                    <Interruptor
                        v-model="form.es_base"
                        label="Moneda base"
                        descripcion="Solo una moneda puede ser base."
                        class="col-span-4"
                    />
                    <Interruptor
                        v-model="form.activo"
                        label="Activa"
                        class="col-span-4"
                    />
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
