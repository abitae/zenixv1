<script setup lang="ts">
import FichaTercero from '@/components/maestros/terceros/FichaTercero.vue';
import ImportesMoneda from '@/components/maestros/terceros/ImportesMoneda.vue';
import { BotonExportar } from '@/components/maestros';
import { puedeActual } from '@/lib/permisos';
import { BadgePercent, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import VendedorController from '@/actions/App/Http/Controllers/Maestros/VendedorController';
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
import { cant, num, soles } from '@/lib/formato';
import type { Columna, FiltrosBase, Paginado } from '@/types/maestros';

type Vendedor = {
    id: number;
    user_id: number | null;
    codigo: string;
    nombres: string;
    numero_documento: string | null;
    telefono: string | null;
    comision_porcentaje: string;
    base_comision: string;
    meta_mensual: string | null;
    activo: boolean;
    usuario: {
        id: number;
        name: string;
        email: string;
        almacen_defecto: { id: number; codigo: string; nombre: string } | null;
    } | null;
    clientes_count: number;
    ventas: { importe: string | number; moneda: { codigo: string } }[];
    ventas_mes: string | null;
};

const props = defineProps<{
    registros: Paginado<Vendedor>;
    filtros: FiltrosBase & { base_comision: string };
    usuarios: { id: number; name: string; email: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Terceros' },
            { title: 'Vendedores', href: VendedorController.index().url },
        ],
    },
});

const { filtros, ordenar, irA, hayFiltros, restablecer } = useListado(
    props.filtros,
);

type Form = Pick<
    Vendedor,
    | 'user_id'
    | 'codigo'
    | 'nombres'
    | 'numero_documento'
    | 'telefono'
    | 'comision_porcentaje'
    | 'base_comision'
    | 'meta_mensual'
    | 'activo'
>;
const m = useMantenimiento<Vendedor, Form>({
    ficha: (id) => VendedorController.ficha.url(id),
    store: VendedorController.store,
    update: VendedorController.update,
    destroy: VendedorController.destroy,
    vacio: () => ({
        user_id: null,
        codigo: '',
        nombres: '',
        numero_documento: null,
        telefono: null,
        comision_porcentaje: '2.00',
        base_comision: 'VENTA_NETA',
        meta_mensual: null,
        activo: true,
    }),
    desde: (r) => ({
        user_id: r.user_id,
        codigo: r.codigo,
        nombres: r.nombres,
        numero_documento: r.numero_documento,
        telefono: r.telefono,
        comision_porcentaje: r.comision_porcentaje,
        base_comision: r.base_comision,
        meta_mensual: r.meta_mensual,
        activo: r.activo,
    }),
});
const { form } = m;
const abierta = ref(false);
const ficha = ref('');
function consultar(fila: { id: number }) {
    ficha.value = VendedorController.ficha.url(fila.id);
    abierta.value = true;
}

const BASES = [
    { value: 'VENTA_NETA', label: 'Venta neta (sin IGV)' },
    { value: 'COBRADO', label: 'Monto cobrado' },
    { value: 'UTILIDAD', label: 'Utilidad bruta' },
];
const nombreBase: Record<string, string> = {
    VENTA_NETA: 'venta neta',
    COBRADO: 'lo cobrado',
    UTILIDAD: 'utilidad',
};
const filtroBase = [{ value: '', label: 'Toda base de comisión' }, ...BASES];
const opcionesUsuario = computed(() =>
    props.usuarios.map((u) => ({
        value: u.id,
        label: `${u.name} (${u.email})`,
    })),
);

const avance = (v: Vendedor) =>
    v.meta_mensual && Number(v.meta_mensual) > 0
        ? Math.min(
              100,
              (Number(v.ventas_mes ?? 0) / Number(v.meta_mensual)) * 100,
          )
        : null;

