<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    AlarmClock,
    ArrowRightLeft,
    SlidersHorizontal,
    Archive,
    Boxes,
    ArrowRight,
    CalendarClock,
    CircleCheckBig,
    ClipboardCheck,
    FileOutput,
    FileWarning,
    HandCoins,
    PackageOpen,
    ShoppingCart,
    Receipt,
    Truck,
    Wallet,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';
import AjusteController from '@/actions/App/Http/Controllers/Almacen/AjusteController';
import LoteController from '@/actions/App/Http/Controllers/Almacen/LoteController';
import RecepcionController from '@/actions/App/Http/Controllers/Almacen/RecepcionController';
import TransferenciaController from '@/actions/App/Http/Controllers/Almacen/TransferenciaController';
import CuentaPagarController from '@/actions/App/Http/Controllers/Compras/CuentaPagarController';
import OrdenCompraController from '@/actions/App/Http/Controllers/Compras/OrdenCompraController';
import ProductoController from '@/actions/App/Http/Controllers/Maestros/ProductoController';
import RequerimientoController from '@/actions/App/Http/Controllers/Compras/RequerimientoController';
import CotizacionVentaController from '@/actions/App/Http/Controllers/Ventas/CotizacionVentaController';
import CuentaCobrarController from '@/actions/App/Http/Controllers/Ventas/CuentaCobrarController';
import PedidoVentaController from '@/actions/App/Http/Controllers/Ventas/PedidoVentaController';
import { num } from '@/lib/formato';
import { dashboard } from '@/routes';

type Montos = {
    documentos: number;
    montos: { codigo: string; simbolo: string; saldo: number }[];
};

const props = defineProps<{
    compras: {
        requerimientos_vencidos: number;
        requerimientos_por_adjudicar: number;
        requerimientos_sin_orden: number;
        ordenes_por_recibir: number;
        recepciones_por_facturar: number;
        ordenes_entrega_vencida: number;
        cuentas_vencidas: Montos;
        cuentas_por_vencer: Montos;
        dias_por_vencer: number;
    };
    almacen: {
        bajo_minimo: number;
        lotes_vencidos: number;
        lotes_por_vencer: number;
        lotes_cuarentena: number;
        transferencias_en_transito: number;
        ajustes_por_aprobar: number;
        dias_alerta: number;
    };
    ventas: {
        cotizaciones_por_responder: number;
        cotizaciones_por_convertir: number;
        pedidos_por_aprobar: number;
        pedidos_por_facturar: number;
        cobros_vencidos: Montos;
        cobros_por_vencer: Montos;
        dias_por_vencer: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Inicio', href: dashboard() }],
    },
});

/** Enlace a un listado con filtros en la URL (tienen prioridad sobre los guardados) y sin límite de fechas. */
const listado = (base: string, filtros: Record<string, string>) =>
    `${base}?${new URLSearchParams({ ...filtros, desde: '', hasta: '' })}`;

type Tarjeta = {
    titulo: string;
    descripcion: string;
    cantidad: number;
    montos?: Montos['montos'];
    icono: Component;
    tono: 'rojo' | 'ambar' | 'azul';
    href: string;
    accion: string;
};

const TONOS = {
    rojo: 'bg-red-50 text-red-600 dark:bg-red-950/50 dark:text-red-400',
    ambar: 'bg-amber-50 text-amber-600 dark:bg-amber-950/50 dark:text-amber-400',
    azul: 'bg-blue-50 text-blue-600 dark:bg-blue-950/50 dark:text-blue-400',
};

const c = computed(() => props.compras);
const req = RequerimientoController.index().url;
const oc = OrdenCompraController.index().url;
const cxp = CuentaPagarController.index().url;
const ni = RecepcionController.index().url;
const productos = ProductoController.index().url;
const lotes = LoteController.index().url;
const a = computed(() => props.almacen);
const v = computed(() => props.ventas);
const cxc = CuentaCobrarController.index().url;
const pedidos = PedidoVentaController.index().url;
const cotizaciones = CotizacionVentaController.index().url;

