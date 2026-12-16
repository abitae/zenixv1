<script setup lang="ts">
import { computed } from 'vue';
import { CampoSelect } from '@/components/maestros';
import { Spinner } from '@/components/ui/spinner';
import { cant, fecha } from '@/lib/formato';
import { ESTADOS_LOTE } from './inventario';
import type { LoteOpcion } from './inventario';

/**
 * Elige un lote entre los del producto; oculta los que ya están elegidos en otras líneas.
 * `medida` indica qué cantidad mostrar: lo disponible (transferencias) o el stock (ajustes).
 */
const props = withDefaults(
    defineProps<{
        lotes: LoteOpcion[];
        /** Lotes elegidos en otras líneas del formulario. */
        ocupados: Set<number | null>;
        medida?: 'disponible' | 'cantidad';
        cargando?: boolean;
        invalido?: boolean;
        sinLotes?: string;
    }>(),
    {
        medida: 'cantidad',
        sinLotes: 'Sin stock en este almacén',
    },
);

const modelo = defineModel<number | null>({ required: true });

const opciones = computed(() =>
    props.lotes
        .filter(
            (x) => x.lote_id === modelo.value || !props.ocupados.has(x.lote_id),
        )
        .map((x) => ({
            value: x.lote_id,
            label: `${x.numero_lote} · vence ${fecha(x.fecha_vencimiento)} · ${cant(x[props.medida] ?? 0)} ${props.medida === 'disponible' ? 'disp.' : 'en stock'}${x.estado !== 'LIBERADO' ? ` · ${ESTADOS_LOTE[x.estado]?.label ?? x.estado}` : ''}`,
        })),
);

/** Cantidad de lotes que todavía se pueden elegir (incluido el actual). */
defineExpose({ libres: computed(() => opciones.value.length) });
</script>

<template>
    <div
        v-if="cargando"
        class="flex h-8 items-center gap-2 text-xs text-muted-foreground"
    >
        <Spinner /> Cargando lotes…
    </div>
    <template v-else>
        <CampoSelect
            v-model="modelo"
            :opciones="opciones"
            vacio="— Seleccione el lote —"
            :invalido="invalido"
        />
        <p
            v-if="!lotes.length"
            class="mt-0.5 text-[11px] text-amber-600 dark:text-amber-400"
        >
            {{ sinLotes }}
        </p>
    </template>
</template>
