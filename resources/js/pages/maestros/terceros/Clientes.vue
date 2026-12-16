<script setup lang="ts">
import FichaTercero from '@/components/maestros/terceros/FichaTercero.vue';
import ImportesMoneda from '@/components/maestros/terceros/ImportesMoneda.vue';
import { BotonExportar } from '@/components/maestros';
import { puedeActual } from '@/lib/permisos';
import { Lock, Plus, Users } from '@lucide/vue';
import { computed, ref } from 'vue';
import ClienteController from '@/actions/App/Http/Controllers/Maestros/ClienteController';
import {
    AccionesFila,
    BarraFiltros,
    CampoSelect,
    ConfirmarEliminar,
    DialogoFormulario,
    EstadoActivo,
    Etiqueta,
    PaginaMaestro,
    Paginacion,
    TablaDatos,
} from '@/components/maestros';
import FormularioCliente from '@/components/maestros/terceros/FormularioCliente.vue';
import type {
    Cliente,
    DatosCliente,
} from '@/components/maestros/terceros/tipos';
import { Button } from '@/components/ui/button';
import { useListado } from '@/composables/useListado';
import { useMantenimiento } from '@/composables/useMantenimiento';
import { etiqueta, soles } from '@/lib/formato';
import type { Columna, FiltrosBase, Paginado } from '@/types/maestros';

const props = defineProps<{
    registros: Paginado<Cliente>;
    filtros: FiltrosBase & {
        tipo_cliente: string;
        vendedor_id: string;
        condicion_pago: string;
        bloqueado: string;
    };
    vendedores: { id: number; codigo: string; nombres: string }[];
    listas: { id: number; nombre: string }[];
    tipos: string[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Terceros' },
            { title: 'Clientes', href: ClienteController.index().url },
        ],
    },
});

const { filtros, ordenar, irA, hayFiltros, restablecer } = useListado(
    props.filtros,
);

const m = useMantenimiento<Cliente, DatosCliente>({
    ficha: (id) => ClienteController.ficha.url(id),
    store: ClienteController.store,
    update: ClienteController.update,
    destroy: ClienteController.destroy,
    vacio: () => ({
        tipo_documento: 'RUC',
        numero_documento: '',
        razon_social: '',
        tipo_cliente: 'FARMACIA',
        autorizacion_digemid: null,
        direccion_fiscal: null,
        ubigeo: null,
        telefono: null,
        email: null,
        lista_precio_id: null,
        vendedor_id: null,
        condicion_pago: 'CONTADO',
        limite_credito: '0',
        dias_credito: 0,
        bloqueado: false,
        activo: true,
        direcciones: [],
    }),
    desde: (r) => ({
        tipo_documento: r.tipo_documento,
        numero_documento: r.numero_documento,
        razon_social: r.razon_social,
        tipo_cliente: r.tipo_cliente,
        autorizacion_digemid: r.autorizacion_digemid,
        direccion_fiscal: r.direccion_fiscal,
        ubigeo: r.ubigeo,
        telefono: r.telefono,
        email: r.email,
        lista_precio_id: r.lista_precio_id,
        vendedor_id: r.vendedor_id,
        condicion_pago: r.condicion_pago,
        limite_credito: r.limite_credito,
        dias_credito: r.dias_credito,
        bloqueado: r.bloqueado,
        activo: r.activo,
        direcciones: r.direcciones.map(
            ({
                id,
                nombre,
                direccion,
                ubigeo,
                contacto,
                telefono,
                principal,
            }) => ({
                id,
                nombre,
                direccion,
                ubigeo,
                contacto,
                telefono,
                principal,
            }),
        ),
    }),
});
const { form } = m;
const abierta = ref(false);
const ficha = ref('');
function consultar(fila: { id: number }) {
    ficha.value = ClienteController.ficha.url(fila.id);
    abierta.value = true;
}

const tonos: Record<
    string,
    'azul' | 'verde' | 'violeta' | 'cian' | 'ambar' | 'gris'
> = {
    FARMACIA: 'verde',
    BOTICA: 'cian',
    CLINICA: 'azul',
    HOSPITAL: 'violeta',
    DISTRIBUIDOR: 'ambar',
    PUBLICO: 'gris',
};

const filtroTipo = computed(() => [
    { value: '', label: 'Todos los tipos' },
    ...props.tipos.map((t) => ({ value: t, label: etiqueta(t) })),
]);
const filtroVendedor = computed(() => [
    { value: '', label: 'Todos los vendedores' },
    ...props.vendedores.map((v) => ({ value: String(v.id), label: v.nombres })),
]);
const filtroCondicion = [
    { value: '', label: 'Condición' },
    { value: 'CONTADO', label: 'Contado' },
    { value: 'CREDITO', label: 'Crédito' },
];
const filtroBloqueo = [
    { value: '', label: 'Bloqueo' },
    { value: 'si', label: 'Bloqueados' },
    { value: 'no', label: 'No bloqueados' },
];

