<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { Hash, Plus } from '@lucide/vue';
import { computed, watch } from 'vue';
import SerieController from '@/actions/App/Http/Controllers/Maestros/SerieController';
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

type Almacen = { id: number; codigo: string; nombre: string };
type Serie = {
    id: number;
    almacen_id: number | null;
    almacen: Almacen | null;
    tipo_documento: string;
    serie: string;
    correlativo: number;
    es_electronico: boolean;
    activo: boolean;
};

const props = defineProps<{
    registros: Paginado<Serie>;
    filtros: FiltrosBase & { almacen_id: string; tipo_documento: string };
    almacenes: Almacen[];
    tipos: { value: string; label: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Configuración' },
            {
                title: 'Series y correlativos',
                href: SerieController.index().url,
            },
        ],
    },
});

const { filtros, ordenar, irA, hayFiltros, restablecer } = useListado(
    props.filtros,
);

type Form = Omit<Serie, 'id' | 'almacen'>;
const m = useMantenimiento<Serie, Form>({
    store: SerieController.store,
    update: SerieController.update,
    destroy: SerieController.destroy,
    vacio: () => ({
        almacen_id: null,
        tipo_documento: 'FACTURA',
        serie: '',
        correlativo: 0,
        es_electronico: true,
        activo: true,
    }),
    desde: (r) => ({
        almacen_id: r.almacen_id,
        tipo_documento: r.tipo_documento,
        serie: r.serie,
        correlativo: r.correlativo,
        es_electronico: r.es_electronico,
        activo: r.activo,
    }),
});
const { form } = m;
const global = computed(() =>
    ['NOTA_INGRESO', 'ORDEN_COMPRA', 'SOLICITUD_COTIZACION', 'PAGO'].includes(
        form.tipo_documento,
    ),
);
const numerada = computed(() => Number(m.editando.value?.correlativo) > 0);
watch(
    () => form.tipo_documento,
    () => {
        if (global.value) form.almacen_id = null;
    },
);

const nombreTipo = computed(() =>
    Object.fromEntries(props.tipos.map((t) => [t.value, t.label])),
);
const opcionesAlmacen = computed(() =>
    props.almacenes.map((a) => ({
        value: a.id,
        label: `${a.codigo} — ${a.nombre}`,
    })),
);
const filtroAlmacen = computed(() => [
    { value: '', label: 'Todas las sucursales' },
    { value: 'global', label: 'Globales (empresa)' },
    ...props.almacenes.map((a) => ({ value: String(a.id), label: a.nombre })),
]);
const filtroTipo = computed(() => [
    { value: '', label: 'Todos los documentos' },
    ...props.tipos,
]);

const siguiente = (s: { serie: string; correlativo: number }) =>
    `${s.serie}-${String(Number(s.correlativo) + 1).padStart(6, '0')}`;

