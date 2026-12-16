<script setup lang="ts">
import { Etiqueta } from '@/components/maestros';
import { cant, soles } from '@/lib/formato';
import { MOTIVOS_AJUSTE } from './inventario';
defineProps<{
    esFisico: boolean;
    motivo: (typeof MOTIVOS_AJUSTE)[string];
    total: number;
    sinContar: number;
    resumen: {
        entran: number;
        salen: number;
        valor: number;
        conDiferencia: number;
    };
}>();
</script>
<template>
    <span v-if="esFisico" class="text-xs text-muted-foreground">
        {{ resumen.conDiferencia }} de {{ total }} lotes con diferencia ·
        {{ sinContar }} sin contar
    </span>
    <Etiqueta v-if="motivo" :tono="motivo.tono">{{ motivo.label }}</Etiqueta>
    <span
        v-if="resumen.entran"
        class="text-sm text-emerald-600 tabular-nums dark:text-emerald-400"
        >+{{ cant(resumen.entran) }} u.</span
    >
    <span v-if="resumen.salen" class="text-sm text-destructive tabular-nums"
        >−{{ cant(resumen.salen) }} u.</span
    >
    <span class="text-sm">
        Valor
        <strong
            class="tabular-nums"
            :class="resumen.valor < 0 ? 'text-destructive' : ''"
            >{{ soles(resumen.valor) }}</strong
        >
    </span>
</template>
