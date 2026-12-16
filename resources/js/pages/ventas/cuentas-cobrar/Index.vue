<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { Link } from '@inertiajs/vue3';
import { Banknote, History, Wallet, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import ComprobanteVentaController from '@/actions/App/Http/Controllers/Ventas/ComprobanteVentaController';
import CuentaCobrarController from '@/actions/App/Http/Controllers/Ventas/CuentaCobrarController';
import DialogoCobro from '@/components/ventas/DialogoCobro.vue';
import type { CobroAplicado } from '@/components/ventas/DialogoCobro.vue';
import DialogoCobroMultiple from '@/components/ventas/DialogoCobroMultiple.vue';
import { TIPOS_COMPROBANTE } from '@/components/ventas/ventas';
import {
    BarraFiltros,
    BotonExportar,
    CampoSelect,
    Etiqueta,
    FiltroFechas,
    PaginaMaestro,
    Paginacion,
    PestanasEstado,
    TablaDatos,
    VacioListado,
} from '@/components/maestros';
import { useListado } from '@/composables/useListado';
import { etiqueta, fecha, num } from '@/lib/formato';
import type { Columna, FiltrosBase, Paginado } from '@/types/maestros';

type Fila = {
    id: number;
    tipo_comprobante: string;
    numero_completo: string;
    fecha_emision: string;
    fecha_vencimiento: string | null;
    total: string;
    saldo: string;
    estado_pago: 'PENDIENTE' | 'PARCIAL' | 'PAGADO';
    cliente: { id: number; numero_documento: string; razon_social: string };
    vendedor: { id: number; nombres: string } | null;
    moneda: { id: number; codigo: string; simbolo: string };
    cobros_aplicados: CobroAplicado[];
};

type Resumen = {
    codigo: string;
    simbolo: string;
    documentos: number;
    clientes: number;
    saldo: number;
    vencido: number;
    por_vencer: number;
};

type Total = {
    codigo: string;
    simbolo: string;
    documentos: number;
    total: number;
    saldo?: number;
};

const props = defineProps<{
    registros: Paginado<Fila>;
    totales: Total[];
    filtros: FiltrosBase & {
        cliente_id: string;
        vendedor_id: string;
        desde: string;
        hasta: string;
    };
    resumen: Resumen[];
    conteo: Record<
        'pendientes' | 'vencidas' | 'por_vencer' | 'cobradas' | 'todas',
        number
    >;
    diasPorVencer: number;
    clientes: { id: number; razon_social: string }[];
    vendedores: { id: number; nombres: string }[];
    metodosPago: { id: number; nombre: string; requiere_referencia: boolean }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Ventas' },
            {
                title: 'Cuentas por cobrar',
                href: CuentaCobrarController.index().url,
            },
        ],
    },
});

const { filtros, ordenar, irA, hayFiltros, restablecer } = useListado(
    props.filtros,
);

const pestanas = computed(() => [
    {
        valor: 'pendientes',
        label: 'Pendientes',
        cantidad: props.conteo.pendientes,
    },
    { valor: 'vencidas', label: 'Vencidas', cantidad: props.conteo.vencidas },
    {
        valor: 'por_vencer',
        label: `Por vencer (${props.diasPorVencer} días)`,
        cantidad: props.conteo.por_vencer,
    },
    { valor: 'cobradas', label: 'Cobradas', cantidad: props.conteo.cobradas },
    { valor: '', label: 'Todas', cantidad: props.conteo.todas },
]);

const filtroVendedor = computed(() => [
    { value: '', label: 'Todos los vendedores' },
    ...props.vendedores.map((v) => ({ value: String(v.id), label: v.nombres })),
]);
const filtroCliente = computed(() => [
    { value: '', label: 'Todos los clientes' },
    ...props.clientes.map((p) => ({
        value: String(p.id),
        label: p.razon_social,
    })),
]);

const ESTADOS_PAGO: Record<
    Fila['estado_pago'],
    { label: string; tono: 'ambar' | 'azul' | 'verde' }
> = {
    PENDIENTE: { label: 'Pendiente', tono: 'ambar' },
    PARCIAL: { label: 'Cobro parcial', tono: 'azul' },
    PAGADO: { label: 'Pagado', tono: 'verde' },
};

/** Días hasta el vencimiento (negativo si ya venció); null si no tiene fecha. */
const hoy = new Date();
hoy.setHours(0, 0, 0, 0);
const diasParaVencer = (f: Fila): number | null => {
    if (!f.fecha_vencimiento) {
        return null;
    }
    const [a, m, d] = f.fecha_vencimiento.slice(0, 10).split('-').map(Number);

    return Math.round(
        (new Date(a, m - 1, d).getTime() - hoy.getTime()) / 86_400_000,
    );
};

