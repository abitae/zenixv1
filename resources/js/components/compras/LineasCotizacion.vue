<script setup lang="ts">
import { computed } from 'vue';
import CampoSelect from '@/components/maestros/CampoSelect.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { cant, num } from '@/lib/formato';
import { precioEfectivo } from './requerimientos';
import type { FormCotizacion, ItemRequerimiento } from './requerimientos';

const props = defineProps<{
    form: FormCotizacion;
    items: ItemRequerimiento[];
    simbolo: string;
    igv: number;
}>();

const porItem = computed(() => new Map(props.items.map((i) => [i.id, i])));
const errores = computed(
    () => props.form.errors as Record<string, string | undefined>,
);
const error = (i: number, campo: string) =>
    errores.value[`lineas.${i}.${campo}`];

const tc = computed(() => Number(props.form.tipo_cambio) || 1);

const factor = (i: number) => {
    const linea = props.form.lineas[i];
    const item = porItem.value.get(linea.solicitud_detalle_id);

    return Number(
        item?.producto.presentaciones.find(
            (p) => p.id === linea.producto_presentacion_id,
        )?.factor ?? 1,
    );
};

const efectivo = (i: number) => {
    const l = props.form.lineas[i];

    return l.disponible
        ? precioEfectivo(
              Number(l.precio_unitario),
              Number(l.descuento_porcentaje) || 0,
              Number(l.cantidad_ofertada),
              Number(l.bonificacion) || 0,
              factor(i),
              tc.value,
          )
        : null;
};

const subtotalLinea = (i: number) => {
    const l = props.form.lineas[i];

    return l.disponible
        ? Number(l.cantidad_ofertada || 0) *
              Number(l.precio_unitario || 0) *
              (1 - (Number(l.descuento_porcentaje) || 0) / 100)
        : 0;
};

const subtotal = computed(() =>
    props.form.lineas.reduce((t, _l, i) => t + subtotalLinea(i), 0),
);
const ofertados = computed(
    () => props.form.lineas.filter((l) => l.disponible).length,
);

const presentaciones = (i: number) =>
    (
        porItem.value.get(props.form.lineas[i].solicitud_detalle_id)?.producto
            .presentaciones ?? []
    ).map((p) => ({
        value: p.id,
        label:
            Number(p.factor) === 1
                ? p.nombre
                : `${p.nombre} (${cant(p.factor)})`,
    }));

const marcarTodos = (valor: boolean) =>
    props.form.lineas.forEach((l) => (l.disponible = valor));
</script>

