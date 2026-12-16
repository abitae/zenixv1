<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { CalendarClock, CheckCircle2, Lock, MapPin, Send } from '@lucide/vue';
import { computed } from 'vue';
import CotizacionPortalController from '@/actions/App/Http/Controllers/Portal/CotizacionPortalController';
import { CONDICIONES_PAGO } from '@/components/compras/requerimientos';
import type { LineaCotizacion } from '@/components/compras/requerimientos';
import { Campo } from '@/components/maestros';
import CampoSelect from '@/components/maestros/CampoSelect.vue';
import { subtotalLinea } from '@/components/portal/cotizacion';
import type {
    DatosCotizacionPortal,
    ItemPortal,
} from '@/components/portal/cotizacion';
import LineaPortal from '@/components/portal/LineaPortal.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { fecha, num } from '@/lib/formato';

const props = defineProps<{
    token: string;
    empresa: {
        nombre: string | null;
        razon_social: string | null;
        ruc: string | null;
        telefono: string | null;
        email: string | null;
        logo: string | null;
    };
    proveedor: {
        numero_documento: string;
        razon_social: string;
        moneda_id: number | null;
        dias_credito: number;
    };
    requerimiento: {
        numero: string;
        fecha: string;
        fecha_limite: string | null;
        observacion: string | null;
        entrega: { nombre: string; direccion: string | null } | null;
        items: ItemPortal[];
    };
    cotizacion:
        | (Omit<DatosCotizacionPortal, 'lineas'> & {
              actualizada: string | null;
              lineas: LineaCotizacion[];
          })
        | null;
    monedas: { id: number; codigo: string; simbolo: string; nombre: string }[];
    igv: number;
    abierto: boolean;
    cerrado_motivo: string | null;
}>();

/* Valores iniciales: la cotización ya enviada, o una propuesta con lo solicitado */
const condicionInicial = () => {
    const credito = `CREDITO_${props.proveedor.dias_credito}`;

    return CONDICIONES_PAGO.some((c) => c.value === credito)
        ? credito
        : 'CONTADO';
};
const guardadas = new Map(
    (props.cotizacion?.lineas ?? []).map((l) => [l.solicitud_detalle_id, l]),
);

const form = useForm<DatosCotizacionPortal>({
    numero_proveedor: props.cotizacion?.numero_proveedor ?? null,
    valida_hasta: props.cotizacion?.valida_hasta ?? null,
    moneda_id:
        props.cotizacion?.moneda_id ??
        props.proveedor.moneda_id ??
        props.monedas[0]?.id ??
        null,
    condicion_pago: props.cotizacion?.condicion_pago ?? condicionInicial(),
    dias_entrega: props.cotizacion?.dias_entrega ?? null,
    lineas: props.requerimiento.items.map(
        (i): LineaCotizacion =>
            guardadas.get(i.id) ?? {
                solicitud_detalle_id: i.id,
                disponible: true,
                producto_presentacion_id: i.presentacion_id,
                cantidad_ofertada: i.cantidad,
                precio_unitario: null,
                descuento_porcentaje: null,
                bonificacion: null,
                fecha_vencimiento_ofertada: null,
                dias_entrega: null,
            },
    ),
});

const simbolo = computed(
    () => props.monedas.find((m) => m.id === form.moneda_id)?.simbolo ?? '',
);
const subtotal = computed(() =>
    form.lineas.reduce((t, l) => t + subtotalLinea(l), 0),
);
const ofertados = computed(
    () => form.lineas.filter((l) => l.disponible).length,
);
const errores = computed(
    () => form.errors as Record<string, string | undefined>,
);
const cantidadErrores = computed(() => Object.keys(form.errors).length);

const enviadaEl = computed(() =>
    props.cotizacion?.actualizada
        ? new Date(props.cotizacion.actualizada).toLocaleString('es-PE', {
              dateStyle: 'long',
              timeStyle: 'short',
          })
        : null,
);

const enviar = () =>
    form.submit(CotizacionPortalController.guardar(props.token), {
        preserveScroll: true,
        onError: () => window.scrollTo({ top: 0, behavior: 'smooth' }),
    });
</script>

