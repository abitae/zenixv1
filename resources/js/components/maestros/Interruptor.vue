<script setup lang="ts">
import { useId } from 'vue';

defineProps<{
    label: string;
    descripcion?: string;
}>();

const valor = defineModel<boolean>({ default: false });
const id = useId();
</script>

<template>
    <div class="flex items-start gap-2.5">
        <button
            :id="id"
            type="button"
            role="switch"
            :aria-checked="valor"
            class="relative mt-0.5 inline-flex h-4.5 w-8 shrink-0 cursor-pointer items-center rounded-full border border-transparent transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
            :class="valor ? 'bg-primary' : 'bg-input dark:bg-input/80'"
            @click="valor = !valor"
        >
            <span
                class="pointer-events-none block size-3.5 rounded-full bg-background shadow-sm ring-0 transition-transform"
                :class="
                    valor ? 'translate-x-[calc(100%-1px)]' : 'translate-x-px'
                "
            />
        </button>
        <label :for="id" class="grid cursor-pointer gap-0.5 select-none">
            <span class="text-sm leading-tight">{{ label }}</span>
            <span
                v-if="descripcion"
                class="text-[11px] leading-tight text-muted-foreground"
                >{{ descripcion }}</span
            >
        </label>
    </div>
</template>
