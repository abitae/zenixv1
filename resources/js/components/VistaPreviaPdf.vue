<script setup lang="ts">
import { Download, ExternalLink, Printer } from '@lucide/vue';
import { ref, useTemplateRef, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';

/**
 * Modal con la vista previa de un PDF generado en el servidor.
 * `url` debe devolver el PDF "inline"; con ?descargar=1 se descarga.
 */
const props = defineProps<{
    titulo: string;
    descripcion?: string;
    url: string | null;
}>();

const abierto = defineModel<boolean>('abierto', { required: true });

const marco = useTemplateRef('marco');
const cargando = ref(true);

watch(
    () => [abierto.value, props.url],
    () => (cargando.value = true),
);

const conParametro = (url: string, parametro: string) =>
    `${url}${url.includes('?') ? '&' : '?'}${parametro}`;

const imprimir = () => {
    const ventana = marco.value?.contentWindow;
    if (ventana) {
        ventana.focus();
        ventana.print();
    }
};
</script>

<template>
    <Dialog v-model:open="abierto">
        <DialogContent
            class="flex h-[92vh] max-w-[calc(100%-2rem)] flex-col gap-0 p-0 sm:max-w-5xl"
        >
            <DialogHeader
                class="flex-row items-center justify-between gap-3 border-b py-2.5 pr-12 pl-5 text-left"
            >
                <div class="min-w-0">
                    <DialogTitle class="truncate text-base">{{
                        titulo
                    }}</DialogTitle>
                    <DialogDescription class="text-xs">{{
                        descripcion ?? 'Vista previa del documento'
                    }}</DialogDescription>
                </div>
                <div v-if="url" class="flex shrink-0 gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="cargando"
                        @click="imprimir"
                    >
                        <Printer /> Imprimir
                    </Button>
                    <Button variant="outline" size="sm" as-child>
                        <a :href="conParametro(url, 'descargar=1')">
                            <Download /> Descargar
                        </a>
                    </Button>
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        as-child
                        title="Abrir en otra pestaña"
                    >
                        <a :href="url" target="_blank" rel="noopener">
                            <ExternalLink />
                            <span class="sr-only">Abrir en otra pestaña</span>
                        </a>
                    </Button>
                </div>
            </DialogHeader>

            <div class="relative min-h-0 flex-1 bg-muted/40">
                <div
                    v-if="cargando"
                    class="absolute inset-0 flex items-center justify-center gap-2 text-sm text-muted-foreground"
                >
                    <Spinner /> Generando PDF…
                </div>
                <iframe
                    v-if="url && abierto"
                    ref="marco"
                    :src="url"
                    :title="titulo"
                    class="size-full rounded-b-lg border-0"
                    @load="cargando = false"
                />
            </div>
        </DialogContent>
    </Dialog>
</template>
