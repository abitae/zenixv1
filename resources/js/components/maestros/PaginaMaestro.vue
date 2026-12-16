<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import type { Component } from 'vue';

defineProps<{
    titulo: string;
    descripcion?: string;
    icono?: Component;
}>();
</script>

<template>
    <Head :title="titulo" />
    <div class="flex min-w-0 flex-1 flex-col gap-3 p-3 md:p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex min-w-0 items-center gap-2.5">
                <div
                    v-if="icono"
                    class="flex size-8 shrink-0 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                >
                    <component :is="icono" class="size-4" />
                </div>
                <div class="min-w-0">
                    <h1
                        class="truncate text-base leading-tight font-semibold tracking-tight"
                    >
                        {{ titulo }}
                    </h1>
                    <p
                        v-if="descripcion"
                        class="truncate text-xs text-muted-foreground"
                    >
                        {{ descripcion }}
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <slot name="acciones" />
            </div>
        </div>

        <div
            class="flex min-w-0 flex-col overflow-hidden rounded-lg border bg-card shadow-xs"
        >
            <slot />
        </div>

        <slot name="dialogos" />
    </div>
</template>
