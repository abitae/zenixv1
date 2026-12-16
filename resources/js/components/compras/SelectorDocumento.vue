<script setup lang="ts">
import { onClickOutside } from '@vueuse/core';
import { computed, nextTick, ref, useId, useTemplateRef, watch } from 'vue';
import { fecha } from '@/lib/formato';
import type { ClienteVenta } from '@/components/ventas/ventas';
import type { ProveedorOpcion } from './requerimientos';

type Orden = {
    id: number;
    numero: string;
    fecha: string;
    fecha_entrega: string | null;
    proveedor?: { razon_social: string };
    cliente?: { razon_social: string };
};
type Opcion = Orden | ProveedorOpcion | ClienteVenta;
const props = defineProps<{
    url: string;
    actual: string;
    vacio: string;
    disabled?: boolean;
    etiqueta: string;
    /** Las filas sin número son clientes: se emite `cliente` en lugar de `proveedor`. */
    clientes?: boolean;
}>();
const emit = defineEmits<{
    orden: [id: number | null];
    proveedor: [valor: ProveedorOpcion | null];
    cliente: [valor: ClienteVenta | null];
}>();
const raiz = useTemplateRef('raiz');
const lista = useId();
const abierto = ref(false);
const texto = ref('');
const pagina = ref(1);
const filas = ref<Opcion[]>([]);
const activo = ref(0);
const mas = ref(false);
const estado = ref<'cargando' | 'error' | 'listo'>('cargando');
const opciones = computed(() => [null, ...filas.value]);
function cerrar() {
    abierto.value = false;
    texto.value = '';
    pagina.value = 1;
}
onClickOutside(raiz, cerrar);
watch([abierto, texto, pagina], ([visible, q, page], _, limpiar) => {
    if (!visible) return;
    estado.value = 'cargando';
    activo.value = 0;
    filas.value = [];
    mas.value = false;
    const solicitud = new AbortController();
    const timer = setTimeout(
        async () => {
            try {
                const url = new URL(props.url, location.origin);
                url.searchParams.set('q', q.trim());
                url.searchParams.set('page', String(page));
                const respuesta = await fetch(url, {
                    signal: solicitud.signal,
                    headers: { Accept: 'application/json' },
                });
                if (!respuesta.ok) throw new Error();
                const datos = await respuesta.json();
                if (solicitud.signal.aborted) return;
                filas.value = datos.data;
                mas.value = datos.mas;
                activo.value = filas.value.length ? 1 : 0;
                estado.value = 'listo';
            } catch {
                if (!solicitud.signal.aborted) estado.value = 'error';
            }
        },
        q ? 250 : 0,
    );
    limpiar(() => {
        clearTimeout(timer);
        solicitud.abort();
    });
});
function elegir(fila: Opcion | null) {
    if (estado.value !== 'listo') return;
    if (fila === null) {
        emit('proveedor', null);
        emit('cliente', null);
        emit('orden', null);
    } else if ('numero' in fila) emit('orden', fila.id);
    else if (props.clientes) emit('cliente', fila as ClienteVenta);
    else emit('proveedor', fila as ProveedorOpcion);
    cerrar();
}
function mover(delta: number) {
    abierto.value = true;
    activo.value = Math.min(
        filas.value.length,
        Math.max(0, activo.value + delta),
    );
    nextTick(() =>
        document
            .getElementById(lista + '-' + activo.value)
            ?.scrollIntoView({ block: 'nearest' }),
    );
}
function cambiar(delta: number) {
    if (estado.value === 'listo' && (delta > 0 ? mas.value : pagina.value > 1))
        pagina.value += delta;
}
</script>
<template>
    <div
        ref="raiz"
        class="relative min-w-0"
        @focusout="
            !raiz?.contains($event.relatedTarget as Node | null) && cerrar()
        "
        @keydown.esc.stop.prevent="cerrar"
    >
        <input
            :data-proveedor="
                etiqueta === 'Proveedor' || etiqueta === 'Cliente'
                    ? true
                    : undefined
            "
            data-selector-documento
            role="combobox"
            class="h-8 w-full truncate rounded-md border border-input bg-transparent px-2 text-sm focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-70"
            :aria-label="etiqueta"
            :aria-expanded="abierto"
            :aria-controls="lista"
            :aria-activedescendant="
                abierto && estado === 'listo' ? lista + '-' + activo : undefined
            "
            :disabled="disabled"
            :value="abierto ? texto : actual"
            :placeholder="
                abierto ? 'Buscar por número, razón social o RUC…' : vacio
            "
            autocomplete="off"
            @focus="abierto = true"
            @click="abierto = true"
            @input="
                texto = ($event.target as HTMLInputElement).value;
                pagina = 1;
                abierto = true;
            "
            @keydown.down.prevent="mover(1)"
            @keydown.up.prevent="mover(-1)"
            @keydown.pagedown.prevent="cambiar(1)"
            @keydown.pageup.prevent="cambiar(-1)"
            @keydown.enter.prevent="
                abierto
                    ? (!texto.trim() || filas.length) &&
                      elegir(opciones[activo])
                    : (abierto = true)
            "
        />
        <div
            v-if="abierto"
            class="absolute inset-x-0 top-full z-40 mt-1 rounded-md border bg-popover p-1 text-sm text-popover-foreground shadow-lg"
            @mousedown.prevent
        >
            <div role="status" class="px-2 text-xs text-muted-foreground">
                {{
                    estado === 'cargando'
                        ? 'Buscando…'
                        : estado === 'error'
                          ? 'No se pudo consultar. Reabra el buscador para reintentar.'
                          : !filas.length
                            ? 'Sin coincidencias'
                            : actual
                              ? 'Actual: ' + actual
                              : ''
                }}
            </div>
            <div :id="lista" role="listbox" class="max-h-56 overflow-auto">
                <template v-if="estado === 'listo'">
                    <button
                        v-for="(fila, i) in opciones"
                        :key="fila?.id ?? 'vacio'"
                        :id="lista + '-' + i"
                        type="button"
                        tabindex="-1"
                        role="option"
                        :aria-selected="activo === i"
                        class="block w-full rounded px-2 py-1.5 text-left hover:bg-accent"
                        :class="{ 'bg-accent': activo === i }"
                        @click="elegir(fila)"
                    >
                        <template v-if="!fila">{{ vacio }}</template>
                        <template v-else-if="'numero' in fila"
                            >{{ fila.numero }} ·
                            {{ (fila.proveedor ?? fila.cliente)?.razon_social }}
                            ·
                            {{ fecha(fila.fecha)
                            }}<span v-if="fila.fecha_entrega">
                                · Entrega {{ fecha(fila.fecha_entrega) }}</span
                            ></template
                        >
                        <template v-else
                            >{{ fila.razon_social }} ·
                            {{ fila.numero_documento }}</template
                        >
                    </button>
                </template>
            </div>
            <div
                v-if="pagina > 1 || mas"
                class="flex justify-between border-t p-1 text-xs"
            >
                <button
                    type="button"
                    :disabled="pagina === 1"
                    @click="cambiar(-1)"
                >
                    Anterior (Re Pág)
                </button>
                <span>{{ pagina }}</span>
                <button type="button" :disabled="!mas" @click="cambiar(1)">
                    Siguiente (Av Pág)
                </button>
            </div>
        </div>
    </div>
</template>
