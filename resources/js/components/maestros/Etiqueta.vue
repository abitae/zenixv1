<script setup lang="ts">
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        tono?:
            | 'gris'
            | 'azul'
            | 'verde'
            | 'ambar'
            | 'rojo'
            | 'violeta'
            | 'cian';
    }>(),
    { tono: 'gris' },
);

const clases = computed(
    () =>
        ({
            gris: 'border-border bg-muted text-muted-foreground',
            azul: 'border-blue-200 bg-blue-50 text-blue-700 dark:border-blue-900 dark:bg-blue-950/50 dark:text-blue-400',
            verde: 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-400',
            ambar: 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-900 dark:bg-amber-950/50 dark:text-amber-400',
            rojo: 'border-red-200 bg-red-50 text-red-700 dark:border-red-900 dark:bg-red-950/50 dark:text-red-400',
            violeta:
                'border-violet-200 bg-violet-50 text-violet-700 dark:border-violet-900 dark:bg-violet-950/50 dark:text-violet-400',
            cian: 'border-cyan-200 bg-cyan-50 text-cyan-700 dark:border-cyan-900 dark:bg-cyan-950/50 dark:text-cyan-400',
        })[props.tono],
);
</script>

<template>
    <span
        class="inline-flex items-center gap-1 rounded border px-1.5 py-px text-[11px] font-medium whitespace-nowrap [&>svg]:size-3"
        :class="clases"
    >
        <slot />
    </span>
</template>