const tarjetas = computed<Tarjeta[]>(() => [
    {
        titulo: 'Cobros vencidos',
        descripcion: 'Comprobantes de venta con el plazo vencido',
        cantidad: v.value.cobros_vencidos.documentos,
        montos: v.value.cobros_vencidos.montos,
        icono: HandCoins,
        tono: 'rojo',
        href: listado(cxc, { estado: 'vencidas' }),
        accion: 'Cobrar',
    },
    {
        titulo: `Cobros por vencer en ${v.value.dias_por_vencer} días`,
        descripcion: 'Haz seguimiento a estos clientes',
        cantidad: v.value.cobros_por_vencer.documentos,
        montos: v.value.cobros_por_vencer.montos,
        icono: Wallet,
        tono: 'ambar',
        href: listado(cxc, { estado: 'por_vencer' }),
        accion: 'Ver cuentas',
    },
    {
        titulo: 'Pedidos por facturar',
        descripcion: 'Aprobados con stock reservado y saldo por facturar',
        cantidad: v.value.pedidos_por_facturar,
        icono: Receipt,
        tono: 'azul',
        href: listado(pedidos, { estado: 'APROBADO' }),
        accion: 'Emitir comprobantes',
    },
    {
        titulo: 'Pedidos por aprobar',
        descripcion: 'En borrador: aún no reservan stock',
        cantidad: v.value.pedidos_por_aprobar,
        icono: ShoppingCart,
        tono: 'ambar',
        href: listado(pedidos, { estado: 'BORRADOR' }),
        accion: 'Revisar pedidos',
    },
    {
        titulo: 'Cotizaciones aceptadas',
        descripcion: 'El cliente aceptó: falta generar el pedido',
        cantidad: v.value.cotizaciones_por_convertir,
        icono: FileOutput,
        tono: 'azul',
        href: listado(cotizaciones, { estado: 'ACEPTADA' }),
        accion: 'Convertir en pedido',
    },
    {
        titulo: 'Cotizaciones por responder',
        descripcion: 'Enviadas y vigentes, sin respuesta del cliente',
        cantidad: v.value.cotizaciones_por_responder,
        icono: CalendarClock,
        tono: 'ambar',
        href: listado(cotizaciones, { estado: 'ENVIADA' }),
        accion: 'Hacer seguimiento',
    },
    {
        titulo: 'Facturas vencidas',
        descripcion: 'Comprobantes con el plazo de pago vencido',
        cantidad: c.value.cuentas_vencidas.documentos,
        montos: c.value.cuentas_vencidas.montos,
        icono: FileWarning,
        tono: 'rojo',
        href: listado(cxp, { estado: 'vencidas' }),
        accion: 'Pagar',
    },
    {
        titulo: `Por vencer en ${c.value.dias_por_vencer} días`,
        descripcion: 'Programa estos pagos',
        cantidad: c.value.cuentas_por_vencer.documentos,
        montos: c.value.cuentas_por_vencer.montos,
        icono: Wallet,
        tono: 'ambar',
        href: listado(cxp, { estado: 'por_vencer' }),
        accion: 'Ver cuentas',
    },
    {
        titulo: 'Entregas atrasadas',
        descripcion: 'Órdenes con la fecha de entrega vencida',
        cantidad: c.value.ordenes_entrega_vencida,
        icono: AlarmClock,
        tono: 'rojo',
        href: listado(oc, { entrega: 'vencida' }),
        accion: 'Revisar órdenes',
    },
    {
        titulo: 'Órdenes por recibir',
        descripcion: 'Aprobadas o con recepción parcial',
        cantidad: c.value.ordenes_por_recibir,
        icono: Truck,
        tono: 'azul',
        href: listado(oc, { estado: 'POR_RECIBIR' }),
        accion: 'Recibir en almacén',
    },
    {
        titulo: 'Recepciones por facturar',
        descripcion: 'Mercadería recibida sin comprobante de compra',
        cantidad: c.value.recepciones_por_facturar,
        icono: Receipt,
        tono: 'ambar',
        href: listado(ni, { estado: 'POR_FACTURAR' }),
        accion: 'Registrar comprobantes',
    },
    {
        titulo: 'Listos para adjudicar',
        descripcion: 'Requerimientos en evaluación con cotizaciones',
        cantidad: c.value.requerimientos_por_adjudicar,
        icono: ClipboardCheck,
        tono: 'azul',
        href: listado(req, { estado: 'EN_EVALUACION' }),
        accion: 'Comparar ofertas',
    },
    {
        titulo: 'Adjudicados sin orden',
        descripcion: 'Falta generar la orden de compra',
        cantidad: c.value.requerimientos_sin_orden,
        icono: PackageOpen,
        tono: 'ambar',
        href: listado(req, { estado: 'ADJUDICADA' }),
        accion: 'Generar órdenes',
    },
    {
        titulo: 'Cotizaciones vencidas',
        descripcion:
            'Requerimientos enviados con el plazo de respuesta vencido',
        cantidad: c.value.requerimientos_vencidos,
        icono: CalendarClock,
        tono: 'ambar',
        href: listado(req, { estado: 'ENVIADA' }),
        accion: 'Hacer seguimiento',
    },
    {
        titulo: 'Lotes vencidos con stock',
        descripcion: 'Retíralos de la venta y regulariza con un ajuste',
        cantidad: a.value.lotes_vencidos,
        icono: Archive,
        tono: 'rojo',
        href: listado(lotes, { estado: 'vencidos' }),
        accion: 'Ver lotes vencidos',
    },
    {
        titulo: 'Bajo el stock mínimo',
        descripcion: 'Productos por reponer en algún almacén',
        cantidad: a.value.bajo_minimo,
        icono: Boxes,
        tono: 'ambar',
        href: listado(productos, { stock: 'bajo_minimo' }),
        accion: 'Ver productos',
    },
    {
        titulo: `Lotes por vencer en ${a.value.dias_alerta} días`,
        descripcion: 'Prioriza su venta o gestiona el canje',
        cantidad: a.value.lotes_por_vencer,
        icono: CalendarClock,
        tono: 'ambar',
        href: listado(lotes, { estado: 'por_vencer' }),
        accion: 'Ver lotes',
    },
    {
        titulo: 'Lotes en cuarentena',
        descripcion: 'Pendientes de liberar o bloquear',
        cantidad: a.value.lotes_cuarentena,
        icono: ClipboardCheck,
        tono: 'azul',
        href: listado(lotes, { estado: 'cuarentena' }),
        accion: 'Revisar lotes',
    },
    {
        titulo: 'Transferencias en tránsito',
        descripcion: 'Mercadería despachada que el destino aún no recibe',
        cantidad: a.value.transferencias_en_transito,
        icono: ArrowRightLeft,
        tono: 'ambar',
        href: listado(TransferenciaController.index().url, {
            estado: 'EN_TRANSITO',
        }),
        accion: 'Recibir',
    },
    {
        titulo: 'Ajustes por aprobar',
        descripcion: 'No mueven el stock hasta que otra persona los apruebe',
        cantidad: a.value.ajustes_por_aprobar,
        icono: SlidersHorizontal,
        tono: 'azul',
        href: listado(AjusteController.index().url, { estado: 'BORRADOR' }),
        accion: 'Revisar ajustes',
    },
]);

