<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { BadgePercent, Check, Trash2, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import ComisionController from '@/actions/App/Http/Controllers/Ventas/ComisionController';
import ComprobanteVentaController from '@/actions/App/Http/Controllers/Ventas/ComprobanteVentaController';
import { Campo, ConfirmarAccion, Etiqueta } from '@/components/maestros';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { hoy } from '@/components/ventas/ventas';
import { fecha, num } from '@/lib/formato';

type Linea = {
    id: number;
    base_calculo: string;
    porcentaje: string;
    monto: string;
    estado: string;
    cobro_aplicacion_id: number | null;
    comprobante: string | null;
    venta_id: number;
    nota: boolean;
    cliente: string | null;
    producto: string | null;
    fecha: string;
};

const props = defineProps<{
    liquidacion: {
        id: number;
        numero: string;
        periodo_desde: string;
        periodo_hasta: string;
        total_ventas: string;
        total_comision: string;
        ajustes: string;
        total_pagar: string;
        estado: 'BORRADOR' | 'APROBADA' | 'PAGADA';
        fecha_pago: string | null;
        vendedor: {
            codigo: string;
            nombres: string;
            base_comision: string;
            comision_porcentaje: string;
        };
        usuario: { name: string } | null;
        comisiones: Linea[];
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Ventas' },
            { title: 'Comisiones', href: ComisionController.index().url },
            { title: 'Liquidación' },
        ],
    },
});

const l = computed(() => props.liquidacion);
const ESTADOS = {
    BORRADOR: { label: 'Borrador', tono: 'gris' as const },
    APROBADA: { label: 'Aprobada', tono: 'azul' as const },
    PAGADA: { label: 'Pagada', tono: 'verde' as const },
};
const BASES: Record<string, string> = {
    VENTA_NETA: 'venta neta (sin IGV)',
    UTILIDAD: 'utilidad (venta − costo)',
    COBRADO: 'monto cobrado (sin IGV)',
};

const ajustes = useForm({
    ajustes: Number(l.value.ajustes) as number | string,
});
const guardarAjustes = () =>
    ajustes.submit(ComisionController.ajustar(l.value.id), {
        preserveScroll: true,
    });

type Accion = 'aprobar' | 'pagar' | 'descartar';
const accion = ref<Accion | null>(null);
const fechaPago = ref(hoy());
const error = ref('');
const procesando = ref(false);
const confirmando = computed({
    get: () => accion.value !== null,
    set: (v) => !v && (accion.value = null),
});
const textos = computed(
    () =>
        ({
            aprobar: {
                titulo: '¿Aprobar la liquidación?',
                boton: 'Aprobar',
                texto: 'Las comisiones incluidas quedan liquidadas y ya no se pueden ajustar.',
            },
            pagar: {
                titulo: '¿Registrar el pago?',
                boton: 'Registrar pago',
                texto: `Se registrará el pago de S/ ${num(l.value.total_pagar)} a ${l.value.vendedor.nombres}.`,
            },
            descartar: {
                titulo: '¿Descartar la liquidación?',
                boton: 'Descartar',
                texto: 'Se elimina el borrador y sus comisiones vuelven a quedar pendientes.',
            },
        })[accion.value ?? 'aprobar'],
);
const confirmar = () => {
    const id = l.value.id;
    const ruta = {
        aprobar: () => ComisionController.aprobar(id),
        pagar: () => ComisionController.pagar(id),
        descartar: () => ComisionController.descartar(id),
    }[accion.value!]();
    router.visit(ruta, {
        data: accion.value === 'pagar' ? { fecha_pago: fechaPago.value } : {},
        preserveScroll: true,
        onStart: () => (procesando.value = true),
        onError: (e) => (error.value = e.fecha_pago ?? e.estado ?? ''),
        onSuccess: () => (accion.value = null),
        onFinish: () => (procesando.value = false),
    });
};
const abrir = (a: Accion) => {
    error.value = '';
    accion.value = a;
};
</script>

