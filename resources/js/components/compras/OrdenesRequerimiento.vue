<script setup lang="ts">
import { puede } from '@/lib/permisos';
import { Link } from '@inertiajs/vue3';
import { Printer } from '@lucide/vue';
import { computed, ref } from 'vue';
import OrdenCompraController from '@/actions/App/Http/Controllers/Compras/OrdenCompraController';
import { Etiqueta } from '@/components/maestros';
import VistaPreviaPdf from '@/components/VistaPreviaPdf.vue';
import { fecha, num } from '@/lib/formato';
import { condicionPago, ESTADOS_OC } from './requerimientos';
import type { OrdenCompraResumen } from './requerimientos';

const props = defineProps<{ ordenes: OrdenCompraResumen[] }>();

const vigentes = computed(() =>
    props.ordenes.filter((o) => o.estado !== 'ANULADA'),
);
const totalSoles = computed(() =>
    vigentes.value
        .filter((o) => o.moneda.codigo === 'PEN')
        .reduce((t, o) => t + Number(o.total), 0),
);

const pdfAbierto = ref(false);
const seleccionada = ref<OrdenCompraResumen | null>(null);
const imprimir = (o: OrdenCompraResumen) => {
    seleccionada.value = o;
    pdfAbierto.value = true;
};
</script>

<template>
    <div class="overflow-x-auto rounded-lg border bg-card shadow-xs">
        <table class="w-full text-sm">
            <thead
                class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
            >
                <tr>
                    <th class="px-3 py-2 text-left">Número</th>
                    <th class="px-3 py-2 text-left">Proveedor</th>
                    <th class="px-3 py-2 text-left">Emisión / entrega</th>
                    <th class="px-3 py-2 text-left">Condición</th>
                    <th class="px-3 py-2 text-right">Líneas</th>
                    <th class="px-3 py-2 text-right">Total</th>
                    <th class="px-3 py-2 text-left">Estado</th>
                    <th class="w-12" />
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="o in ordenes"
                    :key="o.id"
                    class="border-t hover:bg-muted/30"
                    :class="{ 'opacity-60': o.estado === 'ANULADA' }"
                >
                    <td class="px-3 py-2">
                        <Link
                            :href="OrdenCompraController.show(o.id)"
                            class="font-mono text-xs font-medium text-primary hover:underline"
                            >{{ o.numero }}</Link
                        >
                    </td>
                    <td class="px-3 py-2">
                        <div class="font-medium">
                            {{ o.proveedor.razon_social }}
                        </div>
                        <div
                            class="font-mono text-[11px] text-muted-foreground"
                        >
                            {{ o.proveedor.numero_documento }}
                        </div>
                    </td>
                    <td class="px-3 py-2 text-xs">
                        <div>{{ fecha(o.fecha) }}</div>
                        <div class="text-muted-foreground">
                            entrega {{ fecha(o.fecha_entrega) }}
                        </div>
                    </td>
                    <td class="px-3 py-2 text-xs">
                        {{ condicionPago(o.condicion_pago) }}
                    </td>
                    <td class="px-3 py-2 text-right text-xs tabular-nums">
                        {{ o.detalles_count }}
                    </td>
                    <td class="px-3 py-2 text-right font-semibold tabular-nums">
                        {{ o.moneda.simbolo }} {{ num(o.total) }}
                    </td>
                    <td class="px-3 py-2">
                        <Etiqueta
                            :tono="ESTADOS_OC[o.estado]?.tono ?? 'gris'"
                            >{{
                                ESTADOS_OC[o.estado]?.label ?? o.estado
                            }}</Etiqueta
                        >
                    </td>
                    <td class="px-2 py-2 text-right">
                        <button
                            v-if="puede('compras.ordenes_compra.exportar')"
                            type="button"
                            class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                            :title="`Imprimir ${o.numero}`"
                            :aria-label="`Imprimir ${o.numero}`"
                            @click="imprimir(o)"
                        >
                            <Printer class="size-3.5" />
                        </button>
                    </td>
                </tr>
            </tbody>
            <tfoot v-if="vigentes.length > 1 && totalSoles > 0">
                <tr class="border-t bg-muted/30 text-xs">
                    <td
                        colspan="5"
                        class="px-3 py-2 text-right text-muted-foreground"
                    >
                        Total de órdenes en soles
                    </td>
                    <td class="px-3 py-2 text-right font-semibold tabular-nums">
                        S/ {{ num(totalSoles) }}
                    </td>
                    <td colspan="2" />
                </tr>
            </tfoot>
        </table>
    </div>

    <VistaPreviaPdf
        v-model:abierto="pdfAbierto"
        :titulo="`Orden de compra ${seleccionada?.numero ?? ''}`"
        :url="
            seleccionada ? OrdenCompraController.pdf(seleccionada.id).url : null
        "
    />
</template>
