<script setup lang="ts">
import { TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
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

const props = defineProps<{
    /** Nombre del registro a eliminar; null cierra el diálogo. */
    nombre: string | null | undefined;
    procesando?: boolean;
}>();

const emit = defineEmits<{ confirmar: []; cancelar: [] }>();

const abierto = computed({
    get: () => props.nombre !== null && props.nombre !== undefined,
    set: (v) => {
        if (!v) {
            emit('cancelar');
        }
    },
});
</script>

<template>
    <Dialog v-model:open="abierto">
        <DialogContent class="gap-4 sm:max-w-md" :show-close-button="false">
            <DialogHeader class="flex-row items-start gap-3 text-left">
                <div
                    class="flex size-9 shrink-0 items-center justify-center rounded-full bg-destructive/10 text-destructive"
                >
                    <TriangleAlert class="size-4" />
                </div>
                <div class="grid gap-1">
                    <DialogTitle class="text-base"
                        >¿Eliminar registro?</DialogTitle
                    >
                    <DialogDescription class="text-sm">
                        Se eliminará
                        <strong class="font-medium text-foreground">{{
                            nombre
                        }}</strong
                        >. Esta acción no se puede deshacer. Si tiene
                        movimientos asociados, el sistema no permitirá
                        eliminarlo; en ese caso puedes desactivarlo.
                    </DialogDescription>
                </div>
            </DialogHeader>
            <DialogFooter>
                <Button variant="outline" size="sm" @click="emit('cancelar')"
                    >Cancelar</Button
                >
                <Button
                    variant="destructive"
                    size="sm"
                    :disabled="procesando"
                    @click="emit('confirmar')"
                >
                    <Spinner v-if="procesando" />
                    Eliminar
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
