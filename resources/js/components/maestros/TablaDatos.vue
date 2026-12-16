<script setup lang="ts" generic="T extends { id: number }">
import { ArrowDown, ArrowUp, ArrowUpDown, Inbox } from '@lucide/vue';
import { getCurrentInstance } from 'vue';
import type { Columna } from '@/types/maestros';

const props = withDefaults(
    defineProps<{
        columnas: Columna[];
        filas: T[];
        sort?: string;
        dir?: 'asc' | 'desc';
        vacio?: string;
        /** Muestra la columna de acciones (slot "acciones"). */
        conAcciones?: boolean;
        filaClase?: (fila: T) => string | undefined;
    }>(),
    { vacio: 'No se encontraron registros.', conAcciones: true },
);

const emit = defineEmits<{
    ordenar: [columna: string];
    fila: [fila: T];
}>();

defineSlots<
    {
        [key: `cell-${string}`]: (props: {
            fila: T;
            valor: unknown;
        }) => unknown;
    } & {
        acciones?: (props: { fila: T }) => unknown;
        vacio?: () => unknown;
        /** Filas de totales al pie (dentro de <tfoot>). */
        pie?: () => unknown;
    }
>();

const claveOrden = (c: Columna) =>
    typeof c.sortable === 'string' ? c.sortable : c.key;

const alinear = (c: Columna) =>
    c.align === 'right'
        ? 'text-right'
        : c.align === 'center'
          ? 'text-center'
          : 'text-left';

const valor = (fila: T, key: string): unknown =>
    key
        .split('.')
        .reduce<unknown>(
            (obj, k) => (obj as Record<string, unknown> | null)?.[k],
            fila,
        );

const ordenar = (c: Columna) => {
    if (c.sortable) {
        emit('ordenar', claveOrden(c));
    }
};

// Las filas se abren con un clic (o Enter) solo si el padre escucha el evento "fila"
const clicable = !!getCurrentInstance()?.vnode.props?.onFila;

/** Ignora los clics que nacen en controles propios de la fila (botones, enlaces, interruptores…). */
const INTERACTIVOS =
    'a, button, input, select, textarea, label, [role="switch"], [role="checkbox"], [role="combobox"]';
const alHacerClic = (e: MouseEvent, fila: T) => {
    if (
        !clicable ||
        (e.target as HTMLElement).closest(INTERACTIVOS) ||
        window.getSelection()?.toString()
    ) {
        return;
    }
    emit('fila', fila);
};
const alPresionarEnter = (e: KeyboardEvent, fila: T) => {
    if (clicable && e.target === e.currentTarget) {
        emit('fila', fila);
    }
};

void props;
</script>

<template>
    <div class="relative w-full overflow-x-auto">
        <table class="w-full caption-bottom text-sm">
            <thead class="sticky top-0 z-10 bg-muted/60 backdrop-blur">
                <tr class="border-b">
                    <th
                        v-for="c in columnas"
                        :key="c.key"
                        scope="col"
                        class="h-8 px-3 text-[11px] font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase"
                        :class="[alinear(c), c.class]"
                        :aria-sort="
                            c.sortable && sort === claveOrden(c)
                                ? dir === 'asc'
                                    ? 'ascending'
                                    : 'descending'
                                : undefined
                        "
                    >
                        <button
                            v-if="c.sortable"
                            type="button"
                            class="group inline-flex items-center gap-1 uppercase hover:text-foreground"
                            :class="{
                                'flex-row-reverse': c.align === 'right',
                                'text-foreground': sort === claveOrden(c),
                            }"
                            @click="ordenar(c)"
                        >
                            {{ c.label }}
                            <ArrowUp
                                v-if="sort === claveOrden(c) && dir === 'asc'"
                                class="size-3"
                            />
                            <ArrowDown
                                v-else-if="sort === claveOrden(c)"
                                class="size-3"
                            />
                            <ArrowUpDown
                                v-else
                                class="size-3 opacity-0 transition-opacity group-hover:opacity-60"
                            />
                        </button>
                        <template v-else>{{ c.label }}</template>
                    </th>
                    <th v-if="conAcciones" scope="col" class="h-8 w-px px-2">
                        <span class="sr-only">Acciones</span>
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="fila in filas"
                    :key="fila.id"
                    class="group/fila border-b transition-colors last:border-0 hover:bg-muted/40"
                    :class="[
                        filaClase?.(fila),
                        {
                            'cursor-pointer outline-none focus-visible:bg-muted/60':
                                clicable,
                        },
                    ]"
                    :tabindex="clicable ? 0 : undefined"
                    @click="alHacerClic($event, fila)"
                    @keydown.enter="alPresionarEnter($event, fila)"
                >
                    <td
                        v-for="c in columnas"
                        :key="c.key"
                        class="h-9 px-3 py-1.5 align-middle"
                        :class="[
                            alinear(c),
                            c.class,
                            { 'tabular-nums': c.align === 'right' },
                        ]"
                    >
                        <slot
                            :name="`cell-${c.key}`"
                            :fila="fila"
                            :valor="valor(fila, c.key)"
                        >
                            {{ valor(fila, c.key) ?? '—' }}
                        </slot>
                    </td>
                    <td
                        v-if="conAcciones"
                        class="h-9 px-2 py-1 text-right whitespace-nowrap"
                    >
                        <slot name="acciones" :fila="fila" />
                    </td>
                </tr>
                <tr v-if="!filas.length">
                    <td
                        :colspan="columnas.length + (conAcciones ? 1 : 0)"
                        class="px-3 py-12 text-center"
                    >
                        <slot name="vacio">
                            <div
                                class="flex flex-col items-center gap-2 text-muted-foreground"
                            >
                                <Inbox class="size-8 stroke-1" />
                                <p class="text-sm">{{ vacio }}</p>
                            </div>
                        </slot>
                    </td>
                </tr>
            </tbody>
            <tfoot
                v-if="$slots.pie && filas.length"
                class="border-t bg-muted/30 text-sm"
            >
                <slot name="pie" />
            </tfoot>
        </table>
    </div>
</template>