const columnas: Columna[] = [
    { key: 'tipo_documento', label: 'Documento', sortable: true },
    { key: 'serie', label: 'Serie', sortable: true, class: 'w-24' },
    { key: 'almacen', label: 'Sucursal', class: 'w-48' },
    {
        key: 'correlativo',
        label: 'Último N°',
        sortable: true,
        align: 'right',
        class: 'w-28',
    },
    { key: 'siguiente', label: 'Siguiente', class: 'w-40' },
    { key: 'activo', label: 'Estado', class: 'w-28' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Series y correlativos"
        descripcion="Numeración de comprobantes y documentos internos por sucursal"
        :icono="Hash"
    >
        <template #acciones>
            <Button v-if="puedeActual('crear')" size="sm" @click="m.nuevo()"
                ><Plus /> Nueva serie</Button
            >
        </template>

        <BarraFiltros
            :limpiable="hayFiltros || !!filtros.estado"
            @limpiar="restablecer"
            v-model:q="filtros.q"
            v-model:estado="filtros.estado"
            placeholder="Buscar serie…"
        >
            <CampoSelect
                v-model="filtros.tipo_documento"
                :opciones="filtroTipo"
                class="w-52 bg-background"
            />
            <CampoSelect
                v-model="filtros.almacen_id"
                :opciones="filtroAlmacen"
                class="w-48 bg-background"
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
            <template #cell-tipo_documento="{ fila }">
                <span class="inline-flex items-center gap-2">
                    {{ nombreTipo[fila.tipo_documento] ?? fila.tipo_documento }}
                    <Etiqueta v-if="fila.es_electronico" tono="cian"
                        >Electrónico</Etiqueta
                    >
                </span>
            </template>
            <template #cell-serie="{ fila }"
                ><span class="font-mono font-medium">{{
                    fila.serie
                }}</span></template
            >
            <template #cell-almacen="{ fila }">
                <span v-if="fila.almacen">{{ fila.almacen.nombre }}</span>
                <span v-else class="text-xs text-muted-foreground">Global</span>
            </template>
            <template #cell-siguiente="{ fila }">
                <span class="font-mono text-xs text-muted-foreground">{{
                    siguiente(fila)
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
                        ? `Editar serie ${m.editando.value.serie}`
                        : 'Nueva serie'
                "
                :procesando="form.processing"
                :cambios="form.isDirty"
                :errores="form.errors"
                @guardar="m.guardar"
            >
                <div class="grid grid-cols-4 gap-3">
                    <Campo
                        label="Tipo de documento"
                        requerido
                        :error="form.errors.tipo_documento"
                        class="col-span-4"
                    >
                        <CampoSelect
                            v-model="form.tipo_documento"
                            :disabled="numerada"
                            :opciones="tipos"
                        />
                    </Campo>
                    <Campo
                        label="Sucursal"
                        :error="form.errors.almacen_id"
                        class="col-span-4"
                        ayuda="Vacío para documentos de toda la empresa (OC, pagos…)."
                    >
                        <CampoSelect
                            v-model="form.almacen_id"
                            :disabled="global || numerada"
                            :opciones="opcionesAlmacen"
                            vacio="— Global (empresa) —"
                        />
                    </Campo>
                    <Campo
                        label="Serie"
                        requerido
                        :error="form.errors.serie"
                        class="col-span-2"
                    >
                        <Input
                            v-model="form.serie"
                            :readonly="numerada"
                            v-focus
                            maxlength="10"
                            class="font-mono uppercase"
                            placeholder="F001"
                        />
                    </Campo>
                    <Campo
                        label="Último correlativo"
                        ayuda="No puede retroceder."
                        requerido
                        :error="form.errors.correlativo"
                        class="col-span-2"
                    >
                        <Input
                            v-model.number="form.correlativo"
                            type="number"
                            :min="m.editando.value?.correlativo ?? 0"
                            class="text-right tabular-nums"
                        />
                    </Campo>
                    <p
                        v-if="form.serie"
                        class="col-span-4 rounded-md bg-muted/50 px-3 py-2 text-xs text-muted-foreground"
                    >
                        El próximo documento será
                        <span class="font-mono font-medium text-foreground">{{
                            siguiente({
                                serie: form.serie.toUpperCase(),
                                correlativo: form.correlativo,
                            })
                        }}</span>
                    </p>
                    <Interruptor
                        v-model="form.es_electronico"
                        label="Comprobante electrónico"
                        descripcion="Se envía a SUNAT / OSE."
                        class="col-span-2"
                    />
                    <Interruptor
                        v-model="form.activo"
                        label="Activa"
                        class="col-span-2"
                    />
                </div>
            </DialogoFormulario>

            <ConfirmarEliminar
                :nombre="
                    m.aEliminar.value
                        ? `la serie ${m.aEliminar.value.serie}`
                        : null
                "
                :procesando="m.eliminando.value"
                @confirmar="m.eliminar"
                @cancelar="m.aEliminar.value = null"
            />
        </template>
    </PaginaMaestro>
</template>
