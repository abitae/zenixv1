<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import type { Paginado } from '@/types/maestros';
import CampoSelect from './CampoSelect.vue';

const props = defineProps<{
    paginado: Paginado<unknown>;
}>();

const porPagina = defineModel<number>('porPagina', { required: true });

const emit = defineEmits<{ ir: [url: string | null] }>();

const paginas = computed(() => props.paginado.links.slice(1, -1));
const anterior = computed(() => props.paginado.links[0]?.url ?? null);
const siguiente = computed(() => props.paginado.links.at(-1)?.url ?? null);

const opciones = [10, 20, 50, 100].map((n) => ({
    value: n,
    label: `${n} / pág.`,
}));
const fmt = new Intl.NumberFormat('es-PE');
</script>

<template>
    <div
        class="flex flex-wrap items-center justify-between gap-2 border-t bg-muted/20 px-3 py-1.5 text-xs text-muted-foreground"
    >
        <div class="flex items-center gap-3">
            <span v-if="paginado.total">
                <span class="font-medium text-foreground"
                    >{{ fmt.format(paginado.from ?? 0) }}–{{
                        fmt.format(paginado.to ?? 0)
                    }}</span
                >
                de {{ fmt.format(paginado.total) }}
            </span>
            <span v-else>Sin resultados</span>
            <CampoSelect
                v-model="porPagina"
                :opciones="opciones"
                class="w-28 bg-background [&_select]:h-7 [&_select]:text-xs"
                aria-label="Registros por página"
            />
        </div>

        <nav
            v-if="paginado.last_page > 1"
            class="flex items-center gap-0.5"
            aria-label="Paginación"
        >
            <button
                type="button"
                class="inline-flex size-7 items-center justify-center rounded-md hover:bg-accent hover:text-foreground disabled:pointer-events-none disabled:opacity-40"
                :disabled="!anterior"
                aria-label="Anterior"
                @click="emit('ir', anterior)"
            >
                <ChevronLeft class="size-4" />
            </button>
            <template v-for="(enlace, i) in paginas" :key="i">
                <span v-if="!enlace.url" class="px-1.5">…</span>
                <button
                    v-else
                    type="button"
                    class="inline-flex h-7 min-w-7 items-center justify-center rounded-md px-1.5 tabular-nums"
                    :class="
                        enlace.active
                            ? 'border bg-background font-semibold text-foreground shadow-xs'
                            : 'hover:bg-accent hover:text-foreground'
                    "
                    :aria-current="enlace.active ? 'page' : undefined"
                    @click="emit('ir', enlace.url)"
                >
                    {{ enlace.label }}
                </button>
            </template>
            <button
                type="button"
                class="inline-flex size-7 items-center justify-center rounded-md hover:bg-accent hover:text-foreground disabled:pointer-events-none disabled:opacity-40"
                :disabled="!siguiente"
                aria-label="Siguiente"
                @click="emit('ir', siguiente)"
            >
                <ChevronRight class="size-4" />
            </button>
        </nav>
    </div>
</template>
