<script setup lang="ts">
import { ShoppingCart } from '@lucide/vue';
import PedidoVentaController from '@/actions/App/Http/Controllers/Ventas/PedidoVentaController';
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
            { title: 'Pedidos', href: PedidoVentaController.index().url },
            { title: 'Pedido' },
        ],
    },
});

const d = props.documento;
</script>

<template>
    <FormularioDocumentoVenta
        v-bind="props"
        nombre="pedido"
        :icono="ShoppingCart"
        descripcion="Al aprobar el pedido se reserva el stock por lote (primero lo que vence antes)."
        :guardar-en="
            d
                ? PedidoVentaController.update(d.id)
                : PedidoVentaController.store()
        "
        :cancelar="
            d ? PedidoVentaController.show(d.id) : PedidoVentaController.index()
        "
    />
</template>
