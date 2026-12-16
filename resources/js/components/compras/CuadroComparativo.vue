<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { router, useForm } from '@inertiajs/vue3';
import {
    Award,
    Check,
    Eraser,
    RotateCcw,
    Save,
    Sparkles,
    TriangleAlert,
} from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import CotizacionCompraController from '@/actions/App/Http/Controllers/Compras/CotizacionCompraController';
import { ConfirmarAccion } from '@/components/maestros';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { cant, fecha, num } from '@/lib/formato';
import { condicionPago } from './requerimientos';
import type {
    Cotizacion,
    ItemRequerimiento,
    Oferta,
    Requerimiento,
} from './requerimientos';

const props = defineProps<{ requerimiento: Requerimiento }>();

const editable = computed(
    () =>
        puedeActual('adjudicar') &&
        props.requerimiento.estado === 'EN_EVALUACION',
);
const adjudicado = computed(() => props.requerimiento.estado === 'ADJUDICADA');
const cotizaciones = computed(() => props.requerimiento.cotizaciones);
const items = computed(() => props.requerimiento.detalles);

/* ------------------------------------------------ Índices */

const porProveedor = computed(
    () =>
        new Map(
            cotizaciones.value.map((c) => [
                c.id,
                new Map(c.detalles.map((o) => [o.solicitud_detalle_id, o])),
            ]),
        ),
);
const ofertaDe = (c: Cotizacion, item: ItemRequerimiento) => {
    const oferta = porProveedor.value.get(c.id)?.get(item.id);
    return oferta?.disponible && oferta.precio_efectivo !== null
        ? oferta
        : undefined;
};

const cotizacionDeOferta = computed(() => {
    const mapa = new Map<number, Cotizacion>();
    cotizaciones.value.forEach((c) =>
        c.detalles.forEach((d) => mapa.set(d.id, c)),
    );

    return mapa;
});

const comparacion = computed(
    () =>
        new Map(
            items.value.map((item) => {
                const ofertas = cotizaciones.value
                    .map((c) => ofertaDe(c, item))
                    .filter((o): o is Oferta => !!o);
                const precios = ofertas.map((o) => Number(o.precio_efectivo));
                return [
                    item.id,
                    {
                        ofertas,
                        min: precios.length ? Math.min(...precios) : null,
                        max: precios.length ? Math.max(...precios) : null,
                    },
                ];
            }),
        ),
);
const ofertasDe = (item: ItemRequerimiento) =>
    comparacion.value.get(item.id)?.ofertas ?? [];
const minimoDe = (item: ItemRequerimiento) =>
    comparacion.value.get(item.id)?.min ?? null;
const maximoDe = (item: ItemRequerimiento) =>
    comparacion.value.get(item.id)?.max ?? null;
const esMejor = (item: ItemRequerimiento, oferta: Oferta) =>
    Number(oferta.precio_efectivo) <= (minimoDe(item) ?? Infinity) + 1e-6;

/* ------------------------------------------------ Selección (local hasta guardar) */

type Seleccion = { oferta: number | null; motivo: string };
const seleccion = reactive<Record<number, Seleccion>>({});

const cargarDesdeServidor = () => {
    items.value.forEach((item) => {
        const ganadora = ofertasDe(item).find((o) => o.seleccionado);
        seleccion[item.id] = {
            oferta: ganadora?.id ?? null,
            motivo: ganadora?.motivo_seleccion ?? '',
        };
    });
};
cargarDesdeServidor();

const elegir = (item: ItemRequerimiento, oferta: Oferta) => {
    if (!editable.value) {
        return;
    }
    const s = seleccion[item.id];
    s.oferta = s.oferta === oferta.id ? null : oferta.id;
};

const elegirMejores = () =>
    items.value.forEach((item) => {
        const mejor = [...ofertasDe(item)].sort(
            (a, b) => Number(a.precio_efectivo) - Number(b.precio_efectivo),
        )[0];
        seleccion[item.id] = { oferta: mejor?.id ?? null, motivo: '' };
    });

