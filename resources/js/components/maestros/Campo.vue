<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

const props = defineProps<{
    label?: string;
    error?: string;
    ayuda?: string;
    requerido?: boolean;
    for?: string;
    class?: HTMLAttributes['class'];
}>();
</script>

<template>
    <div :class="cn('grid min-w-0 content-start gap-1', props.class)">
        <label
            v-if="label"
            :for="props.for"
            class="text-xs font-medium text-muted-foreground"
        >
            {{ label }}<span v-if="requerido" class="text-destructive"> *</span>
        </label>
        <slot />
        <p v-if="error" class="text-xs text-destructive">{{ error }}</p>
        <p v-else-if="ayuda" class="text-[11px] text-muted-foreground">
            {{ ayuda }}
        </p>
    </div>
</template>
