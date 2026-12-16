<script setup lang="ts">
import NotaCreditoController from '@/actions/App/Http/Controllers/Ventas/NotaCreditoController';
import ListadoComprobantesVenta from '@/components/ventas/ListadoComprobantesVenta.vue';
import type { PropsListadoComprobantes } from '@/components/ventas/ListadoComprobantesVenta.vue';

const props = defineProps<PropsListadoComprobantes>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Ventas' },
            {
                title: 'Notas de crédito',
                href: NotaCreditoController.index().url,
            },
        ],
    },
});
</script>

<template>
    <ListadoComprobantesVenta v-bind="props" notas />
</template>
