<script setup lang="ts">
import ComprobanteVentaController from '@/actions/App/Http/Controllers/Ventas/ComprobanteVentaController';
import ListadoComprobantesVenta from '@/components/ventas/ListadoComprobantesVenta.vue';
import type { PropsListadoComprobantes } from '@/components/ventas/ListadoComprobantesVenta.vue';

const props = defineProps<PropsListadoComprobantes>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Ventas' },
            {
                title: 'Comprobantes',
                href: ComprobanteVentaController.index().url,
            },
        ],
    },
});
</script>

<template>
    <ListadoComprobantesVenta v-bind="props" />
</template>
