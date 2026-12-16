<script setup lang="ts">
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

const props = withDefaults(
    defineProps<{
        titulo: string;
        descripcion?: string;
        procesando?: boolean;
        ancho?: 'sm' | 'md' | 'lg' | 'xl' | '2xl';
        textoGuardar?: string;
        /** false: diálogo de solo consulta (sin botón de guardar). */
        conGuardar?: boolean;
    }>(),
    { ancho: 'md', textoGuardar: 'Guardar', conGuardar: true },
);

const abierto = defineModel<boolean>('abierto', { required: true });
const emit = defineEmits<{ guardar: [] }>();

const clasesAncho = computed(
    () =>
        ({
            sm: 'sm:max-w-sm',
            md: 'sm:max-w-lg',
            lg: 'sm:max-w-2xl',
            xl: 'sm:max-w-4xl',
            '2xl': 'sm:max-w-6xl',
        })[props.ancho],
);
</script>

<template>
    <Dialog v-model:open="abierto">
        <DialogContent
            :class="['gap-0 p-0', clasesAncho]"
            @interact-outside="(e) => procesando && e.preventDefault()"
        >
            <form
                class="compacto flex max-h-[90vh] flex-col"
                novalidate
                @submit.prevent="emit('guardar')"
            >
                <DialogHeader class="border-b px-5 py-3 text-left">
                    <DialogTitle class="text-base">{{ titulo }}</DialogTitle>
                    <DialogDescription v-if="descripcion" class="text-xs">{{
                        descripcion
                    }}</DialogDescription>
                </DialogHeader>

                <div class="min-h-0 flex-1 overflow-y-auto px-5 py-4">
                    <slot />
                </div>

                <DialogFooter
                    class="items-center border-t bg-muted/30 px-5 py-2.5 sm:justify-between"
                >
                    <p
                        v-if="conGuardar"
                        class="hidden text-[11px] text-muted-foreground sm:block"
                    >
                        <span class="text-destructive">*</span> Campos
                        obligatorios
                    </p>
                    <div class="flex gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="abierto = false"
                            >{{ conGuardar ? 'Cancelar' : 'Cerrar' }}</Button
                        >
                        <Button
                            v-if="conGuardar"
                            type="submit"
                            size="sm"
                            :disabled="procesando"
                        >
                            <Spinner v-if="procesando" />
                            {{ textoGuardar }}
                        </Button>
                    </div>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