<template>
    <div class="grid gap-2">
        <div class="flex items-center justify-between">
            <h3 class="text-sm font-semibold">Precios por producto</h3>
            <div class="flex gap-3 text-xs">
                <button
                    type="button"
                    class="text-primary hover:underline"
                    @click="marcarTodos(true)"
                >
                    Cotiza todos
                </button>
                <button
                    type="button"
                    class="text-muted-foreground hover:underline"
                    @click="marcarTodos(false)"
                >
                    Ninguno
                </button>
            </div>
        </div>
        <p v-if="form.errors.lineas" class="text-xs text-destructive">
            {{ form.errors.lineas }}
        </p>

        <div class="overflow-x-auto rounded-md border">
            <table class="w-full min-w-[1040px] text-sm">
                <thead
                    class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                >
                    <tr>
                        <th
                            class="w-9 px-2 py-1.5"
                            title="Cotiza este producto"
                        >
                            Cot.
                        </th>
                        <th class="px-2 py-1.5 text-left">
                            Producto solicitado
                        </th>
                        <th class="w-40 px-2 py-1.5 text-left">Presentación</th>
                        <th class="w-24 px-2 py-1.5 text-right">Cantidad</th>
                        <th class="w-28 px-2 py-1.5 text-right">
                            Precio ({{ simbolo }})
                        </th>
                        <th class="w-20 px-2 py-1.5 text-right">Desc. %</th>
                        <th class="w-20 px-2 py-1.5 text-right">Bonif.</th>
                        <th class="w-36 px-2 py-1.5 text-left">Vence</th>
                        <th class="w-20 px-2 py-1.5 text-right">Días</th>
                        <th
                            class="w-28 px-2 py-1.5 text-right"
                            title="Costo por unidad mínima en soles"
                        >
                            S/ x unidad
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="(linea, i) in form.lineas"
                        :key="linea.solicitud_detalle_id"
                        class="border-t align-top"
                        :class="{
                            'bg-muted/30 text-muted-foreground':
                                !linea.disponible,
                        }"
                    >
                        <td class="px-2 py-2.5 text-center">
                            <Checkbox
                                :model-value="linea.disponible"
                                :aria-label="`Cotiza ${porItem.get(linea.solicitud_detalle_id)?.producto.nombre}`"
                                @update:model-value="
                                    (v) => (linea.disponible = v === true)
                                "
                            />
                        </td>
                        <td class="px-2 py-1.5">
                            <div
                                class="font-medium"
                                :class="{ 'line-through': !linea.disponible }"
                            >
                                {{
                                    porItem.get(linea.solicitud_detalle_id)
                                        ?.producto.nombre
                                }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                Pide
                                {{
                                    cant(
                                        porItem.get(linea.solicitud_detalle_id)
                                            ?.cantidad,
                                    )
                                }}
                                {{
                                    porItem.get(linea.solicitud_detalle_id)
                                        ?.presentacion.nombre
                                }}
                            </div>
                        </td>
                        <template v-if="linea.disponible">
                            <td class="px-2 py-1.5">
                                <CampoSelect
                                    v-model="linea.producto_presentacion_id"
                                    :opciones="presentaciones(i)"
                                    :invalido="
                                        !!error(i, 'producto_presentacion_id')
                                    "
                                />
                            </td>
                            <td class="px-2 py-1.5">
                                <Input
                                    v-model="linea.cantidad_ofertada"
                                    type="number"
                                    min="0"
                                    step="any"
                                    class="text-right"
                                    :aria-invalid="
                                        !!error(i, 'cantidad_ofertada')
                                    "
                                />
                            </td>
                            <td class="px-2 py-1.5">
                                <Input
                                    v-model="linea.precio_unitario"
                                    type="number"
                                    min="0"
                                    step="any"
                                    class="text-right"
                                    :aria-invalid="
                                        !!error(i, 'precio_unitario')
                                    "
                                />
                                <p
                                    v-if="error(i, 'precio_unitario')"
                                    class="mt-0.5 text-[11px] text-destructive"
                                >
                                    {{ error(i, 'precio_unitario') }}
                                </p>
                            </td>
                            <td class="px-2 py-1.5">
                                <Input
                                    v-model="linea.descuento_porcentaje"
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="any"
                                    class="text-right"
                                    :aria-invalid="
                                        !!error(i, 'descuento_porcentaje')
                                    "
                                />
                            </td>
                            <td class="px-2 py-1.5">
                                <Input
                                    v-model="linea.bonificacion"
                                    type="number"
                                    min="0"
                                    step="any"
                                    class="text-right"
                                    title="Unidades sin costo, en la presentación ofertada"
                                />
                            </td>
                            <td class="px-2 py-1.5">
                                <Input
                                    v-model="linea.fecha_vencimiento_ofertada"
                                    type="date"
                                    :aria-invalid="
                                        !!error(i, 'fecha_vencimiento_ofertada')
                                    "
                                />
                                <p
                                    v-if="
                                        error(i, 'fecha_vencimiento_ofertada')
                                    "
                                    class="mt-0.5 text-[11px] text-destructive"
                                >
                                    {{ error(i, 'fecha_vencimiento_ofertada') }}
                                </p>
                            </td>
                            <td class="px-2 py-1.5">
                                <Input
                                    v-model="linea.dias_entrega"
                                    type="number"
                                    min="0"
                                    class="text-right"
                                    :placeholder="
                                        form.dias_entrega
                                            ? String(form.dias_entrega)
                                            : ''
                                    "
                                />
                            </td>
                            <td
                                class="px-2 py-2.5 text-right font-medium tabular-nums"
                            >
                                {{
                                    efectivo(i) === null
                                        ? '—'
                                        : num(efectivo(i), 4)
                                }}
                            </td>
                        </template>
                        <td
                            v-else
                            colspan="8"
                            class="px-2 py-2.5 text-xs italic"
                        >
                            El proveedor no cotiza este producto.
                        </td>
                    </tr>
                </tbody>
                <tfoot class="border-t bg-muted/30 text-sm">
                    <tr>
                        <td
                            colspan="6"
                            class="px-2 py-1.5 text-xs text-muted-foreground"
                        >
                            Cotiza {{ ofertados }} de
                            {{ form.lineas.length }} productos. Precios sin IGV.
                        </td>
                        <td
                            colspan="3"
                            class="px-2 py-1.5 text-right text-xs text-muted-foreground"
                        >
                            Subtotal · IGV {{ num(igv, 0) }}% · Total
                        </td>
                        <td
                            class="px-2 py-1.5 text-right text-xs leading-tight tabular-nums"
                        >
                            <div>{{ simbolo }} {{ num(subtotal) }}</div>
                            <div>
                                {{ simbolo }} {{ num((subtotal * igv) / 100) }}
                            </div>
                            <div class="font-semibold">
                                {{ simbolo }}
                                {{ num(subtotal * (1 + igv / 100)) }}
                            </div>
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</template>
