<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import ComprobanteCompraController from '@/actions/App/Http/Controllers/Compras/ComprobanteCompraController';
import { Input } from '@/components/ui/input';
import { fecha } from '@/lib/formato';

export type LoteExistente = {
    id: number;
    numero_lote: string;
    fecha_vencimiento: string;
};

/** Lotes por producto, compartidos entre todas las líneas del formulario. */
const cache = new Map<number, Promise<LoteExistente[]>>();

function lotesDe(productoId: number): Promise<LoteExistente[]> {
    if (!cache.has(productoId)) {
        const url = ComprobanteCompraController.lotes.url({
            query: { producto_id: productoId },
        });
        cache.set(
            productoId,
            fetch(url, { headers: { Accept: 'application/json' } })
                .then((r) => (r.ok ? r.json() : []))
                .catch(() => {
                    cache.delete(productoId);

                    return [];
                }),
        );
    }

    return cache.get(productoId)!;
}

const props = defineProps<{
    productoId: number;
    invalido?: boolean;
}>();

const modelo = defineModel<string>({ required: true });
/** Lote ya registrado que coincide con lo escrito (o null si es un lote nuevo). */
const emit = defineEmits<{ existente: [lote: LoteExistente | null] }>();

const id = useId();
const lotes = ref<LoteExistente[]>([]);

const cargar = async () => {
    lotes.value = await lotesDe(props.productoId);
    comprobar();
};

const coincidencia = computed(
    () =>
        lotes.value.find(
            (l) => l.numero_lote === modelo.value.trim().toUpperCase(),
        ) ?? null,
);

const comprobar = () => emit('existente', coincidencia.value);

watch(coincidencia, comprobar);
// Si la línea ya trae un lote (p. ej. al dividir), se valida contra los existentes
if (modelo.value) {
    void cargar();
}
</script>

<template>
    <Input
        v-model="modelo"
        maxlength="50"
        class="uppercase"
        autocomplete="off"
        :list="id"
        :aria-invalid="invalido"
        @focus="cargar"
    />
    <datalist :id="id">
        <option
            v-for="l in lotes"
            :key="l.id"
            :value="l.numero_lote"
            :label="`Vence ${fecha(l.fecha_vencimiento)}`"
        />
    </datalist>
</template>
