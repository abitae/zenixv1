<script setup lang="ts">
import { CircleHelp, TriangleAlert } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';

/** Diálogo de confirmación genérico para acciones de negocio (enviar, anular, reabrir…). */
withDefaults(
    defineProps<{
        titulo: string;
        textoConfirmar?: string;
        destructivo?: boolean;
        procesando?: boolean;
    }>(),
    { textoConfirmar: 'Confirmar', destructivo: false },
);

const abierto = defineModel<boolean>('abierto', { required: true });
const emit = defineEmits<{ confirmar: [] }>();
</script>

<template>
    <Dialog v-model:open="abierto">
        <DialogContent class="gap-4 sm:max-w-md" :show-close-button="false">
            <DialogHeader class="flex-row items-start gap-3 text-left">
                <div
                    class="flex size-9 shrink-0 items-center justify-center rounded-full"
                    :class="
                        destructivo
                            ? 'bg-destructive/10 text-destructive'
                            : 'bg-primary/10 text-primary'
                    "
                >
                    <TriangleAlert v-if="destructivo" class="size-4" />
                    <CircleHelp v-else class="size-4" />
                </div>
                <div class="grid gap-1">
                    <DialogTitle class="text-base">{{ titulo }}</DialogTitle>
                    <DialogDescription class="text-sm"
                        ><slot
                    /></DialogDescription>
                </div>
            </DialogHeader>
            <!-- Campos adicionales (p. ej. motivo de anulación) -->
            <div v-if="$slots.extra" class="pl-12">
                <slot name="extra" />
            </div>
            <DialogFooter>
                <Button variant="outline" size="sm" @click="abierto = false"
                    >Cancelar</Button
                >
                <Button
                    :variant="destructivo ? 'destructive' : 'default'"
                    size="sm"
                    :disabled="procesando"
                    @click="emit('confirmar')"
                >
                    <Spinner v-if="procesando" />
                    {{ textoConfirmar }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
