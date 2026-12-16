<script setup lang="ts">
/** Pestañas de filtro por estado con su contador (encima de la barra de filtros de un listado). */
defineProps<{
    pestanas: { valor: string; label: string; cantidad?: number }[];
}>();

const modelo = defineModel<string>({ required: true });
</script>

<template>
    <div class="flex gap-1 overflow-x-auto border-b px-2 pt-1.5" role="tablist">
        <button
            v-for="p in pestanas"
            :key="p.valor"
            type="button"
            role="tab"
            :aria-selected="modelo === p.valor"
            class="-mb-px inline-flex items-center gap-1.5 border-b-2 px-2.5 py-1.5 text-xs font-medium whitespace-nowrap transition-colors"
            :class="
                modelo === p.valor
                    ? 'border-primary text-foreground'
                    : 'border-transparent text-muted-foreground hover:text-foreground'
            "
            @click="modelo = p.valor"
        >
            {{ p.label }}
            <span
                v-if="p.cantidad !== undefined"
                class="rounded-full bg-muted px-1.5 text-[10px] tabular-nums"
                >{{ p.cantidad }}</span
            >
        </button>
    </div>
</template>
