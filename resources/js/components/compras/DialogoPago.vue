<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { router, useForm } from '@inertiajs/vue3';
import { Printer } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import CuentaPagarController from '@/actions/App/Http/Controllers/Compras/CuentaPagarController';
import {
    Campo,
    CampoSelect,
    ConfirmarAccion,
    DialogoFormulario,
} from '@/components/maestros';
import VistaPreviaPdf from '@/components/VistaPreviaPdf.vue';
import { Input } from '@/components/ui/input';
import { fecha, num } from '@/lib/formato';
import type { PagoAplicado } from './comprobantes';
import { hoyLocal } from './requerimientos';

export type CuentaPorPagar = {
    id: number;
    serie: string;
    numero: string;
    total: string;
    saldo: string;
    estado_pago: string;
    proveedor: { id: number; razon_social: string };
    moneda: { id: number; codigo: string; simbolo: string };
    pagos_aplicados: PagoAplicado[];
};

const props = defineProps<{
    cuenta: CuentaPorPagar | null;
    metodosPago: { id: number; nombre: string; requiere_referencia: boolean }[];
}>();
const abierto = defineModel<boolean>('abierto', { required: true });

const form = useForm({
    fecha: hoyLocal(),
    metodo_pago_id: null as number | null,
    referencia: '',
    monto: '' as number | string,
    observacion: '',
});

const saldo = computed(() => Number(props.cuenta?.saldo ?? 0));
const simbolo = computed(() => props.cuenta?.moneda.simbolo ?? '');

