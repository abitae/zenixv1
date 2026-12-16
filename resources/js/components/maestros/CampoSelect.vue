<script setup lang="ts" generic="V extends string | number | null">
import { ChevronDown } from '@lucide/vue';
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

type Opcion = { value: V | string | number | null; label: string };

defineOptions({ inheritAttrs: false });

const props = defineProps<{
    opciones: Opcion[];
    /** Texto de la opción vacía (valor null). Si no se indica, no hay opción vacía. */
    vacio?: string;
    class?: HTMLAttributes['class'];
    invalido?: boolean;
}>();

const modelo = defineModel<V | string | number | null>();
</script>

<template>
    <div :class="cn('relative', props.class)">
        <select
            v-model="modelo"
            v-bind="$attrs"
            :aria-invalid="invalido || undefined"
            class="h-8 w-full min-w-0 appearance-none truncate rounded-md border border-input bg-transparent py-1 pr-7 pl-2.5 text-sm shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive dark:bg-input/30"
            :class="{
                'text-muted-foreground': modelo === null || modelo === '',
            }"
        >
            <option v-if="vacio !== undefined" :value="null">
                {{ vacio }}
            </option>
            <option
                v-for="opcion in opciones"
                :key="String(opcion.value)"
                :value="opcion.value"
                class="text-foreground"
            >
                {{ opcion.label }}
            </option>
        </select>
        <ChevronDown
            class="pointer-events-none absolute top-1/2 right-2 size-3.5 -translate-y-1/2 text-muted-foreground"
        />
    </div>
</template>
