<script setup lang="ts">
import { FileText } from '@lucide/vue';
import CotizacionVentaController from '@/actions/App/Http/Controllers/Ventas/CotizacionVentaController';
import PedidoVentaController from '@/actions/App/Http/Controllers/Ventas/PedidoVentaController';
import ListadoDocumentoVenta from '@/components/ventas/ListadoDocumentoVenta.vue';
import type { FilaDocumentoVenta } from '@/components/ventas/ListadoDocumentoVenta.vue';
import { ESTADOS_COTIZACION } from '@/components/ventas/ventas';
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
            {
                title: 'Cotizaciones',
                href: CotizacionVentaController.index().url,
            },
        ],
    },
});
</script>

<template>
    <ListadoDocumentoVenta
        v-bind="props"
        titulo="Cotizaciones de venta"
        descripcion="Propuestas de precio al cliente: envíalas, registra su respuesta y conviértelas en pedido"
        :icono="FileText"
        :estados="ESTADOS_COTIZACION"
        nuevo="Nueva cotización"
        :crear="CotizacionVentaController.create()"
        :ver="(id) => CotizacionVentaController.show(id)"
        :pdf="(id) => CotizacionVentaController.pdf(id).url"
        :vigentes="['BORRADOR', 'ENVIADA', 'ACEPTADA']"
        :relacion="{
            titulo: 'Pedido',
            ver: (id) => PedidoVentaController.show(id),
        }"
    />
</template>
