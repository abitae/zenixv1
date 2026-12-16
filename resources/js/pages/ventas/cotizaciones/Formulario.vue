<script setup lang="ts">
import { FileText } from '@lucide/vue';
import CotizacionVentaController from '@/actions/App/Http/Controllers/Ventas/CotizacionVentaController';
import FormularioDocumentoVenta from '@/components/ventas/FormularioDocumentoVenta.vue';
import type { DocumentoFormulario } from '@/components/ventas/FormularioDocumentoVenta.vue';
import type { CatalogosVenta } from '@/components/ventas/ventas';

const props = defineProps<
    CatalogosVenta & { documento: DocumentoFormulario | null }
>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Ventas' },
            {
                title: 'Cotizaciones',
                href: CotizacionVentaController.index().url,
            },
            { title: 'Cotización' },
        ],
    },
});

const d = props.documento;
</script>

<template>
    <FormularioDocumentoVenta
        v-bind="props"
        nombre="cotización"
        :icono="FileText"
        descripcion="Propuesta de precios para el cliente. No reserva stock: solo informa el disponible."
        :guardar-en="
            d
                ? CotizacionVentaController.update(d.id)
                : CotizacionVentaController.store()
        "
        :cancelar="
            d
                ? CotizacionVentaController.show(d.id)
                : CotizacionVentaController.index()
        "
        :aviso="
            d?.estado === 'ENVIADA'
                ? 'Esta cotización ya fue enviada: al guardar los cambios vuelve a borrador y deberá enviarla de nuevo.'
                : undefined
        "
    />
</template>
