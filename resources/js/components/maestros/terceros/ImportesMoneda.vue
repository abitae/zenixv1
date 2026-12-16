<script setup lang="ts">
import { num } from '@/lib/formato';
defineProps<{
    importes: { importe: number | string; moneda: { codigo: string } }[];
    parcial?: boolean;
    soloOtras?: boolean;
}>();
</script>
<template>
    <div class="grid gap-0.5 tabular-nums">
        <span
            v-if="!importes.length && !soloOtras"
            class="text-muted-foreground"
            >—</span
        >
        <span
            v-for="m in importes.filter(
                (i) => !soloOtras || i.moneda.codigo !== 'PEN',
            )"
            :key="m.moneda.codigo"
            class="whitespace-nowrap"
            >{{ m.moneda.codigo }} {{ num(m.importe) }}</span
        >
        <span
            v-if="parcial && importes.some((m) => m.moneda.codigo !== 'PEN')"
            class="text-[11px] font-medium text-amber-700 dark:text-amber-300"
            >Cálculo parcial · solo PEN</span
        >
    </div>
</template>