watch(abierto, (v) => {
    if (v) {
        form.reset();
        form.clearErrors();
        form.metodo_pago_id = props.metodosPago[0]?.id ?? null;
        form.monto = saldo.value.toFixed(2);
        anulando.value = null;
        confirmandoAnulacion.value = false;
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

const monto = computed(() => Number(form.monto || 0));
const cancela = computed(
    () => monto.value > 0 && Math.abs(monto.value - saldo.value) < 0.005,
);
const saldoFinal = computed(() => Math.max(0, saldo.value - monto.value));

const registrar = () => {
    if (!props.cuenta) {
        return;
    }
    form.submit(CuentaPagarController.pagar(props.cuenta.id), {
        preserveScroll: true,
        onSuccess: () => (abierto.value = false),
    });
};

/* Anulación de pagos ya registrados, con el mismo diálogo de confirmación del resto del sistema */
const anulando = ref<PagoAplicado | null>(null);
const confirmandoAnulacion = ref(false);
const procesandoAnulacion = ref(false);
const pedirAnulacion = (p: PagoAplicado) => {
    anulando.value = p;
    confirmandoAnulacion.value = true;
};
const anularPago = () => {
    if (!anulando.value) {
        return;
    }
    router.post(
        CuentaPagarController.anularPago(anulando.value.pago.id).url,
        {},
        {
            preserveScroll: true,
            onStart: () => (procesandoAnulacion.value = true),
            onFinish: () => (procesandoAnulacion.value = false),
            onSuccess: () => {
                confirmandoAnulacion.value = false;
                abierto.value = false;
            },
        },
    );
};

/* Constancia del pago en PDF */
const pdf = ref<{ numero: string; url: string } | null>(null);
const pdfAbierto = ref(false);
const verConstancia = (p: PagoAplicado) => {
    pdf.value = {
        numero: p.pago.numero,
        url: CuentaPagarController.pagoPdf(p.pago.id).url,
    };
    pdfAbierto.value = true;
};
</script>

<template>
    <DialogoFormulario
        v-model:abierto="abierto"
        :titulo="saldo > 0 ? 'Registrar pago' : 'Pagos del comprobante'"
        :descripcion="
            cuenta
                ? `${cuenta.serie}-${cuenta.numero} · ${cuenta.proveedor.razon_social}`
                : ''
        "
        :procesando="form.processing"
        :con-guardar="puedeActual('pagar') && saldo > 0"
        :texto-guardar="
            cancela ? 'Pagar saldo total' : 'Registrar pago a cuenta'
        "
        @guardar="registrar"
    >
        <div v-if="cuenta" class="grid gap-4">
            <div
                class="grid grid-cols-3 gap-2 rounded-md border bg-muted/30 p-3 text-sm"
            >
                <div>
                    <p class="text-xs text-muted-foreground">Total</p>
                    <p class="tabular-nums">
                        {{ simbolo }} {{ num(cuenta.total) }}
                    </p>
                </div>
                <div>
                    <p class="text-xs text-muted-foreground">Pagado</p>
                    <p class="tabular-nums">
                        {{ simbolo }}
                        {{ num(Number(cuenta.total) - saldo) }}
                    </p>
                </div>
                <div>
                    <p class="text-xs text-muted-foreground">Saldo</p>
                    <p class="font-semibold tabular-nums">
                        {{ simbolo }} {{ num(saldo) }}
                    </p>
                </div>
            </div>

            <div
                v-if="puedeActual('pagar') && saldo > 0"
                class="grid grid-cols-12 gap-3"
            >
                <Campo
                    label="Monto"
                    requerido
                    :error="form.errors.monto"
                    class="col-span-12 sm:col-span-6"
                >
                    <div class="flex gap-1.5">
                        <div class="relative flex-1">
                            <span
                                class="pointer-events-none absolute top-1/2 left-2.5 -translate-y-1/2 text-xs text-muted-foreground"
                                >{{ simbolo }}</span
                            >
                            <Input
                                v-model="form.monto"
                                type="number"
                                min="0.01"
                                :max="saldo"
                                step="0.01"
                                class="pl-8 text-right"
                            />
                        </div>
                        <button
                            type="button"
                            class="rounded-md border px-2 text-xs font-medium whitespace-nowrap hover:bg-accent"
                            @click="form.monto = saldo.toFixed(2)"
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

            <p
                v-if="saldo > 0 && monto > 0 && monto <= saldo + 0.005"
                class="text-xs"
                :class="
                    cancela
                        ? 'text-emerald-700 dark:text-emerald-400'
                        : 'text-muted-foreground'
                "
            >
                {{
                    cancela
                        ? 'Con este pago el comprobante queda cancelado.'
                        : `Pago a cuenta: quedará un saldo de ${simbolo} ${num(saldoFinal)}.`
                }}
            </p>

            <div v-if="cuenta.pagos_aplicados.length" class="grid gap-1.5">
                <p class="text-xs font-medium text-muted-foreground">
                    Pagos registrados
                </p>
                <div class="overflow-hidden rounded-md border">
                    <table class="w-full text-xs">
                        <tbody>
                            <tr
                                v-for="p in cuenta.pagos_aplicados"
                                :key="p.id"
                                class="border-t first:border-t-0"
                                :class="{
                                    'text-muted-foreground line-through':
                                        p.pago.estado === 'ANULADO',
                                }"
                            >
                                <td class="px-2.5 py-1.5 font-mono">
                                    {{ p.pago.numero }}
                                </td>
                                <td class="px-2.5 py-1.5">
                                    {{ fecha(p.pago.fecha) }}
                                </td>
                                <td class="px-2.5 py-1.5">
                                    {{ p.pago.metodo_pago?.nombre ?? '—' }}
                                    <span v-if="p.pago.referencia"
                                        >· {{ p.pago.referencia }}</span
                                    >
                                </td>
                                <td
                                    class="px-2.5 py-1.5 text-right tabular-nums"
                                >
                                    {{ simbolo }} {{ num(p.monto) }}
                                </td>
                                <td
                                    class="w-28 px-2 py-1 text-right whitespace-nowrap"
                                >
                                    <button
                                        v-if="puedeActual('exportar')"
                                        type="button"
                                        class="inline-flex size-6 items-center justify-center rounded align-middle text-muted-foreground hover:bg-accent hover:text-foreground"
                                        title="Ver constancia"
                                        :aria-label="`Ver constancia del pago ${p.pago.numero}`"
                                        @click="verConstancia(p)"
                                    >
                                        <Printer class="size-3.5" />
                                    </button>
                                    <button
                                        v-if="
                                            puedeActual('anular') &&
                                            p.pago.estado !== 'ANULADO'
                                        "
                                        type="button"
                                        class="rounded px-1.5 py-0.5 font-medium text-destructive hover:bg-destructive/10 disabled:opacity-50"
                                        :disabled="procesandoAnulacion"
                                        @click="pedirAnulacion(p)"
                                    >
                                        Anular
                                    </button>
                                    <span
                                        v-if="p.pago.estado === 'ANULADO'"
                                        class="px-1.5"
                                        >Anulado</span
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </DialogoFormulario>

    <ConfirmarAccion
        v-model:abierto="confirmandoAnulacion"
        titulo="Anular pago"
        texto-confirmar="Anular pago"
        destructivo
        :procesando="procesandoAnulacion"
        @confirmar="anularPago"
    >
        Se anulará el pago {{ anulando?.pago.numero }} por {{ simbolo }}
        {{ num(anulando?.monto ?? 0) }} y el importe volverá al saldo del
        comprobante.
    </ConfirmarAccion>

    <VistaPreviaPdf
        v-model:abierto="pdfAbierto"
        :titulo="`Constancia de pago ${pdf?.numero ?? ''}`"
        :url="pdf?.url ?? null"
    />
</template>