const limpiar = () =>
    items.value.forEach(
        (item) => (seleccion[item.id] = { oferta: null, motivo: '' }),
    );

const ofertaElegida = (item: ItemRequerimiento) => {
    const id = seleccion[item.id]?.oferta;

    return id ? ofertasDe(item).find((o) => o.id === id) : undefined;
};
const requiereMotivo = (item: ItemRequerimiento) => {
    const o = ofertaElegida(item);

    return !!o && !esMejor(item, o);
};

/* ------------------------------------------------ Totales */

/** Importe de una oferta en soles, sin IGV: cantidad × precio × (1 − desc) × TC. */
const importe = (o: Oferta) => {
    const c = cotizacionDeOferta.value.get(o.id);

    return (
        Number(o.cantidad_ofertada) *
        Number(o.precio_unitario) *
        (1 - Number(o.descuento_porcentaje) / 100) *
        Number(c?.tipo_cambio ?? 1)
    );
};

/** Costo de cubrir las unidades pedidas con cierto precio efectivo. */
const unidadesPedidas = (item: ItemRequerimiento) =>
    Number(item.cantidad) * Number(item.presentacion.factor);

const resumen = computed(() => {
    let total = 0;
    let ahorro = 0;
    let elegidos = 0;
    let sinMejor = 0;
    const porProveedor = new Map<number, { items: number; monto: number }>();

    items.value.forEach((item) => {
        const o = ofertaElegida(item);
        if (!o) {
            return;
        }
        elegidos++;
        const c = cotizacionDeOferta.value.get(o.id)!;
        const monto = importe(o);
        total += monto;
        ahorro +=
            ((maximoDe(item) ?? 0) - Number(o.precio_efectivo)) *
            unidadesPedidas(item);
        if (!esMejor(item, o)) {
            sinMejor++;
        }
        const acumulado = porProveedor.get(c.proveedor_id) ?? {
            items: 0,
            monto: 0,
        };
        porProveedor.set(c.proveedor_id, {
            items: acumulado.items + 1,
            monto: acumulado.monto + monto,
        });
    });

    return { total, ahorro, elegidos, sinMejor, porProveedor };
});

const ganadasPor = (c: Cotizacion) =>
    resumen.value.porProveedor.get(c.proveedor_id);
const mejoresDe = (c: Cotizacion) =>
    items.value.filter((item) => {
        const o = ofertaDe(c, item);

        return o && esMejor(item, o);
    }).length;

/** Diferencia porcentual frente al mejor precio del producto. */
const sobreMejor = (item: ItemRequerimiento, o: Oferta) => {
    const min = minimoDe(item);

    return min ? ((Number(o.precio_efectivo) - min) / min) * 100 : 0;
};

const venceProximo = (o: Oferta) => {
    if (!o.fecha_vencimiento_ofertada) {
        return false;
    }
    const meses =
        (new Date(o.fecha_vencimiento_ofertada).getTime() - Date.now()) /
        (1000 * 60 * 60 * 24 * 30);

    return meses < 12;
};

/* ------------------------------------------------ Guardar / reabrir */

const form = useForm({
    selecciones: [] as {
        solicitud_detalle_id: number;
        cotizacion_detalle_id: number | null;
        motivo: string | null;
    }[],
});
const errores = computed(
    () => form.errors as Record<string, string | undefined>,
);
const errorFila = (i: number) =>
    errores.value[`selecciones.${i}.motivo`] ??
    errores.value[`selecciones.${i}.cotizacion_detalle_id`];

const guardar = () => {
    form.selecciones = items.value.map((item) => ({
        solicitud_detalle_id: item.id,
        cotizacion_detalle_id: seleccion[item.id]?.oferta ?? null,
        motivo: seleccion[item.id]?.motivo || null,
    }));
    form.submit(CotizacionCompraController.adjudicar(props.requerimiento.id), {
        preserveScroll: true,
        onSuccess: cargarDesdeServidor,
    });
};