const vencimiento = (f: Fila) => {
    const dias = diasParaVencer(f);
    if (f.estado_pago === 'PAGADO' || dias === null) {
        return null;
    }
    if (dias < 0) {
        return {
            texto: `Vencido hace ${-dias} ${-dias === 1 ? 'día' : 'días'}`,
            clase: 'text-destructive font-medium',
        };
    }
    if (dias === 0) {
        return { texto: 'Vence hoy', clase: 'text-destructive font-medium' };
    }

    return {
        texto: `Faltan ${dias} ${dias === 1 ? 'día' : 'días'}`,
        clase:
            dias <= props.diasPorVencer
                ? 'text-amber-600 dark:text-amber-400 font-medium'
                : 'text-muted-foreground',
    };
};

/* Cobros */
const dialogoCobro = ref(false);
const cuentaElegida = ref<Fila | null>(null);
// La fila se vuelve a leer de los props para ver los cambios tras registrar o anular un cobro
const cuenta = computed(
    () =>
        props.registros.data.find((f) => f.id === cuentaElegida.value?.id) ??
        cuentaElegida.value,
);
const abrirCobro = (f: Fila) => {
    cuentaElegida.value = f;
    dialogoCobro.value = true;
};

/* Cobro múltiple: varios comprobantes del mismo cliente y moneda en un solo cobro */
const seleccion = ref<Fila[]>([]);
const seleccionada = (f: Fila) => seleccion.value.some((x) => x.id === f.id);
const seleccionable = (f: Fila) => {
    const primera = seleccion.value[0];

    return (
        Number(f.saldo) > 0 &&
        (!primera ||
            (primera.cliente.id === f.cliente.id &&
                primera.moneda.id === f.moneda.id))
    );
};
const alternar = (f: Fila) => {
    seleccion.value = seleccionada(f)
        ? seleccion.value.filter((x) => x.id !== f.id)
        : [...seleccion.value, f];
};
const saldoSeleccion = computed(
    () =>
        Math.round(
            seleccion.value.reduce((t, f) => t + Number(f.saldo), 0) * 100,
        ) / 100,
);
const dialogoMultiple = ref(false);

const columnas: Columna[] = [
    { key: 'sel', label: '', class: 'w-8' },
    { key: 'comprobante', label: 'Comprobante', class: 'w-40' },
    { key: 'cliente', label: 'Cliente' },
    { key: 'vendedor', label: 'Vendedor', class: 'w-32' },
    {
        key: 'fecha_emision',
        label: 'Emisión',
        sortable: true,
        class: 'w-24',
    },
    {
        key: 'fecha_vencimiento',
        label: 'Vencimiento',
        sortable: true,
        class: 'w-40',
    },
    {
        key: 'total',
        label: 'Total',
        sortable: true,
        align: 'right',
        class: 'w-32',
    },
    { key: 'pagado', label: 'Pagado', align: 'right', class: 'w-32' },
    {
        key: 'saldo',
        label: 'Saldo',
        sortable: true,
        align: 'right',
        class: 'w-32',
    },
    { key: 'estado_pago', label: 'Estado', class: 'w-28' },
];
</script>

