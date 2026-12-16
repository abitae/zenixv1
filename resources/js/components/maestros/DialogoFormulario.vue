<script setup lang="ts">
import { computed, watch, useTemplateRef } from 'vue';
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
        cambios?: boolean;
        errores?: Record<string, unknown>;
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
const visible = computed({
    get: () => abierto.value,
    set: (valor: boolean) => {
        if (
            !valor &&
            (props.procesando ||
                (props.cambios &&
                    !window.confirm('¿Descartar los cambios sin guardar?')))
        )
            return;
        abierto.value = valor;
    },
});
const formulario = useTemplateRef<HTMLFormElement>('formulario');
const mensajes = computed(() => [
    ...new Set(
        Object.values(props.errores ?? {})
            .flat()
            .filter(Boolean),
    ),
]);
watch(
    () => props.errores,
    () => {
        if (!mensajes.value.length) return;
        const f = formulario.value;
        const destino =
            f?.querySelector<HTMLElement>(
                '[aria-invalid=true]:enabled,[data-error-campo] :is(input,textarea,select,button):enabled',
            ) ?? f?.querySelector<HTMLElement>('[role=alert]');
        destino?.focus();
        destino?.scrollIntoView({ block: 'center' });
    },
    { deep: true, flush: 'post' },
);
function guardar() {
    if (props.conGuardar && !props.procesando) emit('guardar');
}
</script>

<template>
    <Dialog v-model:open="visible">
        <DialogContent
            :class="['gap-0 p-0', clasesAncho]"
            @interact-outside="(e) => procesando && e.preventDefault()"
        >
            <form
                ref="formulario"
                @keydown.ctrl.enter.capture.prevent.stop="guardar"
                class="compacto flex max-h-[90vh] flex-col"
                novalidate
                @submit.prevent="guardar"
            >
                <DialogHeader class="border-b px-5 py-3 text-left">
                    <DialogTitle class="text-base">{{ titulo }}</DialogTitle>
                    <DialogDescription v-if="descripcion" class="text-xs">{{
                        descripcion
                    }}</DialogDescription>
                </DialogHeader>

                <div class="min-h-0 flex-1 overflow-y-auto px-5 py-4">
                    <ul
                        v-if="mensajes.length"
                        role="alert"
                        tabindex="-1"
                        class="mb-3 rounded-md border border-destructive/40 p-2 text-xs text-destructive"
                    >
                        <li v-for="mensaje in mensajes" :key="String(mensaje)">
                            {{ mensaje }}
                        </li>
                    </ul>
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
                        obligatorios · Ctrl+Enter para guardar
                    </p>
                    <div class="flex gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="procesando"
                            @click="visible = false"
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