<template>
    <Head :title="`Liquidación ${l.numero}`" />
    <div class="flex flex-1 flex-col gap-3 p-3 md:p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex items-start gap-2.5">
                <div
                    class="flex size-9 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                >
                    <BadgePercent class="size-4" />
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <h1
                            class="font-mono text-base font-semibold tracking-tight"
                        >
                            {{ l.numero }}
                        </h1>
                        <Etiqueta :tono="ESTADOS[l.estado].tono">{{
                            ESTADOS[l.estado].label
                        }}</Etiqueta>
                    </div>
                    <p class="text-sm font-medium">
                        {{ l.vendedor.codigo }} · {{ l.vendedor.nombres }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Periodo {{ fecha(l.periodo_desde) }} –
                        {{ fecha(l.periodo_hasta) }} · base
                        {{
                            BASES[l.vendedor.base_comision] ??
                            l.vendedor.base_comision
                        }}
                        <template v-if="l.fecha_pago">
                            · pagada el {{ fecha(l.fecha_pago) }}</template
                        >
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="puedeActual('liquidar') && l.estado === 'BORRADOR'"
                    variant="ghost"
                    size="sm"
                    class="text-destructive"
                    @click="abrir('descartar')"
                >
                    <Trash2 /> Descartar
                </Button>
                <Button
                    v-if="puedeActual('aprobar') && l.estado === 'BORRADOR'"
                    size="sm"
                    @click="abrir('aprobar')"
                >
                    <Check /> Aprobar
                </Button>
                <Button
                    v-if="puedeActual('pagar') && l.estado === 'APROBADA'"
                    size="sm"
                    @click="abrir('pagar')"
                >
                    <Wallet /> Registrar pago
                </Button>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-4">
            <div class="rounded-lg border bg-card p-3 shadow-xs">
                <p class="text-xs text-muted-foreground">Base de cálculo</p>
                <p class="font-semibold tabular-nums">
                    S/ {{ num(l.total_ventas) }}
                </p>
            </div>
            <div class="rounded-lg border bg-card p-3 shadow-xs">
                <p class="text-xs text-muted-foreground">Comisiones</p>
                <p class="font-semibold tabular-nums">
                    S/ {{ num(l.total_comision) }}
                </p>
            </div>
            <div class="rounded-lg border bg-card p-3 shadow-xs">
                <p class="text-xs text-muted-foreground">
                    Ajustes (bonos o descuentos)
                </p>
                <form
                    v-if="puedeActual('liquidar') && l.estado === 'BORRADOR'"
                    class="mt-1 flex gap-1.5"
                    @submit.prevent="guardarAjustes"
                >
                    <Input
                        v-model="ajustes.ajustes"
                        type="number"
                        step="0.01"
                        class="h-7 text-right"
                        aria-label="Ajustes"
                        :aria-invalid="!!ajustes.errors.ajustes"
                    />
                    <Button
                        type="submit"
                        size="sm"
                        variant="outline"
                        class="h-7"
                        :disabled="ajustes.processing || !ajustes.isDirty"
                        >Aplicar</Button
                    >
                </form>
                <p v-else class="font-semibold tabular-nums">
                    S/ {{ num(l.ajustes) }}
                </p>
                <p
                    v-if="ajustes.errors.ajustes"
                    class="text-[11px] text-destructive"
                >
                    {{ ajustes.errors.ajustes }}
                </p>
            </div>
            <div class="rounded-lg border bg-primary/5 p-3 shadow-xs">
                <p class="text-xs text-muted-foreground">Total a pagar</p>
                <p class="text-lg font-semibold tabular-nums">
                    S/ {{ num(l.total_pagar) }}
                </p>
            </div>
        </div>

        <section class="overflow-hidden rounded-lg border bg-card shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-sm">
                    <thead
                        class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="w-24 px-2 py-1.5 text-left">Fecha</th>
                            <th class="w-36 px-2 py-1.5 text-left">
                                Comprobante
                            </th>
                            <th class="px-2 py-1.5 text-left">
                                Cliente · producto
                            </th>
                            <th class="w-28 px-2 py-1.5 text-right">Base</th>
                            <th class="w-16 px-2 py-1.5 text-right">%</th>
                            <th class="w-28 px-2 py-1.5 text-right">
                                Comisión
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="c in l.comisiones"
                            :key="c.id"
                            class="border-t"
                        >
                            <td class="px-2 py-1.5">{{ fecha(c.fecha) }}</td>
                            <td class="px-2 py-1.5">
                                <Link
                                    :href="
                                        ComprobanteVentaController.show(
                                            c.venta_id,
                                        )
                                    "
                                    class="font-mono text-xs hover:underline"
                                    >{{ c.comprobante }}</Link
                                >
                                <span
                                    v-if="c.cobro_aplicacion_id"
                                    class="ml-1 text-[11px] text-muted-foreground"
                                    >(cobro)</span
                                >
                            </td>
                            <td class="px-2 py-1.5 text-xs">
                                {{ c.cliente }} ·
                                <span class="text-muted-foreground">{{
                                    c.producto
                                }}</span>
                            </td>
                            <td class="px-2 py-1.5 text-right tabular-nums">
                                {{ num(c.base_calculo) }}
                            </td>
                            <td class="px-2 py-1.5 text-right tabular-nums">
                                {{ num(c.porcentaje) }}
                            </td>
                            <td
                                class="px-2 py-1.5 text-right font-medium tabular-nums"
                                :class="{
                                    'text-destructive': Number(c.monto) < 0,
                                }"
                            >
                                {{ num(c.monto) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
        <p class="px-1 text-[11px] text-muted-foreground">
            Los importes negativos son ajustes por anulaciones o notas de
            crédito de comisiones ya liquidadas.
        </p>
    </div>

    <ConfirmarAccion
        v-model:abierto="confirmando"
        :titulo="textos.titulo"
        :texto-confirmar="textos.boton"
        :destructivo="accion === 'descartar'"
        :procesando="procesando"
        @confirmar="confirmar"
    >
        {{ textos.texto }}
        <template v-if="accion === 'pagar' || error" #extra>
            <Campo
                v-if="accion === 'pagar'"
                label="Fecha de pago"
                requerido
                :error="error"
            >
                <Input v-model="fechaPago" type="date" />
            </Campo>
            <p v-else class="text-xs text-destructive">{{ error }}</p>
        </template>
    </ConfirmarAccion>
</template>
