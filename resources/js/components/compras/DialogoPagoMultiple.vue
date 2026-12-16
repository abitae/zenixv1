<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import CuentaPagarController from '@/actions/App/Http/Controllers/Compras/CuentaPagarController';
import { Campo, CampoSelect, DialogoFormulario } from '@/components/maestros';
import { Input } from '@/components/ui/input';
import { fecha, num } from '@/lib/formato';
import { hoyLocal } from './requerimientos';

export type CuentaSeleccionada = {
    id: number;
    serie: string;
    numero: string;
    fecha_emision: string;
    fecha_vencimiento_pago: string | null;
    saldo: string;
    proveedor: { id: number; razon_social: string };
    moneda: { id: number; codigo: string; simbolo: string };
};

const props = defineProps<{
    cuentas: CuentaSeleccionada[];
    metodosPago: { id: number; nombre: string; requiere_referencia: boolean }[];
}>();
const abierto = defineModel<boolean>('abierto', { required: true });
const emit = defineEmits<{ pagado: [] }>();

/** Se paga primero lo que vence antes (sin vencimiento al final). */
const ordenadas = computed(() =>
    [...props.cuentas].sort(
        (a, b) =>
            (a.fecha_vencimiento_pago ?? '9999').localeCompare(
                b.fecha_vencimiento_pago ?? '9999',
            ) || a.fecha_emision.localeCompare(b.fecha_emision),
    ),
);
const saldoTotal = computed(
    () =>
        Math.round(
            props.cuentas.reduce((t, c) => t + Number(c.saldo), 0) * 100,
        ) / 100,
);
const simbolo = computed(() => props.cuentas[0]?.moneda.simbolo ?? '');

const form = useForm({
    fecha: hoyLocal(),
    metodo_pago_id: null as number | null,
    referencia: '',
    observacion: '',
    aplicaciones: [] as { compra_id: number; monto: number | string }[],
});

/** Reparte un monto entre los comprobantes por antigüedad de vencimiento. */
const repartir = (monto: number) => {
    let resto = Math.round(monto * 100) / 100;
    form.aplicaciones = ordenadas.value.map((c) => {
        const parte = Math.min(Number(c.saldo), Math.max(0, resto));
        resto = Math.round((resto - parte) * 100) / 100;

        return { compra_id: c.id, monto: parte.toFixed(2) };
    });
};

const montoTotal = computed(
    () =>
        Math.round(
            form.aplicaciones.reduce((t, a) => t + Number(a.monto || 0), 0) *
                100,
        ) / 100,
);
const montoAReparto = computed({
    get: () => montoTotal.value.toFixed(2),
    set: (v: string) => repartir(Math.min(Number(v || 0), saldoTotal.value)),
});

watch(abierto, (v) => {
    if (v) {
        form.reset();
        form.clearErrors();
        form.metodo_pago_id = props.metodosPago[0]?.id ?? null;
        repartir(saldoTotal.value);
    }
});

const opcionesMetodo = computed(() =>
    props.metodosPago.map((m) => ({ value: m.id, label: m.nombre })),
);
const requiereReferencia = computed(
    () =>
        props.metodosPago.find((m) => m.id === form.metodo_pago_id)
            ?.requiere_referencia ?? false,
);

const errores = computed(
    () => form.errors as Record<string, string | undefined>,
);
const errorLinea = (i: number) => errores.value[`aplicaciones.${i}.monto`];
const excede = (i: number) =>
    Number(form.aplicaciones[i]?.monto || 0) >
    Number(ordenadas.value[i]?.saldo ?? 0) + 0.005;

// Se envían todas las líneas (las de monto 0 se ignoran en el servidor) para que los errores coincidan con su índice
const registrar = () =>
    form.submit(CuentaPagarController.pagarVarios(), {
        preserveScroll: true,
        onSuccess: () => {
            abierto.value = false;
            emit('pagado');
        },
    });
</script>

