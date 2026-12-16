<script setup lang="ts">
import { FileText } from '@lucide/vue';
import CotizacionVentaController from '@/actions/App/Http/Controllers/Ventas/CotizacionVentaController';
import DetalleDocumentoVenta from '@/components/ventas/DetalleDocumentoVenta.vue';
import type { DocumentoVenta } from '@/components/ventas/DetalleDocumentoVenta.vue';

defineProps<{ documento: DocumentoVenta }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Ventas' },
            {
                title: 'Cotizaciones',
                href: CotizacionVentaController.index().url,
            },
            { title: 'Detalle' },
        ],
    },
});
</script>

<template>
    <DetalleDocumentoVenta
        :documento="documento"
        tipo="cotizacion"
        :icono="FileText"
    />
</template>
