<script setup lang="ts">
import { Loader2, Search } from '@lucide/vue';
import { onClickOutside } from '@vueuse/core';
import { nextTick, ref, useId, useTemplateRef, watch } from 'vue';
import RequerimientoController from '@/actions/App/Http/Controllers/Compras/RequerimientoController';
import { Input } from '@/components/ui/input';
import { cant } from '@/lib/formato';
import type { ProductoOpcion } from './requerimientos';

const props = defineProps<{
    almacenId: number | null;
    /** Ids ya agregados (se muestran deshabilitados). */
    agregados: number[];
    placeholder?: string;
    /** Arma la URL de búsqueda (por defecto, la de Compras). Debe devolver una lista de productos. */
    url?: (q: string, almacenId: number | null) => string;
}>();

const emit = defineEmits<{ elegir: [producto: ProductoOpcion] }>();

const lista = useId();
const texto = ref('');
const resultados = ref<ProductoOpcion[]>([]);
const abierto = ref(false);
const cargando = ref(false);
const activo = ref(0);
const contenedor = useTemplateRef('contenedor');

onClickOutside(contenedor, () => (abierto.value = false));

const error = ref(false);
watch([texto, () => props.almacenId], ([valor, almacen], _, limpiar) => {
    const q = valor.trim();
    resultados.value = [];
    error.value = false;
    cargando.value = q.length >= 2;
    abierto.value = cargando.value;
    if (!cargando.value) return;
    const solicitud = new AbortController();
    const timer = setTimeout(async () => {
        try {
            const url = props.url
                ? props.url(q, almacen)
                : RequerimientoController.productos.url({
                      query: { q, almacen_id: almacen ?? undefined },
                  });
            const respuesta = await fetch(url, {
                signal: solicitud.signal,
                headers: { Accept: 'application/json' },
            });
            if (!respuesta.ok) throw new Error();
            const datos = await respuesta.json();
            if (solicitud.signal.aborted) return;
            resultados.value = datos;
            activo.value = Math.max(
                0,
                resultados.value.findIndex(
                    (p) => !props.agregados.includes(p.id),
                ),
            );
        } catch {
            if (!solicitud.signal.aborted) error.value = true;
        } finally {
            if (!solicitud.signal.aborted) cargando.value = false;
        }
    }, 250);
    limpiar(() => {
        clearTimeout(timer);
        solicitud.abort();
    });
});

const elegir = (p: ProductoOpcion | undefined) => {
    if (!p || props.agregados.includes(p.id)) {
        return;
    }
    emit('elegir', p);
    nextTick(() => contenedor.value?.querySelector('input')?.focus());
    texto.value = '';
    resultados.value = [];
    abierto.value = false;
};

const mover = (paso: number) => {
    if (!resultados.value.length) {
        return;
    }
    abierto.value = true;
    activo.value =
        (activo.value + paso + resultados.value.length) %
        resultados.value.length;
    nextTick(() =>
        document
            .getElementById(lista + '-' + activo.value)
            ?.scrollIntoView({ block: 'nearest' }),
    );
};
</script>

<template>
    <div ref="contenedor" class="relative w-full">
        <Search
            class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
        />
        <Input
            data-buscar-producto
            aria-label="Buscar producto"
            v-model="texto"
            :placeholder="
                placeholder ??
                'Buscar producto por código, nombre o principio activo para agregarlo…'
            "
            class="pr-8 pl-8"
            role="combobox"
            :aria-controls="lista"
            :aria-activedescendant="
                abierto && resultados.length ? lista + '-' + activo : undefined
            "
            :aria-expanded="abierto"
            autocomplete="off"
            @focus="abierto = resultados.length > 0"
            @keydown.down.prevent="mover(1)"
            @keydown.up.prevent="mover(-1)"
            @keydown.enter.prevent="abierto && elegir(resultados[activo])"
            @keydown.esc="abierto = false"
        />
        <Loader2
            v-if="cargando"
            class="absolute top-1/2 right-2.5 size-3.5 -translate-y-1/2 animate-spin text-muted-foreground"
        />

        <div
            v-if="abierto && texto.trim().length >= 2 && !cargando"
            class="absolute inset-x-0 top-full z-30 mt-1 max-h-80 overflow-y-auto rounded-md border bg-popover p-1 shadow-lg"
            role="listbox"
            :id="lista"
        >
            <p
                v-if="!resultados.length"
                class="px-3 py-4 text-center text-xs text-muted-foreground"
            >
                {{
                    error
                        ? 'No se pudo consultar. Modifique la búsqueda para reintentar.'
                        : 'No se encontraron productos activos.'
                }}
            </p>
            <button
                v-for="(p, i) in resultados"
                :key="p.id"
                type="button"
                role="option"
                :id="lista + '-' + i"
                :aria-selected="i === activo"
                :disabled="agregados.includes(p.id)"
                class="flex w-full items-center gap-3 rounded-sm px-2 py-1.5 text-left text-sm disabled:cursor-not-allowed disabled:opacity-50"
                :class="i === activo ? 'bg-accent' : 'hover:bg-accent/60'"
                @mouseenter="activo = i"
                @click="elegir(p)"
            >
                <span
                    class="w-16 shrink-0 font-mono text-xs text-muted-foreground"
                    >{{ p.codigo }}</span
                >
                <span class="min-w-0 flex-1">
                    <span class="block truncate font-medium">{{
                        p.nombre
                    }}</span>
                    <span class="block truncate text-xs text-muted-foreground"
                        >{{ p.laboratorio ?? 'Sin laboratorio' }} ·
                        {{
                            p.presentaciones.map((x) => x.nombre).join(', ')
                        }}</span
                    >
                </span>
                <span class="shrink-0 text-right text-xs">
                    <span
                        class="block tabular-nums"
                        :class="{
                            'font-medium text-amber-600 dark:text-amber-400':
                                (p.stock_almacen ?? 0) < (p.stock_minimo ?? 0),
                        }"
                        >{{ cant(p.stock_almacen ?? 0) }}</span
                    >
                    <span class="block text-[10px] text-muted-foreground">{{
                        agregados.includes(p.id) ? 'Agregado' : 'en stock'
                    }}</span>
                </span>
            </button>
        </div>
    </div>
</template>
