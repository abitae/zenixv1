<script setup lang="ts">
import { computed } from 'vue';
import { Campo } from '@/components/maestros';
import CampoSelect from '@/components/maestros/CampoSelect.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { cant, num } from '@/lib/formato';
import { subtotalLinea } from './cotizacion';
import type { FormCotizacionPortal, ItemPortal } from './cotizacion';

const props = defineProps<{
    form: FormCotizacionPortal;
    indice: number;
    item: ItemPortal;
    simbolo: string;
}>();

const linea = computed(() => props.form.lineas[props.indice]);
const errores = computed(
    () => props.form.errors as Record<string, string | undefined>,
);
const error = (campo: string) =>
    errores.value[`lineas.${props.indice}.${campo}`];

const nombre = (p: { nombre: string; factor: number }) =>
    p.factor === 1 ? p.nombre : `${p.nombre} × ${cant(p.factor)}`;
const pedida = computed(
    () =>
        props.item.presentaciones.find(
            (p) => p.id === props.item.presentacion_id,
        ) ?? null,
);
const opciones = computed(() =>
    props.item.presentaciones.map((p) => ({ value: p.id, label: nombre(p) })),
);
</script>

<template>
    <article
        class="rounded-lg border bg-card shadow-xs transition-colors"
        :class="{ 'bg-muted/40': !linea.disponible }"
    >
        <header class="flex items-start gap-3 p-3 sm:p-4">
            <span
                class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold text-muted-foreground"
                >{{ indice + 1 }}</span
            >
            <div class="min-w-0 flex-1">
                <div class="leading-tight font-semibold">
                    {{ item.producto.nombre }}
                </div>
                <div class="mt-0.5 text-xs text-muted-foreground">
                    <span class="font-mono">{{ item.producto.codigo }}</span>
                    <template v-if="item.producto.laboratorio">
                        · {{ item.producto.laboratorio }}</template
                    >
                </div>
                <div class="mt-1 text-sm">
                    Solicitamos
                    <strong class="tabular-nums">{{
                        cant(item.cantidad)
                    }}</strong>
                    {{ pedida ? nombre(pedida) : '' }}
                </div>
                <p
                    v-if="item.especificaciones"
                    class="mt-1 text-xs text-amber-700 italic dark:text-amber-400"
                >
                    {{ item.especificaciones }}
                </p>
            </div>
            <label
                class="flex shrink-0 cursor-pointer items-center gap-2 rounded-md border px-2.5 py-1.5 text-xs font-medium select-none"
                :class="
                    linea.disponible
                        ? 'border-primary/40 bg-primary/5 text-primary'
                        : 'text-muted-foreground'
                "
            >
                <Checkbox
                    :model-value="linea.disponible"
                    @update:model-value="(v) => (linea.disponible = v === true)"
                />
                {{ linea.disponible ? 'Cotizo' : 'No cotizo' }}
            </label>
        </header>

        <div
            v-if="linea.disponible"
            class="grid grid-cols-2 gap-3 border-t px-3 py-3 sm:grid-cols-4 sm:px-4 lg:grid-cols-8"
        >
            <Campo
                label="Presentación"
                requerido
                :error="error('producto_presentacion_id')"
                class="col-span-2"
            >
                <CampoSelect
                    v-model="linea.producto_presentacion_id"
                    :opciones="opciones"
                    :invalido="!!error('producto_presentacion_id')"
                />
            </Campo>
            <Campo
                label="Cantidad"
                requerido
                :error="error('cantidad_ofertada')"
            >
                <Input
                    v-model="linea.cantidad_ofertada"
                    type="number"
                    min="0"
                    step="any"
                    inputmode="decimal"
                    class="text-right"
                    :aria-invalid="!!error('cantidad_ofertada')"
                />
            </Campo>
            <Campo
                :label="`Precio unit. (${simbolo})`"
                requerido
                :error="error('precio_unitario')"
            >
                <Input
                    v-model="linea.precio_unitario"
                    type="number"
                    min="0"
                    step="any"
                    inputmode="decimal"
                    placeholder="Sin IGV"
                    class="text-right"
                    :aria-invalid="!!error('precio_unitario')"
                />
            </Campo>
            <Campo label="Dscto. %" :error="error('descuento_porcentaje')">
                <Input
                    v-model="linea.descuento_porcentaje"
                    type="number"
                    min="0"
                    max="100"
                    step="any"
                    inputmode="decimal"
                    class="text-right"
                />
            </Campo>
            <Campo
                label="Bonificación"
                :error="error('bonificacion')"
                ayuda="Unid. sin costo"
            >
                <Input
                    v-model="linea.bonificacion"
                    type="number"
                    min="0"
                    step="any"
                    inputmode="decimal"
                    class="text-right"
                />
            </Campo>
            <Campo
                label="Vencimiento"
                :error="error('fecha_vencimiento_ofertada')"
            >
                <Input
                    v-model="linea.fecha_vencimiento_ofertada"
                    type="date"
                    :aria-invalid="!!error('fecha_vencimiento_ofertada')"
                />
            </Campo>
            <Campo label="Días entrega" :error="error('dias_entrega')">
                <Input
                    v-model="linea.dias_entrega"
                    type="number"
                    min="0"
                    inputmode="numeric"
                    class="text-right"
                    :placeholder="
                        form.dias_entrega ? String(form.dias_entrega) : ''
                    "
                />
            </Campo>
            <div
                class="col-span-2 flex items-end justify-end text-sm sm:col-span-4 lg:col-span-8"
            >
                <span class="text-muted-foreground">Subtotal&nbsp;</span>
                <strong class="tabular-nums"
                    >{{ simbolo }} {{ num(subtotalLinea(linea)) }}</strong
                >
            </div>
        </div>
    </article>
</template>