const confirmarReabrir = ref(false);
const reabriendo = ref(false);
const reabrir = () =>
    router.visit(CotizacionCompraController.reabrir(props.requerimiento.id), {
        preserveScroll: true,
        onStart: () => (reabriendo.value = true),
        onFinish: () => {
            reabriendo.value = false;
            confirmarReabrir.value = false;
        },
        onSuccess: cargarDesdeServidor,
    });
</script>

<template>
    <div class="grid gap-3">
        <div
            v-if="!cotizaciones.length"
            class="rounded-lg border border-dashed px-4 py-12 text-center text-sm text-muted-foreground"
        >
            Aún no hay cotizaciones registradas. Cuando registres al menos una,
            aquí podrás compararlas producto por producto.
        </div>

        <template v-else>
            <!-- Barra de acciones -->
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-xs text-muted-foreground">
                    Precios comparados por
                    <strong class="text-foreground"
                        >unidad mínima en soles</strong
                    >, ya aplicados descuento, bonificación y tipo de cambio.
                    <template v-if="editable"
                        >Haz clic en una celda para elegir la oferta
                        ganadora.</template
                    >
                </p>
                <div class="flex flex-wrap gap-2">
                    <template v-if="editable">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="elegirMejores"
                        >
                            <Sparkles /> Elegir mejores precios
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="limpiar"
                            ><Eraser /> Limpiar</Button
                        >
                        <Button
                            type="button"
                            size="sm"
                            :disabled="form.processing"
                            @click="guardar"
                        >
                            <Spinner v-if="form.processing" />
                            <Save v-else />
                            Guardar adjudicación
                        </Button>
                    </template>
                    <Button
                        v-else-if="
                            puedeActual('reabrir') &&
                            adjudicado &&
                            !requerimiento.ordenes_count
                        "
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="confirmarReabrir = true"
                    >
                        <RotateCcw /> Reabrir evaluación
                    </Button>
                </div>
            </div>

            <!-- Matriz -->
            <div
                class="max-h-[65vh] overflow-auto rounded-lg border bg-card shadow-xs"
            >
                <table class="w-full border-collapse text-sm">
                    <thead class="sticky top-0 z-20 bg-muted">
                        <tr class="bg-muted/50 align-bottom">
                            <th
                                class="sticky left-0 z-10 min-w-64 border-r bg-muted px-3 py-2 text-left text-[11px] font-semibold text-muted-foreground uppercase"
                            >
                                Producto
                            </th>
                            <th
                                v-for="c in cotizaciones"
                                :key="c.id"
                                class="min-w-44 border-r px-3 py-2 text-left align-top font-normal"
                            >
                                <div
                                    class="line-clamp-2 text-xs leading-tight font-semibold"
                                    :title="c.proveedor.razon_social"
                                >
                                    {{ c.proveedor.razon_social }}
                                </div>
                                <div
                                    class="mt-1 grid gap-0.5 text-[11px] text-muted-foreground"
                                >
                                    <span>
                                        {{ c.moneda.codigo }}
                                        <template
                                            v-if="Number(c.tipo_cambio) !== 1"
                                            >· TC
                                            {{
                                                num(c.tipo_cambio, 3)
                                            }}</template
                                        >
                                        · {{ condicionPago(c.condicion_pago) }}
                                    </span>
                                    <span>
                                        Entrega {{ c.dias_entrega ?? '—' }} d ·
                                        Válida {{ fecha(c.valida_hasta) }}
                                    </span>
                                    <span
                                        class="font-medium text-foreground tabular-nums"
                                    >
                                        Total {{ c.moneda.simbolo }}
                                        {{ num(c.total) }}
                                    </span>
                                    <span class="flex items-center gap-1">
                                        <Award
                                            class="size-3 text-emerald-600"
                                        />
                                        {{ mejoresDe(c) }} mejor(es) precio(s)
                                    </span>
                                </div>
                            </th>
                            <th
                                class="min-w-56 px-3 py-2 text-left text-[11px] font-semibold text-muted-foreground uppercase"
                            >
                                Elección
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(item, i) in items"
                            :key="item.id"
                            class="border-t align-top"
                        >
                            <th
                                class="sticky left-0 z-10 border-r bg-card px-3 py-2 text-left font-normal"
                            >
                                <div class="font-medium">
                                    {{ item.producto.nombre }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ cant(item.cantidad) }}
                                    {{ item.presentacion.nombre }}
                                    <template
                                        v-if="
                                            Number(item.presentacion.factor) !==
                                            1
                                        "
                                    >
                                        ({{ cant(unidadesPedidas(item)) }} und.)
                                    </template>
                                </div>
                            </th>

                            <td
                                v-for="c in cotizaciones"
                                :key="c.id"
                                class="border-r p-1"
                            >
                                <template
                                    v-for="o in [ofertaDe(c, item)]"
                                    :key="o?.id ?? 'x'"
                                >
                                    <button
                                        v-if="o"
                                        type="button"
                                        class="relative w-full rounded-md border px-2 py-1.5 text-left transition-colors"
                                        :class="[
                                            seleccion[item.id]?.oferta === o.id
                                                ? 'border-primary bg-primary/10 ring-1 ring-primary'
                                                : esMejor(item, o)
                                                  ? 'border-emerald-500/40 bg-emerald-500/5'
                                                  : 'border-transparent',
                                            editable
                                                ? 'cursor-pointer hover:border-primary/60'
                                                : 'cursor-default',
                                        ]"
                                        :aria-pressed="
                                            seleccion[item.id]?.oferta === o.id
                                        "
                                        :disabled="!editable"
                                        @click="elegir(item, o)"
                                    >
                                        <div
                                            class="flex items-baseline justify-between gap-2"
                                        >
                                            <span
                                                class="text-sm font-semibold tabular-nums"
                                                >S/
                                                {{
                                                    num(o.precio_efectivo, 4)
                                                }}</span
                                            >
                                            <span
                                                v-if="esMejor(item, o)"
                                                class="rounded bg-emerald-600 px-1 text-[10px] font-semibold text-white"
                                                >MEJOR</span
                                            >
                                            <span
                                                v-else
                                                class="text-[10px] text-destructive tabular-nums"
                                                >+{{
                                                    num(sobreMejor(item, o), 1)
                                                }}%</span
                                            >
                                        </div>
                                        <div
                                            class="text-[11px] text-muted-foreground tabular-nums"
                                        >
                                            {{ c.moneda.simbolo }}
                                            {{ num(o.precio_unitario) }} ×
                                            {{ cant(o.cantidad_ofertada) }}
                                            <template
                                                v-if="
                                                    Number(
                                                        o.descuento_porcentaje,
                                                    )
                                                "
                                            >
                                                · −{{
                                                    num(
                                                        o.descuento_porcentaje,
                                                        1,
                                                    )
                                                }}%</template
                                            >
                                            <template
                                                v-if="Number(o.bonificacion)"
                                            >
                                                · +{{
                                                    cant(o.bonificacion)
                                                }}
                                                bonif.</template
                                            >
                                        </div>
                                        <div
                                            class="flex gap-2 text-[11px] text-muted-foreground"
                                        >
                                            <span
                                                v-if="
                                                    o.fecha_vencimiento_ofertada
                                                "
                                                :class="{
                                                    'text-amber-600 dark:text-amber-400':
                                                        venceProximo(o),
                                                }"
                                                >Vence
                                                {{
                                                    fecha(
                                                        o.fecha_vencimiento_ofertada,
                                                    )
                                                }}</span
                                            >
                                            <span v-if="o.dias_entrega !== null"
                                                >{{ o.dias_entrega }} d</span
                                            >
                                        </div>
                                        <Check
                                            v-if="
                                                seleccion[item.id]?.oferta ===
                                                o.id
                                            "
                                            class="absolute right-1 bottom-1 size-3.5 text-primary"
                                        />
                                    </button>
                                    <div
                                        v-else
                                        class="px-2 py-3 text-center text-xs text-muted-foreground"
                                    >
                                        {{
                                            porProveedor.get(c.id)?.get(item.id)
                                                ?.disponible === false
                                                ? 'Sin disponibilidad'
                                                : 'No cotiza'
                                        }}
                                    </div>
                                </template>
                            </td>

                            <td class="px-3 py-2">
                                <template v-if="ofertaElegida(item)">
                                    <div class="text-xs font-medium">
                                        {{
                                            cotizacionDeOferta.get(
                                                ofertaElegida(item)!.id,
                                            )?.proveedor.razon_social
                                        }}
                                    </div>
                                    <div
                                        class="text-[11px] text-muted-foreground tabular-nums"
                                    >
                                        S/
                                        {{ num(importe(ofertaElegida(item)!)) }}
                                        sin IGV
                                    </div>
                                    <div
                                        v-if="requiereMotivo(item)"
                                        class="mt-1"
                                    >
                                        <Input
                                            v-if="editable"
                                            v-model="seleccion[item.id].motivo"
                                            maxlength="255"
                                            placeholder="Motivo: no es el precio más bajo"
                                            class="h-7 text-xs"
                                            :aria-invalid="!!errorFila(i)"
                                        />
                                        <p
                                            v-else
                                            class="flex gap-1 text-[11px] text-amber-700 dark:text-amber-400"
                                        >
                                            <TriangleAlert
                                                class="mt-px size-3 shrink-0"
                                            />
                                            {{
                                                seleccion[item.id].motivo ||
                                                'Sin motivo'
                                            }}
                                        </p>
                                    </div>
                                </template>
                                <span
                                    v-else-if="ofertasDe(item).length"
                                    class="text-xs text-muted-foreground"
                                    >Sin elegir</span
                                >
                                <span v-else class="text-xs text-destructive"
                                    >Ningún proveedor lo cotizó</span
                                >
                                <p
                                    v-if="errorFila(i)"
                                    class="mt-0.5 text-[11px] text-destructive"
                                >
                                    {{ errorFila(i) }}
                                </p>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="border-t bg-muted/40 align-top text-xs">
                            <th
                                class="sticky left-0 z-10 border-r bg-muted px-3 py-2 text-left font-semibold"
                            >
                                Adjudicado por proveedor
                            </th>
                            <td
                                v-for="c in cotizaciones"
                                :key="c.id"
                                class="border-r px-3 py-2 tabular-nums"
                            >
                                <template v-if="ganadasPor(c)">
                                    <div class="font-semibold">
                                        S/ {{ num(ganadasPor(c)!.monto) }}
                                    </div>
                                    <div class="text-muted-foreground">
                                        {{ ganadasPor(c)!.items }} producto(s)
                                    </div>
                                </template>
                                <span v-else class="text-muted-foreground"
                                    >—</span
                                >
                            </td>
                            <td class="px-3 py-2 tabular-nums">
                                <div class="font-semibold">
                                    Total S/ {{ num(resumen.total) }}
                                    <span
                                        class="font-normal text-muted-foreground"
                                        >sin IGV</span
                                    >
                                </div>
                                <div class="text-muted-foreground">
                                    {{ resumen.elegidos }} de
                                    {{ items.length }} productos
                                    <template v-if="resumen.sinMejor">
                                        · {{ resumen.sinMejor }} sin mejor
                                        precio</template
                                    >
                                </div>
                                <div
                                    v-if="resumen.ahorro > 0.005"
                                    class="text-emerald-700 dark:text-emerald-400"
                                >
                                    Ahorro vs. ofertas más caras: S/
                                    {{ num(resumen.ahorro) }}
                                </div>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </template>

        <ConfirmarAccion
            v-model:abierto="confirmarReabrir"
            titulo="¿Reabrir la evaluación?"
            texto-confirmar="Reabrir"
            :procesando="reabriendo"
            @confirmar="reabrir"
        >
            Se deshará la adjudicación actual y podrás volver a elegir las
            ofertas o registrar nuevas cotizaciones.
        </ConfirmarAccion>
    </div>
</template>
