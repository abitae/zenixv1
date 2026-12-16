<script setup lang="ts">
import { ShoppingCart } from '@lucide/vue';
import PedidoVentaController from '@/actions/App/Http/Controllers/Ventas/PedidoVentaController';
import DetalleDocumentoVenta from '@/components/ventas/DetalleDocumentoVenta.vue';
import type { DocumentoVenta } from '@/components/ventas/DetalleDocumentoVenta.vue';

defineProps<{ documento: DocumentoVenta }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Ventas' },
            { title: 'Pedidos', href: PedidoVentaController.index().url },
            { title: 'Detalle' },
        ],
    },
});
</script>

<template>
    <DetalleDocumentoVenta
        :documento="documento"
        tipo="pedido"
        :icono="ShoppingCart"
    />
</template>
