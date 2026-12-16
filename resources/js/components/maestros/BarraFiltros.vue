<script setup lang="ts">
import { FilterX, Search, X } from '@lucide/vue';
import { Input } from '@/components/ui/input';
import CampoSelect from './CampoSelect.vue';

withDefaults(
    defineProps<{
        placeholder?: string;
        conEstado?: boolean;
        /** Muestra el botón "Limpiar filtros" (hay filtros distintos de los por defecto). */
        limpiable?: boolean;
    }>(),
    { placeholder: 'Buscar…', conEstado: true },
);

const emit = defineEmits<{ limpiar: [] }>();

const q = defineModel<string>('q', { required: true });
const estado = defineModel<string>('estado', { default: '' });

const estados = [
    { value: '', label: 'Todos los estados' },
    { value: 'activos', label: 'Activos' },
    { value: 'inactivos', label: 'Inactivos' },
];
</script>

<template>
    <div
        class="compacto flex flex-wrap items-center gap-2 border-b bg-muted/20 px-3 py-2"
    >
        <div class="relative w-full sm:w-72">
            <Search
                class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                v-model="q"
                :placeholder="placeholder"
                class="bg-background pr-7 pl-8"
            />
            <button
                v-if="q"
                type="button"
                class="absolute top-1/2 right-2 -translate-y-1/2 rounded-sm text-muted-foreground hover:text-foreground"
                aria-label="Limpiar búsqueda"
                @click="q = ''"
            >
                <X class="size-3.5" />
            </button>
        </div>
        <slot />
        <CampoSelect
            v-if="conEstado"
            v-model="estado"
            :opciones="estados"
            class="w-40 bg-background"
        />
        <button
            v-if="limpiable"
            type="button"
            class="inline-flex h-8 items-center gap-1 rounded-md px-2 text-xs font-medium text-muted-foreground hover:bg-accent hover:text-foreground"
            @click="emit('limpiar')"
        >
            <FilterX class="size-3.5" /> Limpiar filtros
        </button>
        <div class="ml-auto flex items-center gap-2">
            <slot name="derecha" />
        </div>
    </div>
</template>