<template>
    <Head :title="`Cotización ${requerimiento.numero}`" />

    <div class="grid gap-4">
        <!-- Encabezado -->
        <section class="rounded-lg border bg-card p-4 shadow-xs sm:p-5">
            <div
                class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
            >
                <div class="flex items-center gap-3">
                    <img
                        v-if="empresa.logo"
                        :src="empresa.logo"
                        :alt="empresa.nombre ?? ''"
                        class="h-12 w-auto max-w-40 object-contain"
                    />
                    <div>
                        <div class="text-lg leading-tight font-bold">
                            {{ empresa.nombre }}
                        </div>
                        <div class="text-xs text-muted-foreground">
                            {{ empresa.razon_social }} · RUC {{ empresa.ruc }}
                        </div>
                    </div>
                </div>
                <div
                    class="rounded-md border px-3 py-2 text-center sm:min-w-48"
                >
                    <div
                        class="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Solicitud de cotización
                    </div>
                    <div class="font-mono text-base font-bold">
                        {{ requerimiento.numero }}
                    </div>
                </div>
            </div>

            <div
                class="mt-4 grid gap-3 border-t pt-4 text-sm sm:grid-cols-2 lg:grid-cols-4"
            >
                <div>
                    <div class="text-xs text-muted-foreground">Proveedor</div>
                    <div class="font-medium">{{ proveedor.razon_social }}</div>
                    <div class="font-mono text-xs text-muted-foreground">
                        RUC {{ proveedor.numero_documento }}
                    </div>
                </div>
                <div>
                    <div class="text-xs text-muted-foreground">Fecha</div>
                    <div>{{ fecha(requerimiento.fecha) }}</div>
                </div>
                <div>
                    <div class="text-xs text-muted-foreground">
                        Responder hasta
                    </div>
                    <div class="flex items-center gap-1.5 font-medium">
                        <CalendarClock class="size-3.5 text-muted-foreground" />
                        {{
                            requerimiento.fecha_limite
                                ? fecha(requerimiento.fecha_limite)
                                : 'Sin fecha límite'
                        }}
                    </div>
                </div>
                <div v-if="requerimiento.entrega">
                    <div class="text-xs text-muted-foreground">Entregar en</div>
                    <div class="flex items-start gap-1.5">
                        <MapPin
                            class="mt-0.5 size-3.5 shrink-0 text-muted-foreground"
                        />
                        <span
                            >{{ requerimiento.entrega.nombre }}
                            <span
                                v-if="requerimiento.entrega.direccion"
                                class="block text-xs text-muted-foreground"
                                >{{ requerimiento.entrega.direccion }}</span
                            ></span
                        >
                    </div>
                </div>
            </div>
            <p
                v-if="requerimiento.observacion"
                class="mt-3 rounded-md bg-muted/60 px-3 py-2 text-sm"
            >
                {{ requerimiento.observacion }}
            </p>
        </section>

        <!-- Estado -->
        <div
            v-if="!abierto"
            class="flex items-start gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
        >
            <Lock class="mt-0.5 size-4 shrink-0" />
            <div>
                <div class="font-medium">{{ cerrado_motivo }}</div>
                <div v-if="cotizacion" class="text-xs opacity-80">
                    Abajo puede consultar la cotización que envió.
                </div>
            </div>
        </div>
        <div
            v-else-if="enviadaEl"
            class="flex items-start gap-3 rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200"
        >
            <CheckCircle2 class="mt-0.5 size-4 shrink-0" />
            <div>
                <div class="font-medium">
                    Recibimos su cotización ({{ enviadaEl }}).
                </div>
                <div class="text-xs opacity-80">
                    Puede corregirla y volver a enviarla mientras no se
                    adjudique.
                </div>
            </div>
        </div>
        <div
            v-if="cantidadErrores"
            class="rounded-lg border border-destructive/30 bg-destructive/5 px-4 py-3 text-sm text-destructive"
        >
            <div class="font-medium">
                {{ errores.estado ?? 'Revise los datos marcados en rojo.' }}
            </div>
            <div v-if="errores.lineas" class="text-xs">
                {{ errores.lineas }}
            </div>
        </div>

        <form @submit.prevent="enviar">
            <fieldset
                :disabled="!abierto || form.processing"
                class="grid gap-4"
            >
                <!-- Condiciones comerciales -->
                <section class="rounded-lg border bg-card p-4 shadow-xs sm:p-5">
                    <h2 class="mb-3 text-sm font-semibold">
                        Condiciones de su oferta
                    </h2>
                    <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
                        <Campo
                            label="Moneda"
                            requerido
                            :error="form.errors.moneda_id"
                        >
                            <CampoSelect
                                v-model="form.moneda_id"
                                :opciones="
                                    monedas.map((m) => ({
                                        value: m.id,
                                        label: `${m.codigo} · ${m.nombre}`,
                                    }))
                                "
                            />
                        </Campo>
                        <Campo
                            label="Condición de pago"
                            :error="form.errors.condicion_pago"
                        >
                            <CampoSelect
                                v-model="form.condicion_pago"
                                :opciones="CONDICIONES_PAGO"
                            />
                        </Campo>
                        <Campo
                            label="Plazo de entrega (días)"
                            :error="form.errors.dias_entrega"
                        >
                            <Input
                                v-model="form.dias_entrega"
                                type="number"
                                min="0"
                                inputmode="numeric"
                            />
                        </Campo>
                        <Campo
                            label="Oferta válida hasta"
                            :error="form.errors.valida_hasta"
                        >
                            <Input v-model="form.valida_hasta" type="date" />
                        </Campo>
                        <Campo
                            label="N° de su cotización"
                            :error="form.errors.numero_proveedor"
                            class="col-span-2 lg:col-span-1"
                        >
                            <Input
                                v-model="form.numero_proveedor"
                                maxlength="30"
                                placeholder="Opcional"
                            />
                        </Campo>
                    </div>
                </section>

                <!-- Productos -->
                <section class="grid gap-2">
                    <div class="flex items-end justify-between px-1">
                        <h2 class="text-sm font-semibold">
                            Productos solicitados ({{
                                requerimiento.items.length
                            }})
                        </h2>
                        <span class="text-xs text-muted-foreground"
                            >Precios sin IGV</span
                        >
                    </div>
                    <LineaPortal
                        v-for="(item, i) in requerimiento.items"
                        :key="item.id"
                        :form="form"
                        :indice="i"
                        :item="item"
                        :simbolo="simbolo"
                    />
                </section>

                <!-- Totales y envío -->
                <section
                    class="sticky bottom-0 z-10 -mx-3 border-t bg-card/95 px-4 py-3 shadow-[0_-4px_12px_-6px_rgb(0_0_0/0.15)] backdrop-blur sm:mx-0 sm:rounded-lg sm:border"
                >
                    <div
                        class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="text-xs text-muted-foreground">
                            Cotiza {{ ofertados }} de
                            {{ form.lineas.length }} productos
                        </div>
                        <div class="flex items-center gap-5">
                            <dl
                                class="grid grid-cols-[auto_auto] gap-x-3 text-right text-xs tabular-nums"
                            >
                                <dt class="text-muted-foreground">Subtotal</dt>
                                <dd>{{ simbolo }} {{ num(subtotal) }}</dd>
                                <dt class="text-muted-foreground">
                                    IGV {{ num(igv, 0) }}%
                                </dt>
                                <dd>
                                    {{ simbolo }}
                                    {{ num((subtotal * igv) / 100) }}
                                </dd>
                                <dt class="font-semibold">Total</dt>
                                <dd class="text-sm font-bold">
                                    {{ simbolo }}
                                    {{ num(subtotal * (1 + igv / 100)) }}
                                </dd>
                            </dl>
                            <Button
                                v-if="abierto"
                                type="submit"
                                :disabled="form.processing || !ofertados"
                            >
                                <Spinner v-if="form.processing" />
                                <Send v-else />
                                {{
                                    cotizacion
                                        ? 'Actualizar cotización'
                                        : 'Enviar cotización'
                                }}
                            </Button>
                        </div>
                    </div>
                </section>
            </fieldset>
        </form>

        <p class="pb-4 text-center text-xs text-muted-foreground">
            Este enlace es personal para {{ proveedor.razon_social }}.
            Consultas:
            {{ [empresa.telefono, empresa.email].filter(Boolean).join(' · ') }}
        </p>
    </div>
</template>
