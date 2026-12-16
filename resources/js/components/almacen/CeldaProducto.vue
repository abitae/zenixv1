<script setup lang="ts">
import { computed } from 'vue';

/** Nombre del producto con su concentración y, debajo, código y laboratorio. */
const props = defineProps<{
    producto: {
        codigo: string;
        nombre: string;
        concentracion?: string | null;
        laboratorio?: string | { nombre: string } | null;
    };
    /** Una sola línea para el nombre (en tablas anchas). */
    recortar?: boolean;
}>();

const laboratorio = computed(() => {
    const l = props.producto.laboratorio;

    return typeof l === 'string' ? l : (l?.nombre ?? null);
});
</script>

<template>
    <div class="min-w-0">
        <div
            class="flex flex-wrap items-center gap-1.5"
            :class="{ 'line-clamp-1': recortar }"
        >
            <span class="font-medium">
                {{ producto.nombre }}
                <span
                    v-if="producto.concentracion"
                    class="font-normal text-muted-foreground"
                    >{{ producto.concentracion }}</span
                >
            </span>
            <slot name="etiquetas" />
        </div>
        <p class="text-[11px] text-muted-foreground">
            <span class="font-mono">{{ producto.codigo }}</span>
            <template v-if="laboratorio"> · {{ laboratorio }}</template>
            <slot />
        </p>
    </div>
</template>
