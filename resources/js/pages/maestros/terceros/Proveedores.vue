<script setup lang="ts">
import FichaTercero from '@/components/maestros/terceros/FichaTercero.vue';
import ImportesMoneda from '@/components/maestros/terceros/ImportesMoneda.vue';
import { BotonExportar } from '@/components/maestros';
import { puedeActual } from '@/lib/permisos';
import { Mail, Phone, Plus, Truck } from '@lucide/vue';
import { computed, ref } from 'vue';
import ProveedorController from '@/actions/App/Http/Controllers/Maestros/ProveedorController';
import {
    AccionesFila,
    BarraFiltros,
    CampoSelect,
    ConfirmarEliminar,
    DialogoFormulario,
    EstadoActivo,
    PaginaMaestro,
    Paginacion,
    TablaDatos,
} from '@/components/maestros';
import FormularioProveedor from '@/components/maestros/terceros/FormularioProveedor.vue';
import type {
    DatosProveedor,
    Proveedor,
} from '@/components/maestros/terceros/tipos';
import { Button } from '@/components/ui/button';
import { useListado } from '@/composables/useListado';
import { useMantenimiento } from '@/composables/useMantenimiento';
import { cant } from '@/lib/formato';
import type { Columna, FiltrosBase, Paginado } from '@/types/maestros';

const props = defineProps<{
    registros: Paginado<Proveedor>;
    filtros: FiltrosBase & { moneda_id: string };
    monedas: { id: number; codigo: string; nombre: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Terceros' },
            { title: 'Proveedores', href: ProveedorController.index().url },
        ],
    },
});

const { filtros, ordenar, irA, hayFiltros, restablecer } = useListado(
    props.filtros,
);

const m = useMantenimiento<Proveedor, DatosProveedor>({
    ficha: (id) => ProveedorController.ficha.url(id),
    store: ProveedorController.store,
    update: ProveedorController.update,
    destroy: ProveedorController.destroy,
    vacio: () => ({
        tipo_documento: 'RUC',
        numero_documento: '',
        razon_social: '',
        nombre_comercial: null,
        direccion: null,
        telefono: null,
        email: null,
        moneda_id: props.monedas[0]?.id ?? null,
        dias_credito: 30,
        activo: true,
        contactos: [],
    }),
    desde: (r) => ({
        tipo_documento: r.tipo_documento,
        numero_documento: r.numero_documento,
        razon_social: r.razon_social,
        nombre_comercial: r.nombre_comercial,
        direccion: r.direccion,
        telefono: r.telefono,
        email: r.email,
        moneda_id: r.moneda_id,
        dias_credito: r.dias_credito,
        activo: r.activo,
        contactos: r.contactos.map(
            ({ id, nombre, cargo, telefono, email, principal }) => ({
                id,
                nombre,
                cargo,
                telefono,
                email,
                principal,
            }),
        ),
    }),
});
const { form } = m;
const abierta = ref(false);
const ficha = ref('');
function consultar(fila: { id: number }) {
    ficha.value = ProveedorController.ficha.url(fila.id);
    abierta.value = true;
}

const filtroMoneda = computed(() => [
    { value: '', label: 'Todas las monedas' },
    ...props.monedas.map((x) => ({ value: String(x.id), label: x.codigo })),
]);
const contactoPrincipal = (p: Proveedor) => p.contacto_principal;

const columnas: Columna[] = [
    { key: 'numero_documento', label: 'RUC', sortable: true, class: 'w-32' },
    { key: 'razon_social', label: 'Proveedor', sortable: true },
    { key: 'contacto', label: 'Contacto', class: 'hidden w-56 lg:table-cell' },
    { key: 'dias_credito', label: 'Crédito', align: 'right', class: 'w-24' },
    {
        key: 'productos_count',
        label: 'Productos',
        sortable: true,
        align: 'right',
        class: 'w-24',
    },
    {
        key: 'deuda',
        label: 'Por pagar',
        align: 'right',
        class: 'w-32',
    },
    { key: 'activo', label: 'Estado', class: 'w-24' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Proveedores"
        descripcion="Droguerías y laboratorios a los que se compra y se solicita cotización"
        :icono="Truck"
    >
        <template #acciones
            ><BotonExportar />
            <Button v-if="puedeActual('crear')" size="sm" @click="m.nuevo()"
                ><Plus /> Nuevo proveedor</Button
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
            placeholder="RUC, razón social, nombre comercial, correo…"
        >
            <CampoSelect
                v-model="filtros.moneda_id"
                :opciones="filtroMoneda"
                class="w-36 bg-background"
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
            <template #cell-numero_documento="{ fila }"
                ><span class="font-mono text-xs">{{
                    fila.numero_documento
                }}</span></template
            >
            <template #cell-razon_social="{ fila }">
                <div class="font-medium">{{ fila.razon_social }}</div>
                <p class="truncate text-xs text-muted-foreground">
                    {{ fila.nombre_comercial ?? fila.direccion ?? '—' }}
                </p>
            </template>
            <template #cell-contacto="{ fila }">
                <template v-if="contactoPrincipal(fila)">
                    <div class="line-clamp-1">
                        {{ contactoPrincipal(fila)!.nombre }}
                    </div>
                    <div
                        class="flex items-center gap-2 text-[11px] text-muted-foreground"
                    >
                        <span
                            v-if="contactoPrincipal(fila)!.telefono"
                            class="inline-flex items-center gap-1"
                            ><Phone class="size-3" />{{
                                contactoPrincipal(fila)!.telefono
                            }}</span
                        >
                        <span
                            v-if="contactoPrincipal(fila)!.email"
                            class="inline-flex items-center gap-1 truncate"
                            ><Mail class="size-3" />{{
                                contactoPrincipal(fila)!.email
                            }}</span
                        >
                    </div>
                </template>
                <span v-else class="text-muted-foreground">—</span>
            </template>
            <template #cell-dias_credito="{ fila }">
                <span v-if="fila.dias_credito">{{ fila.dias_credito }} d</span>
                <span v-else class="text-muted-foreground">Contado</span>
            </template>
            <template #cell-productos_count="{ fila }">{{
                cant(fila.productos_count)
            }}</template>
            <template #cell-deuda="{ fila }"
                ><ImportesMoneda :importes="fila.compras"
            /></template>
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
            ><FichaTercero v-model="abierta" :url="ficha" proveedor />
            <DialogoFormulario
                v-model:abierto="m.abierto.value"
                :titulo="
                    m.editando.value ? 'Editar proveedor' : 'Nuevo proveedor'
                "
                :descripcion="m.editando.value?.razon_social"
                :procesando="form.processing"
                :cambios="form.isDirty"
                :errores="form.errors"
                ancho="xl"
                @guardar="m.guardar"
            >
                <FormularioProveedor :form="form" :monedas="monedas" />
            </DialogoFormulario>

            <ConfirmarEliminar
                :nombre="m.aEliminar.value?.razon_social"
                :procesando="m.eliminando.value"
                @confirmar="m.eliminar"
                @cancelar="m.aEliminar.value = null"
            />
        </template>
    </PaginaMaestro>
</template>
