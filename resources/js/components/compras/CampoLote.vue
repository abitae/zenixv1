<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useId, watch } from 'vue';
import ComprobanteCompraController from '@/actions/App/Http/Controllers/Compras/ComprobanteCompraController';
import { Input } from '@/components/ui/input';
import { fecha } from '@/lib/formato';

export type LoteExistente = {
    id: number;
    numero_lote: string;
    fecha_vencimiento: string;
};

/** La caché de esta línea se renueva al cambiar de producto o fallar la consulta. */
const cache = new Map<number, Promise<LoteExistente[]>>();

function lotesDe(productoId: number): Promise<LoteExistente[]> {
    if (!cache.has(productoId)) {
        const url = ComprobanteCompraController.lotes.url({
            query: { producto_id: productoId },
        });
        cache.set(
            productoId,
            fetch(url, { headers: { Accept: 'application/json' } }).then(
                (r) => {
                    if (!r.ok) throw new Error();
                    return r.json();
                },
            ),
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

const fallo = ref(false);
let version = 0;
onBeforeUnmount(() => {
    version++;
});
const cargar = async () => {
    const solicitud = ++version;
    const producto = props.productoId;
    fallo.value = false;
    try {
        const datos = await lotesDe(producto);
        if (solicitud !== version) return;
        lotes.value = datos;
        comprobar();
    } catch {
        cache.delete(producto);
        if (solicitud === version) fallo.value = true;
    }
};

const coincidencia = computed(
    () =>
        lotes.value.find(
            (l) => l.numero_lote === modelo.value.trim().toUpperCase(),
        ) ?? null,
);

const comprobar = () => emit('existente', coincidencia.value);

watch(coincidencia, comprobar);
watch(
    () => props.productoId,
    () => {
        version++;
        cache.clear();
        lotes.value = [];
        fallo.value = false;
        if (modelo.value) void cargar();
    },
);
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
    <button
        v-if="fallo"
        type="button"
        class="text-xs text-destructive underline"
        @click="cargar"
    >
        No se pudo verificar el lote. Reintentar
    </button>
    <datalist :id="id">
        <option
            v-for="l in lotes"
            :key="l.id"
            :value="l.numero_lote"
            :label="`Vence ${fecha(l.fecha_vencimiento)}`"
        />
    </datalist>
</template>
