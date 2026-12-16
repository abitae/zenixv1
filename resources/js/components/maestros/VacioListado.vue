<script setup lang="ts">
import { History, Inbox } from '@lucide/vue';
import { Button } from '@/components/ui/button';

/** Estado vacío de un listado con acciones: ampliar el periodo y la acción principal (slot). */
defineProps<{
    mensaje: string;
    /** El listado está limitado por fechas: ofrece ver todo el historial. */
    ampliable?: boolean;
}>();

const emit = defineEmits<{ ampliar: [] }>();
</script>

<template>
    <div class="flex flex-col items-center gap-3 text-muted-foreground">
        <Inbox class="size-8 stroke-1" />
        <p class="text-sm">{{ mensaje }}</p>
        <div class="flex flex-wrap justify-center gap-2">
            <Button
                v-if="ampliable"
                variant="outline"
                size="sm"
                @click="emit('ampliar')"
            >
                <History /> Ver todo el historial
            </Button>
            <slot />
        </div>
    </div>
</template>
