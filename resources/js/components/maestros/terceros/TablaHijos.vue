<script setup lang="ts" generic="F extends Record<string, unknown>">
import { Plus, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';

/**
 * Tabla editable de registros hijos (direcciones, contactos…).
 * Cada columna se dibuja con el slot "col-<key>" que recibe la fila y su índice.
 */
const props = defineProps<{
    titulo: string;
    columnas: { key: string; label: string; class?: string }[];
    nueva: () => F;
    errores: Record<string, string | undefined>;
    prefijo: string;
    vacio?: string;
}>();

const filas = defineModel<F[]>({ required: true });

defineSlots<{
    [key: `col-${string}`]: (props: {
        fila: F;
        i: number;
        invalido: (campo: string) => boolean;
    }) => unknown;
}>();

const invalido = (i: number) => (campo: string) =>
    !!props.errores[`${props.prefijo}.${i}.${campo}`];

const mensajes = computed(() =>
    Object.entries(props.errores)
        .filter(([clave, msg]) => clave.startsWith(`${props.prefijo}.`) && msg)
        .map(
            ([clave, msg]) => `Fila ${Number(clave.split('.')[1]) + 1}: ${msg}`,
        ),
);
function quitar(i: number) {
    const principal = filas.value[i].principal;
    filas.value.splice(i, 1);
    if (principal && filas.value.length)
        Object.assign(filas.value[0], { principal: true });
}
</script>

<template>
    <div class="grid gap-2">
        <div class="flex items-center justify-between">
            <p
                class="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
            >
                {{ titulo }} ({{ filas.length }})
            </p>
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="h-7 text-xs"
                @click="filas.push(nueva())"
                ><Plus /> Agregar</Button
            >
        </div>
        <div v-if="filas.length" class="overflow-x-auto rounded-md border">
            <table class="w-full min-w-[640px] text-sm">
                <thead
                    class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                >
                    <tr>
                        <th
                            v-for="c in columnas"
                            :key="c.key"
                            class="px-2 py-1.5 text-left"
                            :class="c.class"
                        >
                            {{ c.label }}
                        </th>
                        <th class="w-9" />
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="(fila, i) in filas"
                        :key="i"
                        class="border-t align-top"
                    >
                        <td
                            v-for="c in columnas"
                            :key="c.key"
                            class="p-1.5"
                            :class="c.class"
                        >
                            <slot
                                :name="`col-${c.key}`"
                                :fila="fila"
                                :i="i"
                                :invalido="invalido(i)"
                            />
                        </td>
                        <td class="p-1.5 text-center">
                            <button
                                type="button"
                                class="inline-flex size-8 items-center justify-center rounded-md text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                aria-label="Quitar fila"
                                @click="quitar(i)"
                            >
                                <Trash2 class="size-3.5" />
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p
            v-else
            class="rounded-md border border-dashed px-3 py-3 text-center text-xs text-muted-foreground"
        >
            {{ vacio ?? 'Sin registros.' }}
        </p>
        <ul v-if="mensajes.length" class="grid gap-0.5">
            <li v-for="m in mensajes" :key="m" class="text-xs text-destructive">
                {{ m }}
            </li>
        </ul>
    </div>
</template>
