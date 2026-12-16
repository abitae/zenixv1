<script setup lang="ts">
import { ShoppingCart } from '@lucide/vue';
import CotizacionVentaController from '@/actions/App/Http/Controllers/Ventas/CotizacionVentaController';
import PedidoVentaController from '@/actions/App/Http/Controllers/Ventas/PedidoVentaController';
import ListadoDocumentoVenta from '@/components/ventas/ListadoDocumentoVenta.vue';
import type { FilaDocumentoVenta } from '@/components/ventas/ListadoDocumentoVenta.vue';
import { ESTADOS_PEDIDO } from '@/components/ventas/ventas';
import type { FiltrosBase, Paginado } from '@/types/maestros';

const props = defineProps<{
    registros: Paginado<FilaDocumentoVenta>;
    filtros: FiltrosBase & {
        almacen_id: string;
        vendedor_id: string;
        desde: string;
        hasta: string;
    };
    conteo: Record<string, number>;
    almacenes: { id: number; codigo: string; nombre: string }[];
    vendedores: { id: number; nombres: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Ventas' },
            { title: 'Pedidos', href: PedidoVentaController.index().url },
        ],
    },
});
</script>

<template>
    <ListadoDocumentoVenta
        v-bind="props"
        titulo="Pedidos de venta"
        descripcion="Pedidos del cliente: al aprobarlos se reserva el stock por lote hasta facturarlos"
        :icono="ShoppingCart"
        :estados="ESTADOS_PEDIDO"
        nuevo="Nuevo pedido"
        :crear="PedidoVentaController.create()"
        :ver="(id) => PedidoVentaController.show(id)"
        :pdf="(id) => PedidoVentaController.pdf(id).url"
        :vigentes="['BORRADOR', 'APROBADO', 'PARCIAL']"
        :relacion="{
            titulo: 'Cotización',
            ver: (id) => CotizacionVentaController.show(id),
        }"
    />
</template>
