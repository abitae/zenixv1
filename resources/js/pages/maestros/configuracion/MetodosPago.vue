<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { CreditCard, Plus } from '@lucide/vue';
import MetodoPagoController from '@/actions/App/Http/Controllers/Maestros/MetodoPagoController';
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
import type { Columna, FiltrosBase, Paginado } from '@/types/maestros';

type Metodo = {
    id: number;
    nombre: string;
    requiere_referencia: boolean;
    activo: boolean;
};

const props = defineProps<{
    registros: Paginado<Metodo>;
    filtros: FiltrosBase;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Configuración' },
            {
                title: 'Métodos de pago',
                href: MetodoPagoController.index().url,
            },
        ],
    },
});

const { filtros, ordenar, irA, hayFiltros, restablecer } = useListado(
    props.filtros,
);

const m = useMantenimiento<Metodo, Omit<Metodo, 'id'>>({
    store: MetodoPagoController.store,
    update: MetodoPagoController.update,
    destroy: MetodoPagoController.destroy,
    vacio: () => ({ nombre: '', requiere_referencia: false, activo: true }),
    desde: (r) => ({
        nombre: r.nombre,
        requiere_referencia: r.requiere_referencia,
        activo: r.activo,
    }),
});
const { form } = m;

const columnas: Columna[] = [
    { key: 'nombre', label: 'Método de pago', sortable: true },
    {
        key: 'requiere_referencia',
        label: 'Pide N° de operación',
        class: 'w-48',
    },
    { key: 'activo', label: 'Estado', class: 'w-28' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Métodos de pago"
        descripcion="Formas de cobro y pago (efectivo, transferencia, Yape…)"
        :icono="CreditCard"
    >
        <template #acciones>
            <Button v-if="puedeActual('crear')" size="sm" @click="m.nuevo()"
                ><Plus /> Nuevo método</Button
            >
        </template>

        <BarraFiltros
            :limpiable="hayFiltros || !!filtros.estado"
            @limpiar="restablecer"
            v-model:q="filtros.q"
            v-model:estado="filtros.estado"
            placeholder="Buscar método…"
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
            <template #cell-requiere_referencia="{ fila }">
                <span
                    :class="
                        fila.requiere_referencia ? '' : 'text-muted-foreground'
                    "
                    >{{ fila.requiere_referencia ? 'Sí' : 'No' }}</span
                >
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
                        ? 'Editar método de pago'
                        : 'Nuevo método de pago'
                "
                :procesando="form.processing"
                :cambios="form.isDirty"
                :errores="form.errors"
                ancho="sm"
                @guardar="m.guardar"
            >
                <div class="grid gap-3">
                    <Campo label="Nombre" requerido :error="form.errors.nombre">
                        <Input v-model="form.nombre" v-focus maxlength="50" />
                    </Campo>
                    <Interruptor
                        v-model="form.requiere_referencia"
                        label="Requiere número de operación"
                        descripcion="Obliga a registrar la referencia en cobros y pagos."
                    />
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
