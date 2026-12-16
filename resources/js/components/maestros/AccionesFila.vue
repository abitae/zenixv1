<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { Pencil, Trash2 } from '@lucide/vue';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';

withDefaults(defineProps<{ eliminar?: boolean }>(), { eliminar: true });

const emit = defineEmits<{ editar: []; eliminar: [] }>();
</script>

<template>
    <div
        class="inline-flex items-center gap-0.5 opacity-70 transition-opacity group-hover/fila:opacity-100"
    >
        <slot />
        <Tooltip v-if="puedeActual('editar')">
            <TooltipTrigger as-child>
                <button
                    type="button"
                    class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground"
                    aria-label="Editar"
                    @click="emit('editar')"
                >
                    <Pencil class="size-3.5" />
                </button>
            </TooltipTrigger>
            <TooltipContent>Editar</TooltipContent>
        </Tooltip>
        <Tooltip v-if="eliminar && puedeActual('eliminar')">
            <TooltipTrigger as-child>
                <button
                    type="button"
                    class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                    aria-label="Eliminar"
                    @click="emit('eliminar')"
                >
                    <Trash2 class="size-3.5" />
                </button>
            </TooltipTrigger>
            <TooltipContent>Eliminar</TooltipContent>
        </Tooltip>
    </div>
</template>
