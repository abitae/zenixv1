<script setup lang="ts" generic="V extends string | number | null">
import { Check, ChevronDown, Search } from '@lucide/vue';
import {
    PopoverContent,
    PopoverPortal,
    PopoverRoot,
    PopoverTrigger,
} from 'reka-ui';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

type Opcion = { value: V | string | number | null; label: string };

defineOptions({ inheritAttrs: false });

/** A partir de esta cantidad de opciones el select muestra un buscador. */
const UMBRAL_BUSQUEDA = 8;

const props = defineProps<{
    opciones: Opcion[];
    /** Texto de la opción vacía (valor null). Si no se indica, no hay opción vacía. */
    vacio?: string;
    class?: HTMLAttributes['class'];
    invalido?: boolean;
    /** Fuerza (true) o desactiva (false) el buscador; por defecto según la cantidad de opciones. */
    buscable?: boolean;
}>();

const modelo = defineModel<V | string | number | null>();

const conBusqueda = computed(
    () => props.buscable ?? props.opciones.length > UMBRAL_BUSQUEDA,
);

const clasesCampo =
    'h-8 w-full min-w-0 appearance-none truncate rounded-md border border-input bg-transparent py-1 pr-7 pl-2.5 text-sm shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive dark:bg-input/30';

const vacioSeleccionado = computed(
    () => modelo.value === null || modelo.value === '',
);

/* ---------- Variante con búsqueda ---------- */

/** Iguala valores aunque uno llegue como texto y el otro como número (p. ej. filtros guardados). */
const igual = (a: unknown, b: unknown) =>
    a === b ||
    (a !== null && b !== null && a !== undefined && b !== undefined
        ? String(a) === String(b)
        : false);

const todas = computed<Opcion[]>(() => [
    ...(props.vacio !== undefined ? [{ value: null, label: props.vacio }] : []),
    ...props.opciones,
]);

const seleccionada = computed(() =>
    todas.value.find((o) => igual(o.value, modelo.value ?? null)),
);

/** Sin tildes ni mayúsculas, para buscar "almacen" y encontrar "Almacén". */
const normalizar = (t: string) =>
    t.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

const abierto = ref(false);
const texto = ref('');
const activo = ref(0);
const buscador = useTemplateRef<HTMLInputElement>('buscador');
const lista = useTemplateRef<HTMLUListElement>('lista');

const filtradas = computed(() => {
    const palabras = normalizar(texto.value.trim())
        .split(/\s+/)
        .filter(Boolean);
    if (!palabras.length) {
        return todas.value;
    }

    return todas.value.filter((o) => {
        const etiqueta = normalizar(o.label);

        return palabras.every((p) => etiqueta.includes(p));
    });
});

const desplazarAlActivo = () =>
    nextTick(() =>
        lista.value
            ?.querySelector<HTMLElement>(`[data-indice="${activo.value}"]`)
            ?.scrollIntoView({ block: 'nearest' }),
    );

watch(abierto, (v) => {
    if (v) {
        texto.value = '';
        activo.value = Math.max(
            0,
            todas.value.findIndex((o) => igual(o.value, modelo.value ?? null)),
        );
        void desplazarAlActivo();
    }
});
watch(texto, () => (activo.value = 0));

const elegir = (o: Opcion | undefined) => {
    if (!o) {
        return;
    }
    modelo.value = o.value;
    abierto.value = false;
};

const mover = (paso: number) => {
    const total = filtradas.value.length;
    if (!total) {
        return;
    }
    activo.value = (activo.value + paso + total) % total;
    void desplazarAlActivo();
};

const alAbrir = (e: Event) => {
    e.preventDefault();
    buscador.value?.focus();
};
</script>

<template>
    <div :class="cn('relative', props.class)">
        <!-- Pocas opciones: select nativo -->
        <template v-if="!conBusqueda">
            <select
                v-model="modelo"
                v-bind="$attrs"
                :aria-invalid="invalido || undefined"
                :class="[
                    clasesCampo,
                    { 'text-muted-foreground': vacioSeleccionado },
                ]"
            >
                <option v-if="vacio !== undefined" :value="null">
                    {{ vacio }}
                </option>
                <option
                    v-for="opcion in opciones"
                    :key="String(opcion.value)"
                    :value="opcion.value"
                    class="text-foreground"
                >
                    {{ opcion.label }}
                </option>
            </select>
        </template>

        <!-- Muchas opciones: lista desplegable con buscador -->
        <PopoverRoot v-else v-model:open="abierto">
            <PopoverTrigger as-child>
                <button
                    type="button"
                    v-bind="$attrs"
                    role="combobox"
                    :aria-expanded="abierto"
                    :aria-invalid="invalido || undefined"
                    :class="[
                        clasesCampo,
                        'text-left',
                        {
                            'text-muted-foreground':
                                !seleccionada || vacioSeleccionado,
                        },
                    ]"
                    :title="seleccionada?.label"
                >
                    {{ seleccionada?.label ?? vacio ?? '— Seleccione —' }}
                </button>
            </PopoverTrigger>
            <PopoverPortal>
                <PopoverContent
                    align="start"
                    :side-offset="4"
                    :collision-padding="8"
                    class="z-50 w-(--reka-popover-trigger-width) min-w-64 overflow-hidden rounded-md border bg-popover text-popover-foreground shadow-md data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0"
                    @open-auto-focus="alAbrir"
                >
                    <div class="relative border-b">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                        />
                        <input
                            ref="buscador"
                            v-model="texto"
                            type="text"
                            placeholder="Buscar…"
                            autocomplete="off"
                            aria-label="Buscar opción"
                            class="h-8 w-full bg-transparent pr-2.5 pl-8 text-sm outline-none placeholder:text-muted-foreground"
                            @keydown.down.prevent="mover(1)"
                            @keydown.up.prevent="mover(-1)"
                            @keydown.enter.prevent="elegir(filtradas[activo])"
                        />
                    </div>
                    <ul
                        ref="lista"
                        role="listbox"
                        class="max-h-64 overflow-y-auto p-1"
                    >
                        <li
                            v-for="(o, i) in filtradas"
                            :key="String(o.value)"
                            role="option"
                            :data-indice="i"
                            :aria-selected="igual(o.value, modelo ?? null)"
                            class="flex cursor-pointer items-center gap-2 rounded-sm px-2 py-1.5 text-sm select-none"
                            :class="[
                                i === activo
                                    ? 'bg-accent text-accent-foreground'
                                    : '',
                                o.value === null ? 'text-muted-foreground' : '',
                            ]"
                            @mousemove="activo = i"
                            @click="elegir(o)"
                        >
                            <span class="flex-1">{{ o.label }}</span>
                            <Check
                                v-if="igual(o.value, modelo ?? null)"
                                class="size-3.5 shrink-0"
                            />
                        </li>
                        <li
                            v-if="!filtradas.length"
                            class="px-2 py-4 text-center text-xs text-muted-foreground"
                        >
                            Sin resultados
                        </li>
                    </ul>
                </PopoverContent>
            </PopoverPortal>
        </PopoverRoot>

        <ChevronDown
            class="pointer-events-none absolute top-1/2 right-2 size-3.5 -translate-y-1/2 text-muted-foreground"
        />
    </div>
</template>