<template>
    <PaginaMaestro
        titulo="Cuentas por cobrar"
        descripcion="Comprobantes de venta con saldo pendiente, vencimientos y cobros aplicados"
        :icono="Wallet"
    >
        <template #acciones>
            <BotonExportar />
        </template>

        <div
            v-if="resumen.length"
            class="grid border-b sm:grid-cols-2 xl:grid-cols-4 [&>div]:border-b [&>div]:px-4 [&>div]:py-3 xl:[&>div]:border-b-0 xl:[&>div:not(:last-child)]:border-r sm:[&>div:nth-child(odd)]:border-r"
        >
            <template v-for="r in resumen" :key="r.codigo">
                <div>
                    <p class="text-xs text-muted-foreground">
                        Saldo pendiente ({{ r.codigo }})
                    </p>
                    <p class="text-lg font-semibold tabular-nums">
                        {{ r.simbolo }} {{ num(r.saldo) }}
                    </p>
                    <p class="text-[11px] text-muted-foreground">
                        {{ r.documentos }} comprobantes ·
                        {{ r.clientes }} clientes
                    </p>
                </div>
                <div>
                    <p class="text-xs text-muted-foreground">
                        Vencido ({{ r.codigo }})
                    </p>
                    <p
                        class="text-lg font-semibold tabular-nums"
                        :class="{ 'text-destructive': r.vencido > 0 }"
                    >
                        {{ r.simbolo }} {{ num(r.vencido) }}
                    </p>
                    <p class="text-[11px] text-muted-foreground">
                        Por vencer en {{ diasPorVencer }} días: {{ r.simbolo }}
                        {{ num(r.por_vencer) }}
                    </p>
                </div>
            </template>
        </div>

        <div>
            <PestanasEstado v-model="filtros.estado" :pestanas="pestanas" />

            <BarraFiltros
                v-model:q="filtros.q"
                :con-estado="false"
                :limpiable="hayFiltros"
                @limpiar="restablecer"
                placeholder="Comprobante, cliente o RUC/DNI…"
            >
                <CampoSelect
                    v-model="filtros.cliente_id"
                    :opciones="filtroCliente"
                    class="w-52 bg-background"
                />
                <CampoSelect
                    v-model="filtros.vendedor_id"
                    :opciones="filtroVendedor"
                    class="w-40 bg-background"
                />
                <FiltroFechas
                    v-model:desde="filtros.desde"
                    v-model:hasta="filtros.hasta"
                />
            </BarraFiltros>

            <div
                v-if="seleccion.length"
                class="flex flex-wrap items-center gap-x-3 gap-y-1.5 border-b bg-primary/5 px-4 py-2 text-sm"
            >
                <span>
                    <strong>{{ seleccion.length }}</strong>
                    {{
                        seleccion.length === 1
                            ? 'comprobante seleccionado'
                            : 'comprobantes seleccionados'
                    }}
                    de
                    <strong>{{ seleccion[0].cliente.razon_social }}</strong>
                    · saldo
                    <strong class="tabular-nums"
                        >{{ seleccion[0].moneda.simbolo }}
                        {{ num(saldoSeleccion) }}</strong
                    >
                </span>
                <div class="ml-auto flex items-center gap-1.5">
                    <button
                        type="button"
                        class="inline-flex h-7 items-center gap-1 rounded-md px-2 text-xs text-muted-foreground hover:bg-accent hover:text-foreground"
                        @click="seleccion = []"
                    >
                        <X class="size-3.5" /> Quitar selección
                    </button>
                    <button
                        v-if="puedeActual('cobrar_varios')"
                        type="button"
                        class="inline-flex h-7 items-center gap-1 rounded-md bg-primary px-2.5 text-xs font-medium text-primary-foreground hover:bg-primary/90"
                        @click="dialogoMultiple = true"
                    >
                        <Banknote class="size-3.5" /> Cobrar seleccionados
                    </button>
                </div>
            </div>

            <TablaDatos
                :columnas="columnas"
                :filas="registros.data"
                :sort="filtros.sort"
                :dir="filtros.dir"
                @ordenar="ordenar"
                @fila="abrirCobro"
            >
                <template #cell-sel="{ fila }">
                    <input
                        v-if="
                            puedeActual('cobrar_varios') &&
                            Number(fila.saldo) > 0
                        "
                        type="checkbox"
                        class="size-4 cursor-pointer accent-primary disabled:cursor-not-allowed disabled:opacity-30"
                        :checked="seleccionada(fila)"
                        :disabled="!seleccionada(fila) && !seleccionable(fila)"
                        :title="
                            seleccionable(fila) || seleccionada(fila)
                                ? 'Seleccionar para cobrar junto con otros'
                                : 'Solo se cobran juntos comprobantes del mismo cliente y moneda'
                        "
                        :aria-label="`Seleccionar ${fila.numero_completo}`"
                        @change="alternar(fila)"
                    />
                </template>
                <template #cell-comprobante="{ fila }">
                    <Link
                        :href="ComprobanteVentaController.show(fila.id)"
                        class="font-mono text-xs font-medium hover:text-primary hover:underline"
                        >{{ fila.numero_completo }}</Link
                    >
                    <p class="text-[11px] text-muted-foreground">
                        {{
                            TIPOS_COMPROBANTE[fila.tipo_comprobante] ??
                            etiqueta(fila.tipo_comprobante)
                        }}
                    </p>
                </template>
                <template #cell-cliente="{ fila }">
                    <div class="line-clamp-1 font-medium">
                        {{ fila.cliente.razon_social }}
                    </div>
                    <p class="font-mono text-[11px] text-muted-foreground">
                        {{ fila.cliente.numero_documento }}
                    </p>
                </template>
                <template #cell-vendedor="{ fila }">
                    <span class="text-xs">{{
                        fila.vendedor?.nombres ?? '—'
                    }}</span>
                </template>
                <template #cell-fecha_emision="{ fila }">{{
                    fecha(fila.fecha_emision)
                }}</template>
                <template #cell-fecha_vencimiento="{ fila }">
                    <div>{{ fecha(fila.fecha_vencimiento) }}</div>
                    <p
                        v-if="vencimiento(fila)"
                        class="text-[11px]"
                        :class="vencimiento(fila)!.clase"
                    >
                        {{ vencimiento(fila)!.texto }}
                    </p>
                </template>
                <template #cell-total="{ fila }">
                    <span class="tabular-nums"
                        >{{ fila.moneda.simbolo }} {{ num(fila.total) }}</span
                    >
                </template>
                <template #cell-pagado="{ fila }">
                    <span class="text-muted-foreground tabular-nums"
                        >{{ fila.moneda.simbolo }}
                        {{ num(Number(fila.total) - Number(fila.saldo)) }}</span
                    >
                </template>
                <template #cell-saldo="{ fila }">
                    <span
                        :class="{
                            'text-destructive':
                                Number(fila.saldo) > 0 &&
                                (diasParaVencer(fila) ?? 0) < 0,
                        }"
                        class="font-semibold tabular-nums"
                        >{{ fila.moneda.simbolo }} {{ num(fila.saldo) }}</span
                    >
                    <div
                        v-if="
                            fila.estado_pago === 'PARCIAL' &&
                            Number(fila.total) > 0
                        "
                        class="text-xs text-muted-foreground tabular-nums"
                    >
                        {{
                            num(
                                100 *
                                    (1 -
                                        Number(fila.saldo) /
                                            Number(fila.total)),
                            )
                        }}
                        % pagado
                    </div>
                </template>
                <template #cell-estado_pago="{ fila }">
                    <Etiqueta
                        :tono="ESTADOS_PAGO[fila.estado_pago]?.tono ?? 'gris'"
                        >{{
                            ESTADOS_PAGO[fila.estado_pago]?.label ??
                            fila.estado_pago
                        }}</Etiqueta
                    >
                </template>
                <template #acciones="{ fila }">
                    <button
                        v-if="puedeActual('cobrar') && Number(fila.saldo) > 0"
                        type="button"
                        class="inline-flex h-7 items-center gap-1 rounded-md border px-2 text-xs font-medium whitespace-nowrap hover:bg-accent"
                        @click="abrirCobro(fila)"
                    >
                        <Banknote class="size-3.5" /> Cobrar
                    </button>
                    <button
                        v-else-if="fila.cobros_aplicados.length"
                        type="button"
                        class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                        title="Ver cobros"
                        aria-label="Ver cobros"
                        @click="abrirCobro(fila)"
                    >
                        <History class="size-3.5" />
                    </button>
                </template>
                <template #vacio>
                    <VacioListado
                        mensaje="No hay cuentas por cobrar con estos filtros."
                        :ampliable="!!(filtros.desde || filtros.hasta)"
                        @ampliar="((filtros.desde = ''), (filtros.hasta = ''))"
                    />
                </template>
                <template #pie>
                    <tr v-for="t in totales" :key="t.codigo">
                        <td
                            colspan="6"
                            class="px-3 py-1.5 text-right text-xs text-muted-foreground"
                        >
                            Total {{ t.codigo }} ({{ t.documentos }}
                            comprobantes)
                        </td>
                        <td class="px-3 py-1.5 text-right tabular-nums">
                            {{ t.simbolo }} {{ num(t.total) }}
                        </td>
                        <td
                            class="px-3 py-1.5 text-right text-muted-foreground tabular-nums"
                        >
                            {{ t.simbolo }} {{ num(t.total - (t.saldo ?? 0)) }}
                        </td>
                        <td
                            class="px-3 py-1.5 text-right font-semibold tabular-nums"
                        >
                            {{ t.simbolo }} {{ num(t.saldo) }}
                        </td>
                        <td colspan="2" />
                    </tr>
                </template>
            </TablaDatos>

            <Paginacion
                v-model:por-pagina="filtros.per_page"
                :paginado="registros"
                @ir="irA"
            />
        </div>

        <template #dialogos>
            <DialogoCobro
                v-model:abierto="dialogoCobro"
                :cuenta="cuenta"
                :metodos-pago="metodosPago"
            />
            <DialogoCobroMultiple
                v-model:abierto="dialogoMultiple"
                :cuentas="seleccion"
                :metodos-pago="metodosPago"
                @cobrado="seleccion = []"
            />
        </template>
    </PaginaMaestro>
</template>