const excedido = (c: Cliente) =>
    c.condicion_pago === 'CREDITO' &&
    Number(c.deuda ?? 0) > Number(c.limite_credito);

const columnas: Columna[] = [
    {
        key: 'numero_documento',
        label: 'Documento',
        sortable: true,
        class: 'w-32',
    },
    { key: 'razon_social', label: 'Cliente', sortable: true },
    { key: 'vendedor', label: 'Vendedor', class: 'hidden w-44 lg:table-cell' },
    { key: 'condicion_pago', label: 'Condición', class: 'w-28' },
    {
        key: 'limite_credito',
        label: 'Línea',
        sortable: true,
        align: 'right',
        class: 'hidden w-28 md:table-cell',
    },
    {
        key: 'deuda',
        label: 'Deuda',
        align: 'right',
        class: 'w-28',
    },
    { key: 'activo', label: 'Estado', class: 'w-28' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Clientes"
        descripcion="Farmacias, boticas, clínicas y público; condiciones de crédito y locales de entrega"
        :icono="Users"
    >
        <template #acciones
            ><BotonExportar />
            <Button v-if="puedeActual('crear')" size="sm" @click="m.nuevo()"
                ><Plus /> Nuevo cliente</Button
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
            placeholder="RUC/DNI, razón social, correo, teléfono…"
        >
            <CampoSelect
                v-model="filtros.tipo_cliente"
                :opciones="filtroTipo"
                class="w-36 bg-background"
            />
            <CampoSelect
                v-model="filtros.vendedor_id"
                :opciones="filtroVendedor"
                class="w-44 bg-background"
            />
            <CampoSelect
                v-model="filtros.condicion_pago"
                :opciones="filtroCondicion"
                class="w-36 bg-background"
            />
            <CampoSelect
                v-model="filtros.bloqueado"
                :opciones="filtroBloqueo"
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
            <template #cell-numero_documento="{ fila }">
                <div class="font-mono text-xs">{{ fila.numero_documento }}</div>
                <div class="text-[11px] text-muted-foreground">
                    {{ fila.tipo_documento }}
                </div>
            </template>
            <template #cell-razon_social="{ fila }">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="font-medium">{{ fila.razon_social }}</span>
                    <Etiqueta :tono="tonos[fila.tipo_cliente] ?? 'gris'">{{
                        etiqueta(fila.tipo_cliente)
                    }}</Etiqueta>
                </div>
                <p class="truncate text-xs text-muted-foreground">
                    {{ fila.direccion_fiscal ?? 'Sin dirección'
                    }}<template v-if="fila.direcciones_count">
                        · {{ fila.direcciones_count }} local(es)</template
                    >
                </p>
            </template>
            <template #cell-vendedor="{ fila }">
                <span class="line-clamp-1">{{
                    fila.vendedor?.nombres ?? '—'
                }}</span>
                <span class="text-[11px] text-muted-foreground">{{
                    fila.lista_precio?.nombre
                }}</span>
            </template>
            <template #cell-condicion_pago="{ fila }">
                <span v-if="fila.condicion_pago === 'CREDITO'"
                    >Crédito
                    <span class="text-xs text-muted-foreground"
                        >{{ fila.dias_credito }} d</span
                    ></span
                >
                <span v-else class="text-muted-foreground">Contado</span>
            </template>
            <template #cell-limite_credito="{ fila }">
                <span v-if="fila.condicion_pago === 'CREDITO'">{{
                    soles(fila.limite_credito)
                }}</span>
                <span v-else class="text-muted-foreground">—</span>
            </template>
            <template #cell-deuda="{ fila }">
                <ImportesMoneda
                    :importes="fila.ventas"
                    :parcial="fila.condicion_pago === 'CREDITO'"
                />
                <p
                    v-if="fila.condicion_pago === 'CREDITO'"
                    :class="
                        excedido(fila)
                            ? 'text-destructive'
                            : 'text-muted-foreground'
                    "
                    class="text-xs"
                >
                    {{ excedido(fila) ? 'Exceso' : 'Disponible' }}
                    {{
                        soles(
                            Math.abs(
                                Number(fila.limite_credito) -
                                    Number(fila.deuda ?? 0),
                            ),
                        )
                    }}
                </p>
            </template>
            <template #cell-activo="{ fila }">
                <Etiqueta v-if="fila.bloqueado" tono="rojo"
                    ><Lock /> Bloqueado</Etiqueta
                >
                <EstadoActivo v-else :activo="fila.activo" />
            </template>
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
                :titulo="m.editando.value ? 'Editar cliente' : 'Nuevo cliente'"
                :descripcion="m.editando.value?.razon_social"
                :procesando="form.processing"
                :cambios="form.isDirty"
                :errores="form.errors"
                ancho="xl"
                @guardar="m.guardar"
            >
                <FormularioCliente
                    :form="form"
                    :vendedores="vendedores"
                    :listas="listas"
                    :tipos="tipos"
                />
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
