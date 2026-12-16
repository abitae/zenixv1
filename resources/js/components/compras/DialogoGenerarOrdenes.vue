<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import OrdenCompraController from '@/actions/App/Http/Controllers/Compras/OrdenCompraController';
import { Campo, DialogoFormulario } from '@/components/maestros';
import { Input } from '@/components/ui/input';
import { num } from '@/lib/formato';
import { condicionPago, hoyLocal } from './requerimientos';
import type { Requerimiento } from './requerimientos';

const props = defineProps<{ requerimiento: Requerimiento; igv: number }>();
const abierto = defineModel<boolean>('abierto', { required: true });

const form = useForm({ fecha: hoyLocal(), observacion: '' });

watch(abierto, (v) => {
    if (v) {
        form.reset();
        form.clearErrors();
    }
});

/** Vista previa: una orden por proveedor con los productos que ganó. */
const ordenes = computed(() =>
    props.requerimiento.cotizaciones
        .map((c) => {
            const lineas = c.detalles.filter(
                (d) => d.seleccionado && d.disponible,
            );
            const subtotal = lineas.reduce(
                (t, d) =>
                    t +
                    Number(d.cantidad_ofertada) *
                        Number(d.precio_unitario) *
                        (1 - Number(d.descuento_porcentaje) / 100),
                0,
            );

            return {
                id: c.id,
                proveedor: c.proveedor.razon_social,
                simbolo: c.moneda.simbolo,
                condicion: condicionPago(c.condicion_pago),
                productos: lineas.length,
                bonificaciones: lineas.filter((d) => Number(d.bonificacion) > 0)
                    .length,
                subtotal,
                total: subtotal * (1 + props.igv / 100),
            };
        })
        .filter((o) => o.productos > 0),
);

const sinAdjudicar = computed(
    () =>
        props.requerimiento.detalles.length -
        ordenes.value.reduce((t, o) => t + o.productos, 0),
);

const errorEstado = computed(
    () => (form.errors as Record<string, string | undefined>).estado,
);

const generar = () =>
    form.submit(OrdenCompraController.generar(props.requerimiento.id), {
        preserveScroll: true,
        onSuccess: () => (abierto.value = false),
    });
</script>

<template>
    <DialogoFormulario
        v-model:abierto="abierto"
        titulo="Generar órdenes de compra"
        :descripcion="`Se emitirá una orden por cada proveedor ganador de ${requerimiento.numero}, con sus precios y condiciones.`"
        ancho="lg"
        :procesando="form.processing"
        :texto-guardar="
            ordenes.length === 1
                ? 'Generar 1 orden'
                : `Generar ${ordenes.length} órdenes`
        "
        @guardar="generar"
    >
        <div class="grid gap-4">
            <p
                v-if="errorEstado"
                class="rounded-md border border-destructive/30 bg-destructive/5 px-3 py-2 text-sm text-destructive"
            >
                {{ errorEstado }}
            </p>

            <div class="overflow-hidden rounded-md border">
                <table class="w-full text-sm">
                    <thead
                        class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-3 py-1.5 text-left">Proveedor</th>
                            <th class="px-3 py-1.5 text-right">Productos</th>
                            <th class="px-3 py-1.5 text-right">Subtotal</th>
                            <th class="px-3 py-1.5 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="o in ordenes" :key="o.id" class="border-t">
                            <td class="px-3 py-1.5">
                                <div class="font-medium">{{ o.proveedor }}</div>
                                <div class="text-xs text-muted-foreground">
                                    {{ o.condicion }}
                                    <template v-if="o.bonificaciones">
                                        · {{ o.bonificaciones }} con
                                        bonificación</template
                                    >
                                </div>
                            </td>
                            <td class="px-3 py-1.5 text-right tabular-nums">
                                {{ o.productos }}
                            </td>
                            <td class="px-3 py-1.5 text-right tabular-nums">
                                {{ o.simbolo }} {{ num(o.subtotal) }}
                            </td>
                            <td
                                class="px-3 py-1.5 text-right font-medium tabular-nums"
                            >
                                {{ o.simbolo }} {{ num(o.total) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p
                v-if="sinAdjudicar > 0"
                class="text-xs text-amber-700 dark:text-amber-400"
            >
                {{ sinAdjudicar }} producto(s) sin adjudicar no se incluirán en
                ninguna orden.
            </p>

            <div class="grid grid-cols-12 gap-3">
                <Campo
                    label="Fecha de emisión"
                    requerido
                    :error="form.errors.fecha"
                    class="col-span-12 sm:col-span-4"
                >
                    <Input v-model="form.fecha" type="date" />
                </Campo>
                <Campo
                    label="Observación"
                    :error="form.errors.observacion"
                    ayuda="Opcional. Si la dejas vacía se usará el N° de cotización del proveedor."
                    class="col-span-12 sm:col-span-8"
                >
                    <Input v-model="form.observacion" maxlength="255" />
                </Campo>
            </div>
            <p class="text-xs text-muted-foreground">
                Las órdenes se emiten aprobadas. La fecha de entrega se calcula
                con el plazo ofrecido por cada proveedor.
            </p>
        </div>
    </DialogoFormulario>
</template>