<template>
    <DialogoFormulario
        v-model:abierto="abierto"
        titulo="Pagar comprobantes seleccionados"
        :descripcion="
            cuentas.length
                ? `${cuentas[0].proveedor.razon_social} · ${cuentas.length} comprobantes`
                : ''
        "
        :procesando="form.processing"
        :texto-guardar="`Registrar pago de ${simbolo} ${num(montoTotal)}`"
        @guardar="registrar"
    >
        <div class="grid gap-4">
            <div class="grid grid-cols-12 gap-3">
                <Campo
                    label="Monto total"
                    requerido
                    ayuda="Se reparte primero en lo que vence antes; puedes ajustar cada comprobante."
                    :error="errores.aplicaciones"
                    class="col-span-12 sm:col-span-6"
                >
                    <div class="flex gap-1.5">
                        <div class="relative flex-1">
                            <span
                                class="pointer-events-none absolute top-1/2 left-2.5 -translate-y-1/2 text-xs text-muted-foreground"
                                >{{ simbolo }}</span
                            >
                            <Input
                                v-model.lazy="montoAReparto"
                                type="number"
                                min="0.01"
                                :max="saldoTotal"
                                step="0.01"
                                class="pl-8 text-right"
                            />
                        </div>
                        <button
                            type="button"
                            class="rounded-md border px-2 text-xs font-medium whitespace-nowrap hover:bg-accent"
                            @click="repartir(saldoTotal)"
                        >
                            Todo el saldo
                        </button>
                    </div>
                </Campo>
                <Campo
                    label="Fecha"
                    requerido
                    :error="form.errors.fecha"
                    class="col-span-12 sm:col-span-6"
                >
                    <Input v-model="form.fecha" type="date" />
                </Campo>
                <Campo
                    label="Método de pago"
                    requerido
                    :error="form.errors.metodo_pago_id"
                    class="col-span-12 sm:col-span-6"
                >
                    <CampoSelect
                        v-model="form.metodo_pago_id"
                        :opciones="opcionesMetodo"
                        vacio="— Seleccione —"
                    />
                </Campo>
                <Campo
                    label="N° de operación"
                    :requerido="requiereReferencia"
                    :error="form.errors.referencia"
                    class="col-span-12 sm:col-span-6"
                >
                    <Input v-model="form.referencia" maxlength="50" />
                </Campo>
                <Campo
                    label="Observación"
                    :error="form.errors.observacion"
                    class="col-span-12"
                >
                    <Input v-model="form.observacion" maxlength="255" />
                </Campo>
            </div>

            <div class="overflow-hidden rounded-md border">
                <table class="w-full text-xs">
                    <thead
                        class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-2.5 py-1.5 text-left">Comprobante</th>
                            <th class="px-2.5 py-1.5 text-left">Vence</th>
                            <th class="px-2.5 py-1.5 text-right">Saldo</th>
                            <th class="w-32 px-2.5 py-1.5 text-right">
                                A pagar
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(c, i) in ordenadas"
                            :key="c.id"
                            class="border-t align-top"
                        >
                            <td class="px-2.5 py-1.5 font-mono">
                                {{ c.serie }}-{{ c.numero }}
                            </td>
                            <td class="px-2.5 py-1.5">
                                {{ fecha(c.fecha_vencimiento_pago) }}
                            </td>
                            <td class="px-2.5 py-1.5 text-right tabular-nums">
                                {{ num(c.saldo) }}
                            </td>
                            <td class="px-2 py-1">
                                <Input
                                    v-if="form.aplicaciones[i]"
                                    v-model="form.aplicaciones[i].monto"
                                    type="number"
                                    min="0"
                                    :max="c.saldo"
                                    step="0.01"
                                    class="h-7 text-right text-xs"
                                    :aria-invalid="excede(i) || !!errorLinea(i)"
                                />
                                <p
                                    v-if="errorLinea(i) || excede(i)"
                                    class="mt-0.5 text-right text-[11px] text-destructive"
                                >
                                    {{ errorLinea(i) ?? 'Supera el saldo' }}
                                </p>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot class="border-t bg-muted/30 font-medium">
                        <tr>
                            <td colspan="2" class="px-2.5 py-1.5 text-right">
                                Total
                            </td>
                            <td class="px-2.5 py-1.5 text-right tabular-nums">
                                {{ simbolo }} {{ num(saldoTotal) }}
                            </td>
                            <td class="px-2.5 py-1.5 text-right tabular-nums">
                                {{ simbolo }} {{ num(montoTotal) }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </DialogoFormulario>
</template>
