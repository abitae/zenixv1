<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { Plus, Star, Warehouse } from '@lucide/vue';
import { computed } from 'vue';
import AlmacenController from '@/actions/App/Http/Controllers/Maestros/AlmacenController';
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
import type { Columna, FiltrosBase, Paginado } from '@/types/maestros';

type Usuario = { id: number; name: string; email: string };
type Sucursal = {
    id: number;
    codigo: string;
    nombre: string;
    direccion: string | null;
    ubigeo: string | null;
    codigo_establecimiento: string | null;
    responsable_id: number | null;
    responsable: { id: number; name: string } | null;
    es_principal: boolean;
    permite_venta: boolean;
    activo: boolean;
    usuarios_count: number;
    series_count: number;
};

const props = defineProps<{
    registros: Paginado<Sucursal>;
    filtros: FiltrosBase;
    usuarios: Usuario[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Configuración' },
            {
                title: 'Sucursales y almacenes',
                href: AlmacenController.index().url,
            },
        ],
    },
});

const { filtros, ordenar, irA, hayFiltros, restablecer } = useListado(
    props.filtros,
);

type Form = Omit<
    Sucursal,
    | 'id'
    | 'responsable'
    | 'usuarios_count'
    | 'series_count'
    | 'direccion'
    | 'ubigeo'
    | 'codigo_establecimiento'
> & {
    direccion: string;
    ubigeo: string;
    codigo_establecimiento: string;
};
const m = useMantenimiento<Sucursal, Form>({
    store: AlmacenController.store,
    update: AlmacenController.update,
    destroy: AlmacenController.destroy,
    vacio: () => ({
        codigo: '',
        nombre: '',
        direccion: '',
        ubigeo: '',
        codigo_establecimiento: '',
        responsable_id: null,
        es_principal: false,
        permite_venta: true,
        activo: true,
    }),
    desde: (r) => ({
        codigo: r.codigo,
        nombre: r.nombre,
        direccion: r.direccion ?? '',
        ubigeo: r.ubigeo ?? '',
        codigo_establecimiento: r.codigo_establecimiento ?? '',
        responsable_id: r.responsable_id,
        es_principal: r.es_principal,
        permite_venta: r.permite_venta,
        activo: r.activo,
    }),
});
const { form } = m;

const opcionesUsuario = computed(() =>
    props.usuarios.map((u) => ({
        value: u.id,
        label: `${u.name} (${u.email})`,
    })),
);

const columnas: Columna[] = [
    { key: 'codigo', label: 'Código', sortable: true, class: 'w-24' },
    { key: 'nombre', label: 'Sucursal / almacén', sortable: true },
    { key: 'direccion', label: 'Dirección', class: 'hidden lg:table-cell' },
    { key: 'responsable', label: 'Responsable', class: 'w-44' },
    {
        key: 'usuarios_count',
        label: 'Usuarios',
        sortable: true,
        align: 'right',
        class: 'w-24',
    },
    { key: 'series_count', label: 'Series', align: 'right', class: 'w-20' },
    { key: 'activo', label: 'Estado', class: 'w-28' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Sucursales y almacenes"
        descripcion="Cada sucursal tiene su almacén, series de comprobantes y usuarios asignados"
        :icono="Warehouse"
    >
        <template #acciones>
            <Button v-if="puedeActual('crear')" size="sm" @click="m.nuevo()"
                ><Plus /> Nueva sucursal</Button
            >
        </template>

        <BarraFiltros
            :limpiable="hayFiltros || !!filtros.estado"
            @limpiar="restablecer"
            v-model:q="filtros.q"
            v-model:estado="filtros.estado"
            placeholder="Buscar por código, nombre o dirección…"
        />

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
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="font-medium">{{ fila.nombre }}</span>
                    <Etiqueta v-if="fila.es_principal" tono="ambar"
                        ><Star /> Principal</Etiqueta
                    >
                    <Etiqueta v-if="!fila.permite_venta">Sin ventas</Etiqueta>
                </div>
            </template>
            <template #cell-direccion="{ fila }">
                <span class="line-clamp-1 text-muted-foreground">{{
                    fila.direccion ?? '—'
                }}</span>
            </template>
            <template #cell-responsable="{ fila }">
                <span class="line-clamp-1">{{
                    fila.responsable?.name ?? '—'
                }}</span>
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
                :titulo="
                    m.editando.value
                        ? `Editar sucursal ${m.editando.value.codigo}`
                        : 'Nueva sucursal'
                "
                :procesando="form.processing"
                :cambios="form.isDirty"
                :errores="form.errors"
                ancho="lg"
                @guardar="m.guardar"
            >
                <div class="grid grid-cols-6 gap-3">
                    <Campo
                        label="Código"
                        requerido
                        :error="form.errors.codigo"
                        class="col-span-2"
                    >
                        <Input
                            v-model="form.codigo"
                            v-focus
                            maxlength="20"
                            class="font-mono uppercase"
                        />
                    </Campo>
                    <Campo
                        label="Nombre"
                        requerido
                        :error="form.errors.nombre"
                        class="col-span-4"
                    >
                        <Input v-model="form.nombre" maxlength="255" />
                    </Campo>
                    <Campo
                        label="Dirección"
                        :error="form.errors.direccion"
                        class="col-span-6"
                    >
                        <Input v-model="form.direccion" maxlength="255" />
                    </Campo>
                    <Campo
                        label="Ubigeo"
                        :error="form.errors.ubigeo"
                        class="col-span-2"
                    >
                        <Input
                            v-model="form.ubigeo"
                            maxlength="6"
                            inputmode="numeric"
                            class="font-mono"
                        />
                    </Campo>
                    <Campo
                        label="Cód. establecimiento SUNAT"
                        :error="form.errors.codigo_establecimiento"
                        ayuda="4 dígitos, ej.: 0000"
                        class="col-span-2"
                    >
                        <Input
                            v-model="form.codigo_establecimiento"
                            maxlength="4"
                            class="font-mono"
                        />
                    </Campo>
                    <Campo
                        label="Responsable"
                        :error="form.errors.responsable_id"
                        class="col-span-2"
                    >
                        <CampoSelect
                            v-model="form.responsable_id"
                            :opciones="opcionesUsuario"
                            vacio="— Sin responsable —"
                        />
                    </Campo>
                    <div
                        class="col-span-6 grid gap-3 rounded-md border bg-muted/30 p-3 sm:grid-cols-3"
                    >
                        <Interruptor
                            v-model="form.es_principal"
                            label="Sucursal principal"
                            descripcion="Sede de la empresa."
                        />
                        <Interruptor
                            v-model="form.permite_venta"
                            label="Permite ventas"
                            descripcion="Emite comprobantes."
                        />
                        <Interruptor v-model="form.activo" label="Activa" />
                    </div>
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
