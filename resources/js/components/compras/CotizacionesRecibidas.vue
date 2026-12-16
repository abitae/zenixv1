<script setup lang="ts">
import { puede } from '@/lib/permisos';
import { Pencil, Trash2 } from '@lucide/vue';
import { fecha, num } from '@/lib/formato';
import { condicionPago } from './requerimientos';
import type { Cotizacion, Requerimiento } from './requerimientos';

const props = defineProps<{
    requerimiento: Requerimiento;
    puedeCotizar: boolean;
}>();
const emit = defineEmits<{
    editar: [c: Cotizacion];
    eliminar: [c: Cotizacion];
}>();

const ofertados = (c: Cotizacion) =>
    c.detalles.filter((d) => d.disponible).length;
const ganados = (c: Cotizacion) =>
    c.detalles.filter((d) => d.seleccionado).length;
const vencida = (c: Cotizacion) =>
    !!c.valida_hasta &&
    c.valida_hasta.slice(0, 10) < new Date().toISOString().slice(0, 10);
const total = props.requerimiento.detalles.length;
</script>

<template>
    <div class="overflow-x-auto rounded-lg border bg-card shadow-xs">
        <table class="w-full text-sm">
            <thead
                class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
            >
                <tr>
                    <th class="px-3 py-2 text-left">Proveedor</th>
                    <th class="px-3 py-2 text-left">N° / Fecha</th>
                    <th class="px-3 py-2 text-left">Condiciones</th>
                    <th class="px-3 py-2 text-right">Productos</th>
                    <th class="px-3 py-2 text-right">Subtotal</th>
                    <th class="px-3 py-2 text-right">Total</th>
                    <th class="w-20" />
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="c in requerimiento.cotizaciones"
                    :key="c.id"
                    class="border-t hover:bg-muted/30"
                    @dblclick="
                        puedeCotizar &&
                        puede('compras.cotizaciones.editar') &&
                        emit('editar', c)
                    "
                >
                    <td class="px-3 py-2">
                        <div class="font-medium">
                            {{ c.proveedor.razon_social }}
                        </div>
                        <div
                            class="font-mono text-[11px] text-muted-foreground"
                        >
                            {{ c.proveedor.numero_documento }}
                        </div>
                    </td>
                    <td class="px-3 py-2 text-xs">
                        <div>{{ c.numero_proveedor || 'S/N' }}</div>
                        <div class="text-muted-foreground">
                            {{ fecha(c.fecha) }} ·
                            <span :class="{ 'text-destructive': vencida(c) }"
                                >válida {{ fecha(c.valida_hasta) }}</span
                            >
                        </div>
                    </td>
                    <td class="px-3 py-2 text-xs">
                        <div>{{ condicionPago(c.condicion_pago) }}</div>
                        <div class="text-muted-foreground">
                            {{ c.moneda.codigo }}
                            <template v-if="Number(c.tipo_cambio) !== 1"
                                >· TC {{ num(c.tipo_cambio, 3) }}</template
                            >
                            · entrega {{ c.dias_entrega ?? '—' }} d
                        </div>
                    </td>
                    <td class="px-3 py-2 text-right text-xs tabular-nums">
                        <div>{{ ofertados(c) }} de {{ total }}</div>
                        <div
                            v-if="ganados(c)"
                            class="font-medium text-emerald-700 dark:text-emerald-400"
                        >
                            {{ ganados(c) }} adjudicado(s)
                        </div>
                    </td>
                    <td class="px-3 py-2 text-right tabular-nums">
                        {{ c.moneda.simbolo }} {{ num(c.subtotal) }}
                    </td>
                    <td class="px-3 py-2 text-right font-semibold tabular-nums">
                        {{ c.moneda.simbolo }} {{ num(c.total) }}
                    </td>
                    <td class="px-2 py-2 text-right whitespace-nowrap">
                        <template v-if="puedeCotizar">
                            <button
                                v-if="puede('compras.cotizaciones.editar')"
                                type="button"
                                class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                                title="Editar cotización"
                                aria-label="Editar cotización"
                                @click="emit('editar', c)"
                            >
                                <Pencil class="size-3.5" />
                            </button>
                            <button
                                v-if="puede('compras.cotizaciones.eliminar')"
                                type="button"
                                class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                title="Eliminar cotización"
                                aria-label="Eliminar cotización"
                                @click="emit('eliminar', c)"
                            >
                                <Trash2 class="size-3.5" />
                            </button>
                        </template>
                    </td>
                </tr>
                <tr v-if="!requerimiento.cotizaciones.length">
                    <td
                        colspan="7"
                        class="px-3 py-10 text-center text-sm text-muted-foreground"
                    >
                        Aún no se registran cotizaciones.
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
