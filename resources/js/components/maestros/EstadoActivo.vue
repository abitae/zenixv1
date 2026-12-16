<script setup lang="ts">
withDefaults(
    defineProps<{
        activo: boolean;
        si?: string;
        no?: string;
    }>(),
    { si: 'Activo', no: 'Inactivo' },
);
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px] font-medium whitespace-nowrap"
        :class="
            activo
                ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-400'
                : 'border-border bg-muted text-muted-foreground'
        "
    >
        <span
            class="size-1.5 rounded-full"
            :class="activo ? 'bg-emerald-500' : 'bg-muted-foreground/50'"
        />
        {{ activo ? si : no }}
    </span>
</template>
