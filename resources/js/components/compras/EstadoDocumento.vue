<script setup lang="ts">
import { computed } from 'vue';
const props = defineProps<{
    errores: Record<string, unknown>;
    producto?: boolean;
    selector?: boolean;
    /** Qué busca F4 (por defecto, proveedor u orden). */
    textoSelector?: string;
}>();
const mensajes = computed(() => [
    ...new Set(Object.values(props.errores).flat().filter(Boolean)),
]);
</script>
<template>
    <div class="flex flex-wrap gap-x-4 text-xs text-muted-foreground">
        <span v-if="producto">F2 o Alt+N · Agregar producto</span>
        <span v-if="selector"
            >F4 · {{ textoSelector ?? 'Buscar proveedor u orden' }}</span
        >
        <span>Enter / Mayús+Enter · Recorrer campos de línea</span>
        <span>Ctrl+Enter · Guardar</span>
    </div>
    <div
        v-if="mensajes.length"
        data-resumen-error
        tabindex="-1"
        role="alert"
        class="rounded-md border border-destructive/40 bg-destructive/5 p-2 text-sm text-destructive"
    >
        <strong>Revise los datos antes de guardar</strong>
        <ul>
            <li v-for="mensaje in mensajes" :key="String(mensaje)">
                {{ mensaje }}
            </li>
        </ul>
    </div>
</template>
