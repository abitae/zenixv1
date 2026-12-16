<script setup lang="ts">
import { puede, puedeActual } from '@/lib/permisos';
import { Link, useForm } from '@inertiajs/vue3';
import { BadgePercent, Calculator } from '@lucide/vue';
import { computed, ref } from 'vue';
import ComisionController from '@/actions/App/Http/Controllers/Ventas/ComisionController';
import ComprobanteVentaController from '@/actions/App/Http/Controllers/Ventas/ComprobanteVentaController';
import ReglaComisionController from '@/actions/App/Http/Controllers/Ventas/ReglaComisionController';
import {
    BotonExportar,
    Campo,
    CampoSelect,
    DialogoFormulario,
    Etiqueta,
    FiltroFechas,
    PaginaMaestro,
    Paginacion,
    PestanasEstado,
    TablaDatos,
    VacioListado,
} from '@/components/maestros';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { hoy } from '@/components/ventas/ventas';
import { useListado } from '@/composables/useListado';
import { fecha, num } from '@/lib/formato';
import type { Columna, FiltrosBase, Paginado } from '@/types/maestros';

type Fila = {
    id: number;
    created_at: string;
    base_calculo: string;
    porcentaje: string;
    monto: string;
    estado: string;
    cobro_aplicacion_id: number | null;
    vendedor: { id: number; nombres: string } | null;
    venta: {
        id: number;
        tipo_comprobante: string;
        numero_completo: string;
        cliente: { razon_social: string } | null;
    } | null;
    venta_detalle: { producto: { nombre: string } | null } | null;
    liquidacion: { id: number; numero: string; estado: string } | null;
};

type Liquidacion = {
    id: number;
    numero: string;
    periodo_desde: string;
    periodo_hasta: string;
    total_pagar: string;
    estado: string;
    comisiones_count: number;
    vendedor: { nombres: string } | null;
};

const props = defineProps<{
    registros: Paginado<Fila>;
    filtros: FiltrosBase & {
        vendedor_id: string;
        desde: string;
        hasta: string;
    };
    pendientes: {
        id: number;
        nombres: string;
        cantidad: number;
        monto: number;
        desde: string;
    }[];
    liquidaciones: Liquidacion[];
    vendedores: { id: number; nombres: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Ventas' },
            { title: 'Comisiones', href: ComisionController.index().url },
        ],
    },
});

const { filtros, irA, hayFiltros, restablecer } = useListado(props.filtros);

const ESTADOS: Record<
    string,
    { label: string; tono: 'ambar' | 'verde' | 'rojo' | 'gris' | 'azul' }
> = {
    PENDIENTE: { label: 'Pendiente', tono: 'ambar' },
    LIQUIDADA: { label: 'Liquidada', tono: 'verde' },
    ANULADA: { label: 'Anulada', tono: 'rojo' },
    BORRADOR: { label: 'Borrador', tono: 'gris' },
    APROBADA: { label: 'Aprobada', tono: 'azul' },
    PAGADA: { label: 'Pagada', tono: 'verde' },
};

const pestanas = [
    { valor: 'PENDIENTE', label: 'Pendientes' },
    { valor: 'LIQUIDADA', label: 'Liquidadas' },
    { valor: 'ANULADA', label: 'Anuladas' },
    { valor: '', label: 'Todas' },
];
const filtroVendedor = computed(() => [
    { value: '', label: 'Todos los vendedores' },
    ...props.vendedores.map((v) => ({ value: String(v.id), label: v.nombres })),
]);

const columnas: Columna[] = [
    { key: 'fecha', label: 'Fecha', class: 'w-24' },
    { key: 'vendedor', label: 'Vendedor', class: 'w-40' },
    { key: 'comprobante', label: 'Comprobante' },
    { key: 'base', label: 'Base', align: 'right', class: 'w-28' },
    { key: 'porcentaje', label: '%', align: 'right', class: 'w-16' },
    { key: 'monto', label: 'Comisión', align: 'right', class: 'w-28' },
    { key: 'estado', label: 'Estado', class: 'w-28' },
];