const columnas: Columna[] = [
    { key: 'codigo', label: 'Código', sortable: true, class: 'w-24' },
    { key: 'nombres', label: 'Vendedor', sortable: true },
    { key: 'sucursal', label: 'Sucursal', class: 'hidden w-36 lg:table-cell' },
    { key: 'comision', label: 'Comisión', class: 'w-44' },
    {
        key: 'clientes_count',
        label: 'Clientes',
        sortable: true,
        align: 'right',
        class: 'w-24',
    },
    {
        key: 'ventas_mes',
        label: 'Ventas del mes / meta PEN',
        sortable: true,
        class: 'w-56',
    },
    { key: 'activo', label: 'Estado', class: 'w-24' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Vendedores"
        descripcion="Fuerza de ventas, esquema de comisiones y metas mensuales"
        :icono="BadgePercent"
    >
        <template #acciones
            ><BotonExportar />
            <Button v-if="puedeActual('crear')" size="sm" @click="m.nuevo()"
                ><Plus /> Nuevo vendedor</Button
            >
        </template>

        <p
            role="status"
            v-if="m.cargando.value || m.fallo.value"
            class="text-sm"
        >
            {{ m.fallo.value || 'Cargando ficha…' }}
        </p>
        <BarraFiltros
            :limpiable="hayFiltros || !!filtros.estado"
            @limpiar="restablecer"
            v-model:q="filtros.q"
            v-model:estado="filtros.estado"
            placeholder="Código, nombre o documento…"
        >
            <CampoSelect
                v-model="filtros.base_comision"
                :opciones="filtroBase"
                class="w-48 bg-background"
            />
        </BarraFiltros>

        <TablaDatos
            :columnas="columnas"
            :filas="registros.data"
            :sort="filtros.sort"
            :dir="filtros.dir"
            @ordenar="ordenar"
            @fila="consultar"
        >
            <template #cell-codigo="{ fila }"
                ><span class="font-mono text-xs">{{
                    fila.codigo
                }}</span></template
            >
            <template #cell-nombres="{ fila }">
                <div class="font-medium">{{ fila.nombres }}</div>
                <p class="truncate text-xs text-muted-foreground">
                    {{ fila.usuario?.email ?? 'Sin usuario del sistema' }}
                </p>
            </template>
            <template #cell-sucursal="{ fila }">{{
                fila.usuario?.almacen_defecto?.nombre ?? '—'
            }}</template>
            <template #cell-comision="{ fila }">
                <span class="font-medium tabular-nums"
                    >{{ num(fila.comision_porcentaje) }} %</span
                >
                <span class="text-xs whitespace-nowrap text-muted-foreground">
                    s/
                    {{
                        nombreBase[fila.base_comision] ?? fila.base_comision
                    }}</span
                >
            </template>
            <template #cell-clientes_count="{ fila }">{{
                cant(fila.clientes_count)
            }}</template>
            <template #cell-ventas_mes="{ fila }"
                ><ImportesMoneda
                    :importes="fila.ventas"
                    solo-otras
                    :parcial="!!Number(fila.meta_mensual)"
                />
                <div class="flex items-baseline justify-between gap-2 text-xs">
                    <span class="font-medium tabular-nums">{{
                        soles(fila.ventas_mes ?? 0)
                    }}</span>
                    <span
                        v-if="fila.meta_mensual"
                        class="text-muted-foreground tabular-nums"
                        >/ {{ soles(fila.meta_mensual) }}</span
                    >
                </div>
                <div
                    v-if="avance(fila) !== null"
                    class="mt-1 h-1.5 overflow-hidden rounded-full bg-muted"
                >
                    <div
                        class="h-full rounded-full"
                        :class="
                            avance(fila)! >= 100
                                ? 'bg-emerald-500'
                                : avance(fila)! >= 60
                                  ? 'bg-primary'
                                  : 'bg-amber-500'
                        "
                        :style="{ width: `${avance(fila)}%` }"
                    />
                </div>
            </template>
            <template #cell-activo="{ fila }"
                ><EstadoActivo :activo="fila.activo"
            /></template>
            <template #acciones="{ fila }">
                <AccionesFila
                    @editar="m.editar(fila)"
                    @eliminar="m.confirmarEliminar(fila)"
                >
                    <button
                        type="button"
                        class="rounded px-2 py-1 text-xs font-medium hover:bg-muted"
                        @click="consultar(fila)"
                    >
                        Ficha
                    </button></AccionesFila
                >
            </template>
        </TablaDatos>

        <Paginacion
            v-model:por-pagina="filtros.per_page"
            :paginado="registros"
            @ir="irA"
        />

        <template #dialogos
            ><FichaTercero v-model="abierta" :url="ficha" />
            <DialogoFormulario
                v-model:abierto="m.abierto.value"
                :titulo="
                    m.editando.value
                        ? `Editar vendedor ${m.editando.value.codigo}`
                        : 'Nuevo vendedor'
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
                        label="Nombres y apellidos"
                        requerido
                        :error="form.errors.nombres"
                        class="col-span-4"
                    >
                        <Input v-model="form.nombres" maxlength="255" />
                    </Campo>
                    <Campo
                        label="DNI"
                        :error="form.errors.numero_documento"
                        class="col-span-2"
                    >
                        <Input
                            v-model="form.numero_documento"
                            maxlength="15"
                            class="font-mono"
                        />
                    </Campo>
                    <Campo
                        label="Teléfono"
                        :error="form.errors.telefono"
                        class="col-span-2"
                    >
                        <Input v-model="form.telefono" maxlength="30" />
                    </Campo>
                    <Campo
                        label="Usuario del sistema"
                        :error="form.errors.user_id"
                        class="col-span-6 sm:col-span-2"
                    >
                        <CampoSelect
                            v-model="form.user_id"
                            :opciones="opcionesUsuario"
                            vacio="— Sin usuario —"
                        />
                    </Campo>
                    <div
                        class="col-span-6 grid grid-cols-6 gap-3 rounded-md border bg-muted/30 p-3"
                    >
                        <Campo
                            label="% comisión"
                            requerido
                            :error="form.errors.comision_porcentaje"
                            class="col-span-2"
                        >
                            <Input
                                v-model="form.comision_porcentaje"
                                type="number"
                                min="0"
                                max="100"
                                step="0.01"
                                class="text-right"
                            />
                        </Campo>
                        <Campo
                            label="Base de cálculo"
                            requerido
                            :error="form.errors.base_comision"
                            class="col-span-4"
                        >
                            <CampoSelect
                                v-model="form.base_comision"
                                :opciones="BASES"
                            />
                        </Campo>
                        <Campo
                            label="Meta mensual (S/)"
                            :error="form.errors.meta_mensual"
                            class="col-span-3"
                        >
                            <Input
                                v-model="form.meta_mensual"
                                type="number"
                                min="0"
                                step="100"
                                class="text-right"
                            />
                        </Campo>
                        <p
                            class="col-span-3 self-end pb-1 text-[11px] text-muted-foreground"
                        >
                            Las reglas por producto, categoría o laboratorio
                            prevalecen sobre este porcentaje.
                        </p>
                    </div>
                    <Interruptor
                        v-model="form.activo"
                        label="Activo"
                        class="col-span-6"
                    />
                </div>
            </DialogoFormulario>

            <ConfirmarEliminar
                :nombre="m.aEliminar.value?.nombres"
                :procesando="m.eliminando.value"
                @confirmar="m.eliminar"
                @cancelar="m.aEliminar.value = null"
            />
        </template>
    </PaginaMaestro>
</template>
