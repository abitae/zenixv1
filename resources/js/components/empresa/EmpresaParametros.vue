<script setup lang="ts">
import { Landmark, Plus, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import { Campo, CampoSelect, Interruptor } from '@/components/maestros';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import type { Cuenta, FormEmpresa } from './tipos';

const props = defineProps<{
    form: FormEmpresa;
    monedas: { id: number; codigo: string; nombre: string }[];
}>();

const opcionesMoneda = computed(() =>
    props.monedas.map((m) => ({
        value: m.id,
        label: `${m.codigo} — ${m.nombre}`,
    })),
);
const costeo = [
    { value: 'PROMEDIO_PONDERADO', label: 'Promedio ponderado' },
    { value: 'FIFO', label: 'FIFO (primero en entrar)' },
];
const monedasCuenta = computed(() =>
    props.monedas.map((m) => ({ value: m.codigo, label: m.codigo })),
);
const hayCuentas = () => props.form.cuentas_bancarias.length > 0;
const agregarCuenta = () =>
    props.form.cuentas_bancarias.push({
        banco: '',
        moneda:
            props.monedas.find((m) => m.id === props.form.moneda_id)?.codigo ??
            props.monedas[0]?.codigo ??
            '',
        cuenta: '',
        cci: '',
    });
const errorCuenta = (i: number, campo: keyof Cuenta) =>
    (props.form.errors as Record<string, string | undefined>)[
        `cuentas_bancarias.${i}.${campo}`
    ];
</script>

<template>
    <div class="grid content-start gap-3">
        <section class="rounded-lg border bg-card shadow-xs">
            <header class="border-b px-4 py-2.5">
                <h2 class="text-sm font-semibold">Parámetros de operación</h2>
            </header>
            <div class="grid grid-cols-12 gap-3 p-4">
                <Campo
                    label="Moneda base"
                    ayuda="Se define en Configuración › Monedas."
                    :error="form.errors.moneda_id"
                    class="col-span-6 sm:col-span-4"
                >
                    <CampoSelect
                        v-model="form.moneda_id"
                        disabled
                        :opciones="opcionesMoneda"
                        vacio="— Seleccione —"
                    />
                </Campo>
                <Campo
                    label="Método de costeo"
                    ayuda="El Kardex utiliza promedio ponderado. FIFO no está implementado."
                    requerido
                    :error="form.errors.metodo_costeo"
                    class="col-span-6 sm:col-span-4"
                >
                    <CampoSelect
                        v-model="form.metodo_costeo"
                        disabled
                        :opciones="costeo"
                    />
                </Campo>
                <Campo
                    label="Zona horaria"
                    ayuda="Preferencia guardada. El sistema usa la zona del servidor."
                    requerido
                    :error="form.errors.zona_horaria"
                    class="col-span-12 sm:col-span-4"
                >
                    <Input v-model="form.zona_horaria" maxlength="50" />
                </Campo>
                <Campo
                    label="% IGV"
                    requerido
                    :error="form.errors.igv_porcentaje"
                    class="col-span-4 sm:col-span-2"
                >
                    <Input
                        v-model="form.igv_porcentaje"
                        type="number"
                        step="0.01"
                        min="0"
                        max="100"
                        class="text-right"
                    />
                </Campo>
                <Campo
                    label="Decimales en precios"
                    ayuda="Preferencia guardada, sin efecto global."
                    requerido
                    :error="form.errors.decimales_precio"
                    class="col-span-4 sm:col-span-3"
                >
                    <Input
                        v-model.number="form.decimales_precio"
                        type="number"
                        min="0"
                        max="6"
                        class="text-right"
                    />
                </Campo>
                <Campo
                    label="Alerta de vencimiento (días)"
                    requerido
                    :error="form.errors.dias_alerta_vencimiento"
                    class="col-span-4 sm:col-span-3"
                >
                    <Input
                        v-model.number="form.dias_alerta_vencimiento"
                        type="number"
                        min="1"
                        class="text-right"
                    />
                </Campo>
                <fieldset
                    disabled
                    class="col-span-12 grid gap-3 rounded-md border bg-muted/30 p-3 sm:grid-cols-2"
                >
                    <Interruptor
                        v-model="form.permitir_stock_negativo"
                        label="Permitir stock negativo"
                        descripcion="Sin efecto. Almacén exige stock disponible."
                    />
                    <Interruptor
                        v-model="form.permitir_vender_bajo_costo"
                        label="Permitir vender bajo el costo"
                        descripcion="Sin efecto. Función pendiente en Ventas."
                    />
                </fieldset>
            </div>
        </section>

        <!-- Comprobantes -->
        <section class="rounded-lg border bg-card shadow-xs">
            <header
                class="flex items-center justify-between border-b px-4 py-2"
            >
                <h2 class="flex items-center gap-2 text-sm font-semibold">
                    <Landmark class="size-4 text-muted-foreground" /> Cuentas
                    bancarias y pie de comprobante
                </h2>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="h-7 text-xs"
                    @click="agregarCuenta"
                >
                    <Plus /> Agregar cuenta
                </Button>
            </header>
            <div class="grid gap-3 p-4">
                <div
                    v-if="hayCuentas()"
                    class="overflow-x-auto rounded-md border"
                >
                    <table class="w-full text-sm">
                        <thead
                            class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-2 py-1.5 text-left">Banco</th>
                                <th class="w-24 px-2 py-1.5 text-left">
                                    Moneda
                                </th>
                                <th class="px-2 py-1.5 text-left">
                                    N° de cuenta
                                </th>
                                <th class="px-2 py-1.5 text-left">CCI</th>
                                <th class="w-10" />
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(c, i) in form.cuentas_bancarias"
                                :key="i"
                                class="border-t align-top"
                            >
                                <td class="p-1.5">
                                    <Input
                                        v-model="c.banco"
                                        maxlength="100"
                                        placeholder="BCP"
                                        :aria-invalid="
                                            !!errorCuenta(i, 'banco')
                                        "
                                    />
                                </td>
                                <td class="p-1.5">
                                    <CampoSelect
                                        v-model="c.moneda"
                                        :opciones="monedasCuenta"
                                    />
                                </td>
                                <td class="p-1.5">
                                    <Input
                                        v-model="c.cuenta"
                                        maxlength="30"
                                        class="font-mono"
                                        :aria-invalid="
                                            !!errorCuenta(i, 'cuenta')
                                        "
                                    />
                                </td>
                                <td class="p-1.5">
                                    <Input
                                        v-model="c.cci"
                                        maxlength="30"
                                        class="font-mono"
                                    />
                                </td>
                                <td class="p-1.5 text-center">
                                    <button
                                        type="button"
                                        class="inline-flex size-8 items-center justify-center rounded-md text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                        aria-label="Quitar cuenta"
                                        @click="
                                            form.cuentas_bancarias.splice(i, 1)
                                        "
                                    >
                                        <Trash2 class="size-3.5" />
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p
                    v-else
                    class="rounded-md border border-dashed px-3 py-4 text-center text-xs text-muted-foreground"
                >
                    Sin cuentas registradas. Se muestran al pie de facturas y
                    boletas.
                </p>
                <Campo
                    label="Texto al pie del comprobante"
                    :error="form.errors.pie_comprobante"
                >
                    <Textarea
                        v-model="form.pie_comprobante"
                        rows="2"
                        maxlength="2000"
                    />
                </Campo>
            </div>
        </section>
    </div>
</template>