/* Liquidar el periodo de un vendedor */
const liquidando = ref(false);
const form = useForm({
    vendedor_id: null as number | null,
    desde: '',
    hasta: '',
});
const vendedorLiquidar = computed(() =>
    props.pendientes.find((p) => p.id === form.vendedor_id),
);
const abrirLiquidacion = (p: (typeof props.pendientes)[number]) => {
    form.clearErrors();
    form.vendedor_id = p.id;
    form.desde = p.desde || hoy();
    form.hasta = hoy();
    liquidando.value = true;
};
const liquidar = () =>
    form.submit(ComisionController.liquidar(), {
        onSuccess: () => (liquidando.value = false),
    });
</script>

<template>
    <PaginaMaestro
        titulo="Comisiones de vendedores"
        descripcion="Comisiones generadas al emitir o al cobrar, con sus ajustes por anulaciones y notas de crédito, y las liquidaciones por periodo"
        :icono="BadgePercent"
    >
        <template #acciones>
            <BotonExportar />
            <Button
                v-if="puede('ventas.reglas_comision.ver')"
                variant="outline"
                size="sm"
                as-child
            >
                <Link :href="ReglaComisionController.index()">
                    Reglas de comisión
                </Link>
            </Button>
        </template>

        <div class="grid items-start gap-3 xl:grid-cols-[1fr_340px]">
            <div class="min-w-0">
                <PestanasEstado v-model="filtros.estado" :pestanas="pestanas" />
                <div class="flex flex-wrap items-center gap-2 py-2">
                    <CampoSelect
                        v-model="filtros.vendedor_id"
                        :opciones="filtroVendedor"
                        class="w-48 bg-background"
                    />
                    <FiltroFechas
                        v-model:desde="filtros.desde"
                        v-model:hasta="filtros.hasta"
                    />
                    <Button
                        v-if="hayFiltros"
                        variant="ghost"
                        size="sm"
                        @click="restablecer"
                        >Limpiar</Button
                    >
                </div>
                <TablaDatos :columnas="columnas" :filas="registros.data">
                    <template #cell-fecha="{ fila }">{{
                        fecha(fila.created_at)
                    }}</template>
                    <template #cell-vendedor="{ fila }">{{
                        fila.vendedor?.nombres
                    }}</template>
                    <template #cell-comprobante="{ fila }">
                        <Link
                            v-if="fila.venta"
                            :href="
                                ComprobanteVentaController.show(fila.venta.id)
                            "
                            class="font-mono text-xs hover:underline"
                            >{{ fila.venta.numero_completo }}</Link
                        >
                        <span
                            v-if="fila.cobro_aplicacion_id"
                            class="ml-1 text-[11px] text-muted-foreground"
                            >(cobro)</span
                        >
                        <p class="line-clamp-1 text-xs text-muted-foreground">
                            {{ fila.venta?.cliente?.razon_social }} ·
                            {{ fila.venta_detalle?.producto?.nombre }}
                        </p>
                    </template>
                    <template #cell-base="{ fila }">
                        <span class="tabular-nums">{{
                            num(fila.base_calculo)
                        }}</span>
                    </template>
                    <template #cell-porcentaje="{ fila }">
                        <span class="tabular-nums">{{
                            num(fila.porcentaje)
                        }}</span>
                    </template>
                    <template #cell-monto="{ fila }">
                        <span
                            class="font-medium tabular-nums"
                            :class="{
                                'text-destructive': Number(fila.monto) < 0,
                            }"
                            >{{ num(fila.monto) }}</span
                        >
                    </template>
                    <template #cell-estado="{ fila }">
                        <Etiqueta
                            :tono="ESTADOS[fila.estado]?.tono ?? 'gris'"
                            >{{
                                ESTADOS[fila.estado]?.label ?? fila.estado
                            }}</Etiqueta
                        >
                        <Link
                            v-if="fila.liquidacion"
                            :href="ComisionController.show(fila.liquidacion.id)"
                            class="block font-mono text-[11px] text-muted-foreground hover:underline"
                            >{{ fila.liquidacion.numero }}</Link
                        >
                    </template>
                    <template #vacio>
                        <VacioListado
                            mensaje="No hay comisiones con estos filtros."
                            :ampliable="!!(filtros.desde || filtros.hasta)"
                            @ampliar="
                                ((filtros.desde = ''), (filtros.hasta = ''))
                            "
                        />
                    </template>
                </TablaDatos>
                <Paginacion
                    v-model:por-pagina="filtros.per_page"
                    :paginado="registros"
                    @ir="irA"
                />
            </div>

            <aside class="grid gap-3">
                <section class="rounded-lg border bg-card shadow-xs">
                    <header class="border-b px-4 py-2.5">
                        <h2 class="text-sm font-semibold">Por liquidar</h2>
                        <p class="text-xs text-muted-foreground">
                            Comisiones pendientes en soles, por vendedor.
                        </p>
                    </header>
                    <div
                        v-for="p in pendientes"
                        :key="p.id"
                        class="flex items-center justify-between gap-2 border-t px-4 py-2 text-sm first-of-type:border-t-0"
                    >
                        <div>
                            <p class="font-medium">{{ p.nombres }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ p.cantidad }} registro(s) desde
                                {{ fecha(p.desde) }}
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="font-semibold tabular-nums"
                                >S/ {{ num(p.monto) }}</span
                            >
                            <Button
                                v-if="puedeActual('liquidar')"
                                size="sm"
                                variant="outline"
                                class="h-7"
                                @click="abrirLiquidacion(p)"
                            >
                                <Calculator class="size-3.5" /> Liquidar
                            </Button>
                        </div>
                    </div>
                    <p
                        v-if="!pendientes.length"
                        class="px-4 py-4 text-center text-xs text-muted-foreground"
                    >
                        No hay comisiones pendientes.
                    </p>
                </section>

                <section class="rounded-lg border bg-card shadow-xs">
                    <header class="border-b px-4 py-2.5">
                        <h2 class="text-sm font-semibold">Liquidaciones</h2>
                    </header>
                    <Link
                        v-for="l in liquidaciones"
                        :key="l.id"
                        :href="ComisionController.show(l.id)"
                        class="flex items-center justify-between gap-2 border-t px-4 py-2 text-sm first-of-type:border-t-0 hover:bg-accent/50"
                    >
                        <div>
                            <p>
                                <span class="font-mono text-xs font-medium">{{
                                    l.numero
                                }}</span>
                                · {{ l.vendedor?.nombres }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ fecha(l.periodo_desde) }} –
                                {{ fecha(l.periodo_hasta) }} ·
                                {{ l.comisiones_count }} registro(s)
                            </p>
                        </div>
                        <div class="text-right">
                            <p class="font-semibold tabular-nums">
                                S/ {{ num(l.total_pagar) }}
                            </p>
                            <Etiqueta
                                :tono="ESTADOS[l.estado]?.tono ?? 'gris'"
                                >{{
                                    ESTADOS[l.estado]?.label ?? l.estado
                                }}</Etiqueta
                            >
                        </div>
                    </Link>
                    <p
                        v-if="!liquidaciones.length"
                        class="px-4 py-4 text-center text-xs text-muted-foreground"
                    >
                        Aún no hay liquidaciones.
                    </p>
                </section>
            </aside>
        </div>

        <template #dialogos>
            <DialogoFormulario
                v-model:abierto="liquidando"
                titulo="Liquidar comisiones"
                :descripcion="vendedorLiquidar?.nombres"
                :procesando="form.processing"
                :errores="form.errors"
                texto-guardar="Generar liquidación"
                @guardar="liquidar"
            >
                <div class="grid grid-cols-2 gap-3">
                    <Campo label="Desde" requerido :error="form.errors.desde">
                        <Input v-model="form.desde" type="date" />
                    </Campo>
                    <Campo label="Hasta" requerido :error="form.errors.hasta">
                        <Input v-model="form.hasta" type="date" />
                    </Campo>
                    <p
                        v-if="form.errors.vendedor_id"
                        class="col-span-2 text-xs text-destructive"
                    >
                        {{ form.errors.vendedor_id }}
                    </p>
                    <p class="col-span-2 text-xs text-muted-foreground">
                        Se agrupan las comisiones pendientes generadas en el
                        periodo, incluidos los ajustes negativos. La liquidación
                        queda en borrador para revisarla.
                    </p>
                </div>
            </DialogoFormulario>
        </template>
    </PaginaMaestro>
</template>
