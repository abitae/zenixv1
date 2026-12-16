<script setup lang="ts">
import { onMounted, onUpdated, useTemplateRef, useId } from 'vue';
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
const raiz = useTemplateRef('campo');
const id = useId();
function asociar() {
    const control = raiz.value?.querySelector<HTMLElement>(
        'input:not([type=hidden]),select,textarea,button[role=combobox]',
    );
    const label = raiz.value?.querySelector('label');
    if (!control || !label) return;
    control.id ||= props.for ?? id;
    label.htmlFor = control.id;
    if (props.error || props.ayuda)
        control.setAttribute('aria-describedby', id + '-ayuda');
    else if (control.getAttribute('aria-describedby') === id + '-ayuda')
        control.removeAttribute('aria-describedby');
    if (props.requerido) control.setAttribute('aria-required', 'true');
    else control.removeAttribute('aria-required');
}
onMounted(asociar);
onUpdated(asociar);
</script>

<template>
    <div
        ref="campo"
        :data-error-campo="error ? true : undefined"
        :class="cn('grid min-w-0 content-start gap-1', props.class)"
    >
        <label
            v-if="label"
            :for="props.for"
            class="text-xs font-medium text-muted-foreground"
        >
            {{ label }}<span v-if="requerido" class="text-destructive"> *</span>
        </label>
        <slot />
        <p :id="id + '-ayuda'" v-if="error" class="text-xs text-destructive">
            {{ error }}
        </p>
        <p
            :id="id + '-ayuda'"
            v-else-if="ayuda"
            class="text-[11px] text-muted-foreground"
        >
            {{ ayuda }}
        </p>
    </div>
</template>