const conPendientes = computed(() =>
    tarjetas.value.filter((t) => t.cantidad > 0),
);
const alDia = computed(() => tarjetas.value.filter((t) => t.cantidad === 0));
</script>

<template>
    <Head title="Inicio" />
    <div class="flex flex-1 flex-col gap-4 p-3 md:p-4">
        <div>
            <h1 class="text-base font-semibold tracking-tight">
                Pendientes de ventas, compras y almacén
            </h1>
            <p class="text-xs text-muted-foreground">
                Lo que requiere tu atención hoy. Cada tarjeta abre el listado ya
                filtrado.
            </p>
        </div>

        <div
            v-if="conPendientes.length"
            class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"
        >
            <Link
                v-for="t in conPendientes"
                :key="t.titulo"
                :href="t.href"
                class="group flex flex-col gap-3 rounded-lg border bg-card p-4 shadow-xs transition-colors hover:border-primary/40 hover:bg-accent/30"
            >
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-sm font-medium">{{ t.titulo }}</p>
                        <p class="text-xs text-muted-foreground">
                            {{ t.descripcion }}
                        </p>
                    </div>
                    <div
                        class="flex size-9 shrink-0 items-center justify-center rounded-md"
                        :class="TONOS[t.tono]"
                    >
                        <component :is="t.icono" class="size-4" />
                    </div>
                </div>
                <div>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ t.cantidad }}
                    </p>
                    <p
                        v-if="t.montos?.length"
                        class="text-xs text-muted-foreground tabular-nums"
                    >
                        <span v-for="(m, i) in t.montos" :key="m.codigo"
                            ><template v-if="i"> · </template>{{ m.simbolo }}
                            {{ num(m.saldo) }}</span
                        >
                    </p>
                </div>
                <span
                    class="mt-auto inline-flex items-center gap-1 text-xs font-medium text-primary"
                >
                    {{ t.accion }}
                    <ArrowRight
                        class="size-3.5 transition-transform group-hover:translate-x-0.5"
                    />
                </span>
            </Link>
        </div>

        <div
            v-else
            class="flex flex-col items-center gap-2 rounded-lg border bg-card px-4 py-12 text-center text-muted-foreground shadow-xs"
        >
            <CircleCheckBig class="size-8 text-emerald-500" />
            <p class="text-sm">
                No tienes pendientes de ventas, compras ni almacén. ¡Todo al
                día!
            </p>
        </div>

        <div
            v-if="alDia.length && conPendientes.length"
            class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground"
        >
            <span class="inline-flex items-center gap-1 font-medium">
                <CircleCheckBig class="size-3.5 text-emerald-500" /> Al día:
            </span>
            <span v-for="t in alDia" :key="t.titulo">{{ t.titulo }}</span>
        </div>
    </div>
</template>
