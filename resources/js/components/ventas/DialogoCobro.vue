<script setup lang="ts">
import { puede } from '@/lib/permisos';
import { router, useForm } from '@inertiajs/vue3';
import { Printer } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import CuentaCobrarController from '@/actions/App/Http/Controllers/Ventas/CuentaCobrarController';
import {
    Campo,
    CampoSelect,
    ConfirmarAccion,
    DialogoFormulario,
} from '@/components/maestros';
import VistaPreviaPdf from '@/components/VistaPreviaPdf.vue';
import { Input } from '@/components/ui/input';
import { fecha, num } from '@/lib/formato';
import { hoy as hoyLocal } from './ventas';

export type CobroAplicado = {
    id: number;
    monto: string;
    cobro: {
        id: number;
        numero: string;
        fecha: string;
        referencia: string | null;
        estado: 'REGISTRADO' | 'ANULADO';
        metodo_pago: { id: number; nombre: string } | null;
    };
};

export type CuentaPorCobrar = {
    id: number;
    numero_completo: string;
    total: string;
    saldo: string;
    estado_pago: string;
    cliente: { id: number; razon_social: string } | null;
    moneda: { id: number; codigo: string; simbolo: string } | null;
    cobros_aplicados: CobroAplicado[];
};

const props = defineProps<{
    cuenta: CuentaPorCobrar | null;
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
const simbolo = computed(() => props.cuenta?.moneda?.simbolo ?? '');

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
    form.submit(CuentaCobrarController.cobrar(props.cuenta.id), {
        preserveScroll: true,
        onSuccess: () => (abierto.value = false),
    });
};

/* Anulación de cobros ya registrados, con el mismo diálogo de confirmación del resto del sistema */
const anulando = ref<CobroAplicado | null>(null);
const confirmandoAnulacion = ref(false);
const procesandoAnulacion = ref(false);
const pedirAnulacion = (p: CobroAplicado) => {
    anulando.value = p;
    confirmandoAnulacion.value = true;
};
const anularCobro = () => {
    if (!anulando.value) {
        return;
    }
    router.post(
        CuentaCobrarController.anularCobro(anulando.value.cobro.id).url,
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

/* Recibo del cobro en PDF */
const pdf = ref<{ numero: string; url: string } | null>(null);
const pdfAbierto = ref(false);
const verConstancia = (p: CobroAplicado) => {
    pdf.value = {
        numero: p.cobro.numero,
        url: CuentaCobrarController.cobroPdf(p.cobro.id).url,
    };
    pdfAbierto.value = true;
};
</script>

<template>
    <DialogoFormulario
        v-model:abierto="abierto"
        :titulo="saldo > 0 ? 'Registrar cobro' : 'Cobros del comprobante'"
        :descripcion="
            cuenta
                ? `${cuenta.numero_completo} · ${cuenta.cliente?.razon_social ?? ''}`
                : ''
        "
        :procesando="form.processing"
        :con-guardar="puede('ventas.cuentas_cobrar.cobrar') && saldo > 0"
        :texto-guardar="
            cancela ? 'Cobrar saldo total' : 'Registrar cobro a cuenta'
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
                    <p class="text-xs text-muted-foreground">Cobrado</p>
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
                v-if="puede('ventas.cuentas_cobrar.cobrar') && saldo > 0"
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
                    label="Medio de pago"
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
                        ? 'Con este cobro el comprobante queda cancelado.'
                        : `Cobro a cuenta: quedará un saldo de ${simbolo} ${num(saldoFinal)}.`
                }}
            </p>

            <div v-if="cuenta.cobros_aplicados.length" class="grid gap-1.5">
                <p class="text-xs font-medium text-muted-foreground">
                    Cobros registrados
                </p>
                <div class="overflow-hidden rounded-md border">
                    <table class="w-full text-xs">
                        <tbody>
                            <tr
                                v-for="p in cuenta.cobros_aplicados"
                                :key="p.id"
                                class="border-t first:border-t-0"
                                :class="{
                                    'text-muted-foreground line-through':
                                        p.cobro.estado === 'ANULADO',
                                }"
                            >
                                <td class="px-2.5 py-1.5 font-mono">
                                    {{ p.cobro.numero }}
                                </td>
                                <td class="px-2.5 py-1.5">
                                    {{ fecha(p.cobro.fecha) }}
                                </td>
                                <td class="px-2.5 py-1.5">
                                    {{ p.cobro.metodo_pago?.nombre ?? '—' }}
                                    <span v-if="p.cobro.referencia"
                                        >· {{ p.cobro.referencia }}</span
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
                                        v-if="
                                            puede(
                                                'ventas.cuentas_cobrar.exportar',
                                            )
                                        "
                                        type="button"
                                        class="inline-flex size-6 items-center justify-center rounded align-middle text-muted-foreground hover:bg-accent hover:text-foreground"
                                        title="Ver recibo"
                                        :aria-label="`Ver recibo del cobro ${p.cobro.numero}`"
                                        @click="verConstancia(p)"
                                    >
                                        <Printer class="size-3.5" />
                                    </button>
                                    <button
                                        v-if="
                                            puede(
                                                'ventas.cuentas_cobrar.anular',
                                            ) && p.cobro.estado !== 'ANULADO'
                                        "
                                        type="button"
                                        class="rounded px-1.5 py-0.5 font-medium text-destructive hover:bg-destructive/10 disabled:opacity-50"
                                        :disabled="procesandoAnulacion"
                                        @click="pedirAnulacion(p)"
                                    >
                                        Anular
                                    </button>
                                    <span
                                        v-if="p.cobro.estado === 'ANULADO'"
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
        titulo="Anular cobro"
        texto-confirmar="Anular cobro"
        destructivo
        :procesando="procesandoAnulacion"
        @confirmar="anularCobro"
    >
        Se anulará el cobro {{ anulando?.cobro.numero }} por {{ simbolo }}
        {{ num(anulando?.monto ?? 0) }} y el importe volverá al saldo del
        comprobante.
    </ConfirmarAccion>

    <VistaPreviaPdf
        v-model:abierto="pdfAbierto"
        :titulo="`Recibo de cobro ${pdf?.numero ?? ''}`"
        :url="pdf?.url ?? null"
    />
</template>
