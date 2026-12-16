<script setup lang="ts">
import { AlertTriangle } from '@lucide/vue';
import { Input } from '@/components/ui/input';
import { num } from '@/lib/formato';
defineProps<{
    simbolo?: string;
    subtotal: number;
    igvAplicable: number;
    igvMonto: number;
    total: number;
    diferencia: number;
}>();
const totalImpreso = defineModel<number | string>({ required: true });
</script>
<template>
    <tfoot class="border-t bg-muted/30 text-sm">
        <tr>
            <td colspan="8" class="px-3 pt-2 text-right text-muted-foreground">
                Subtotal
            </td>
            <td class="px-2 pt-2 text-right tabular-nums">
                {{ simbolo }} {{ num(subtotal) }}
            </td>
            <td />
        </tr>
        <tr>
            <td colspan="8" class="px-3 text-right text-muted-foreground">
                IGV ({{ igvAplicable }} %)
            </td>
            <td class="px-2 text-right tabular-nums">
                {{ simbolo }} {{ num(igvMonto) }}
            </td>
            <td />
        </tr>
        <tr class="font-semibold">
            <td colspan="8" class="px-3 pb-2 text-right">Total</td>
            <td class="px-2 pb-2 text-right tabular-nums">
                {{ simbolo }} {{ num(total) }}
            </td>
            <td />
        </tr>
        <tr>
            <td colspan="8" class="px-3 pb-2 text-right text-muted-foreground">
                <span
                    v-if="totalImpreso !== '' && diferencia !== 0"
                    class="mr-2 inline-flex items-center gap-1 text-amber-600 dark:text-amber-400"
                >
                    <AlertTriangle class="size-3.5" />
                    Diferencia de {{ simbolo }} {{ num(diferencia) }} con lo
                    calculado
                </span>
                <span
                    v-else-if="totalImpreso !== ''"
                    class="mr-2 text-emerald-600 dark:text-emerald-400"
                    >Cuadra con lo calculado</span
                >
                Total según comprobante
            </td>
            <td class="px-2 pb-2">
                <Input
                    v-model="totalImpreso"
                    type="number"
                    min="0"
                    step="0.01"
                    aria-label="Total según comprobante"
                    placeholder="Opcional"
                    class="text-right"
                    @keydown.enter.prevent
                />
            </td>
            <td />
        </tr>
    </tfoot>
</template>
