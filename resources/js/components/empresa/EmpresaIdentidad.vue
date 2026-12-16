<script setup lang="ts">
import { ImageUp, X } from '@lucide/vue';
import { reactive } from 'vue';
import { Campo } from '@/components/maestros';
import { Input } from '@/components/ui/input';
import type { CampoImagen, FormEmpresa } from './tipos';

const props = defineProps<{
    form: FormEmpresa;
    urls: Record<CampoImagen, string | null>;
}>();

const imagenes: {
    campo: CampoImagen;
    titulo: string;
    ayuda: string;
    fondo: string;
}[] = [
    {
        campo: 'logo',
        titulo: 'Logotipo',
        ayuda: 'Comprobantes A4, reportes y cabecera. PNG/SVG horizontal.',
        fondo: 'h-24',
    },
    {
        campo: 'logo_ticket',
        titulo: 'Logo para ticket',
        ayuda: 'Monocromo para impresoras térmicas (80 mm).',
        fondo: 'h-20',
    },
    {
        campo: 'isotipo',
        titulo: 'Isotipo',
        ayuda: 'Ícono cuadrado para el menú y la pestaña.',
        fondo: 'h-20',
    },
];

const previas = reactive({ ...props.urls });

const elegir = (campo: CampoImagen, evento: Event) => {
    const archivo = (evento.target as HTMLInputElement).files?.[0] ?? null;
    props.form[campo] = archivo;
    props.form.quitar = props.form.quitar.filter((q) => q !== campo);
    if (archivo) {
        previas[campo] = URL.createObjectURL(archivo);
    }
};

const quitar = (campo: CampoImagen) => {
    props.form[campo] = null;
    previas[campo] = null;
    if (!props.form.quitar.includes(campo)) {
        props.form.quitar.push(campo);
    }
};

const tienePrevia = (campo: CampoImagen) => !!previas[campo];
const urlPrevia = (campo: CampoImagen) => previas[campo] ?? undefined;
const colorVista = () => props.form.color_primario || '#0E7490';
const nombreVista = () =>
    props.form.nombre_comercial || props.form.razon_social || 'Mi empresa';
const errorImagen = (campo: CampoImagen) => props.form.errors[campo];
</script>

<template>
    <section class="rounded-lg border bg-card shadow-xs">
        <header class="border-b px-4 py-2.5">
            <h2 class="text-sm font-semibold">Identidad visual</h2>
        </header>
        <div class="grid gap-4 p-4">
            <div v-for="img in imagenes" :key="img.campo" class="grid gap-1.5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-muted-foreground">{{
                        img.titulo
                    }}</span>
                    <button
                        v-if="tienePrevia(img.campo)"
                        type="button"
                        class="inline-flex items-center gap-1 text-[11px] text-muted-foreground hover:text-destructive"
                        @click="quitar(img.campo)"
                    >
                        <X class="size-3" /> Quitar
                    </button>
                </div>
                <label
                    class="group relative flex cursor-pointer items-center justify-center overflow-hidden rounded-md border border-dashed bg-[repeating-conic-gradient(var(--muted)_0%_25%,transparent_0%_50%)] bg-[length:16px_16px] transition-colors hover:border-primary"
                    :class="img.fondo"
                >
                    <img
                        v-if="tienePrevia(img.campo)"
                        :src="urlPrevia(img.campo)"
                        :alt="img.titulo"
                        class="max-h-full max-w-full object-contain p-2"
                    />
                    <span
                        v-else
                        class="flex flex-col items-center gap-1 text-xs text-muted-foreground"
                    >
                        <ImageUp class="size-5" /> Subir imagen
                    </span>
                    <input
                        type="file"
                        accept="image/png,image/jpeg,image/webp,image/svg+xml"
                        class="sr-only"
                        @change="elegir(img.campo, $event)"
                    />
                </label>
                <p
                    v-if="errorImagen(img.campo)"
                    class="text-xs text-destructive"
                >
                    {{ errorImagen(img.campo) }}
                </p>
                <p v-else class="text-[11px] text-muted-foreground">
                    {{ img.ayuda }} Máx. 2 MB.
                </p>
            </div>

            <Campo label="Color principal" :error="form.errors.color_primario">
                <div class="flex items-center gap-2">
                    <input
                        v-model="form.color_primario"
                        type="color"
                        class="h-8 w-10 shrink-0 cursor-pointer rounded-md border bg-transparent p-0.5"
                        aria-label="Elegir color"
                    />
                    <Input
                        v-model="form.color_primario"
                        maxlength="7"
                        class="font-mono uppercase"
                    />
                </div>
            </Campo>

            <div class="overflow-hidden rounded-md border">
                <div
                    class="flex items-center gap-2 px-3 py-2 text-white"
                    :style="{ backgroundColor: colorVista() }"
                >
                    <img
                        v-if="tienePrevia('isotipo')"
                        :src="urlPrevia('isotipo')"
                        alt=""
                        class="size-5 rounded bg-white/90 object-contain p-0.5"
                    />
                    <span class="truncate text-xs font-semibold">{{
                        nombreVista()
                    }}</span>
                </div>
                <p class="px-3 py-1.5 text-[11px] text-muted-foreground">
                    Vista previa del encabezado de documentos
                </p>
            </div>
        </div>
    </section>
</template>
