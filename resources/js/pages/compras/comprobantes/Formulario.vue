<script setup lang="ts">
import TotalesComprobante from '@/components/compras/TotalesComprobante.vue';
import SelectorDocumento from '@/components/compras/SelectorDocumento.vue';
import EstadoDocumento from '@/components/compras/EstadoDocumento.vue';
import {
    useTecladoDocumento,
    avanzarLinea,
} from '@/composables/useTecladoDocumento';
import { diasHasta } from '@/components/almacen/inventario';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Lock,
    PackageSearch,
    Receipt,
    Save,
    Split,
    Trash2,
} from '@lucide/vue';
import { useDuplicado } from '@/composables/useDuplicado';
import { computed, ref, watch } from 'vue';
import ComprobanteCompraController from '@/actions/App/Http/Controllers/Compras/ComprobanteCompraController';
import BuscadorProductos from '@/components/compras/BuscadorProductos.vue';
import CampoLote from '@/components/compras/CampoLote.vue';
import type { LoteExistente } from '@/components/compras/CampoLote.vue';
import {
    importeLinea,
    sumarDias,
    TIPOS_REGISTRABLES,
} from '@/components/compras/comprobantes';
import type {
    DatosComprobante,
    LineaComprobante,
} from '@/components/compras/comprobantes';
import { condicionPago, hoyLocal } from '@/components/compras/requerimientos';
import type {
    MonedaOpcion,
    ProductoOpcion,
    ProveedorOpcion,
} from '@/components/compras/requerimientos';
import { Campo, CampoSelect, ConfirmarAccion } from '@/components/maestros';
import { useCambiosSinGuardar } from '@/composables/useCambiosSinGuardar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { cant, fecha, num } from '@/lib/formato';

type OrdenFormulario = {
    id: number;
    numero: string;
    proveedor_id: number;
    almacen_id: number;
    moneda_id: number;
    tipo_cambio: number;
    condicion_pago: string | null;
    items: LineaComprobante[];
};

const props = defineProps<{
    orden: OrdenFormulario | null;
    urlOrdenes: string;
    urlProveedores: string;
    proveedorInicial: ProveedorOpcion | null;
    almacenes: { id: number; codigo: string; nombre: string }[];
    almacenDefecto: number | null;
    monedas: MonedaOpcion[];
    tiposCambio: Record<number, number>;
    igv: number;
    tiposConIgv: string[];
    diasAlertaVencimiento: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Compras' },
            {
                title: 'Comprobantes de compra',
                href: ComprobanteCompraController.index().url,
            },
            { title: 'Registrar' },
        ],
    },
});

const o = props.orden;
const monedaBase = props.monedas.find((m) => m.es_base) ?? props.monedas[0];

const form = useForm<DatosComprobante>({
    orden_compra_id: o?.id ?? null,
    tipo_comprobante: 'FACTURA',
    serie: '',
    numero: '',
    proveedor_id: o?.proveedor_id ?? null,
    almacen_id: o?.almacen_id ?? props.almacenDefecto,
    fecha_emision: hoyLocal(),
    fecha_vencimiento_pago: null,
    moneda_id: o?.moneda_id ?? monedaBase?.id ?? null,
    tipo_cambio: o?.tipo_cambio ?? 1,
    observacion: '',
    items: o?.items ?? [],
});

/* Importar desde una orden de compra: recarga la página con la orden precargada */
function elegirOrden(id: number | null) {
    if (id !== (o?.id ?? null)) {
        router.get(
            ComprobanteCompraController.create.url({
                query: id ? { orden: id } : {},
            }),
        );
    }
}
const proveedor = ref(props.proveedorInicial);
function elegirProveedor(p: ProveedorOpcion | null) {
    proveedor.value = p;
    form.proveedor_id = p?.id ?? null;
}
const opcionesAlmacen = computed(() =>
    props.almacenes.map((a) => ({
        value: a.id,
        label: `${a.codigo} — ${a.nombre}`,
    })),
);
const opcionesMoneda = computed(() =>
    props.monedas.map((m) => ({
        value: m.id,
        label: `${m.codigo} (${m.simbolo})`,
    })),
);
const tipos = [...TIPOS_REGISTRABLES];

const moneda = computed(() =>
    props.monedas.find((m) => m.id === form.moneda_id),
);
const esBase = computed(() => !!moneda.value?.es_base);

watch(
    () => form.moneda_id,
    (id) => {
        form.tipo_cambio =
            o && id === o.moneda_id
                ? o.tipo_cambio
                : ((id && props.tiposCambio[id]) ?? 1);
    },
);

// Sin orden de compra, la moneda por defecto es la habitual del proveedor
watch(
    () => form.proveedor_id,
    (id) => {
        const monedaProveedor = proveedor.value?.moneda_id;
        if (!o && monedaProveedor) {
            form.moneda_id = monedaProveedor;
        }
    },
);

/* Vencimiento del pago: emisión + días de crédito (de la OC o del proveedor) mientras no se edite a mano */
const diasCredito = computed(() => {
    if (o?.condicion_pago) {
        return Number(o.condicion_pago.match(/^CREDITO_(\d+)$/)?.[1] ?? 0);
    }

    return proveedor.value?.dias_credito ?? 0;
});
const vencimientoManual = ref(false);
const recalcularVencimiento = () => {
    if (!vencimientoManual.value && form.fecha_emision) {
        form.fecha_vencimiento_pago = sumarDias(
            form.fecha_emision,
            diasCredito.value,
        );
    }
};
watch([() => form.fecha_emision, diasCredito], recalcularVencimiento, {
    immediate: true,
});

/* Líneas */
const errores = computed(
    () => form.errors as Record<string, string | undefined>,
);
const error = (i: number, campo: string) =>
    errores.value[`items.${i}.${campo}`];

const presentacionCompra = (p: ProductoOpcion) =>
    (p.presentaciones.find((x) => x.es_compra) ?? p.presentaciones.at(-1))
        ?.id ?? null;

const agregar = (p: ProductoOpcion) =>
    form.items.push({
        orden_compra_detalle_id: null,
        producto_id: p.id,
        producto_presentacion_id: presentacionCompra(p),
        cantidad: '',
        bonificacion: 0,
        precio_unitario: '',
        descuento: 0,
        numero_lote: '',
        fecha_vencimiento: '',
        producto: p,
    });

const quitar = (i: number) => {
    form.items.splice(i, 1);
    lotesBloqueados.value.splice(i, 1);
};

/* Lote: si ya existe, su vencimiento se completa y queda bloqueado */
const lotesBloqueados = ref<boolean[]>([]);
const alElegirLote = (i: number, lote: LoteExistente | null) => {
    const l = form.items[i];
    if (!l) {
        return;
    }
    if (lote) {
        l.fecha_vencimiento = lote.fecha_vencimiento;
    } else if (lotesBloqueados.value[i]) {
        // Se cambió a un lote nuevo: se libera el vencimiento para escribirlo
        l.fecha_vencimiento = '';
    }
    lotesBloqueados.value[i] = !!lote;
};

/** Cantidad de la OC aún no asignada a ninguna línea (para repartir en lotes). */
const restanteOrden = (l: LineaComprobante) =>
    l.orden_compra_detalle_id && l.pendiente !== undefined
        ? Math.round(
              (l.pendiente -
                  form.items
                      .filter(
                          (x) =>
                              x.orden_compra_detalle_id ===
                              l.orden_compra_detalle_id,
                      )
                      .reduce((t, x) => t + Number(x.cantidad || 0), 0)) *
                  1000,
          ) / 1000
        : 0;

/** Duplica la línea en otro lote: con lo que falta recibir de la OC o, si no falta nada, con la mitad de la cantidad. */
const dividir = (i: number) => {
    const l = form.items[i];
    const actual = Number(l.cantidad || 0);
    let nueva = restanteOrden(l);
    if (nueva <= 0) {
        nueva = Math.floor(actual / 2);
        if (nueva <= 0) {
            return;
        }
        l.cantidad = actual - nueva;
    }
    // El descuento se reparte en proporción a la cantidad
    const totalCant = Number(l.cantidad || 0) + nueva;
    const descuento = Number(l.descuento || 0);
    const descuentoNueva =
        totalCant > 0
            ? Math.round((descuento * nueva * 100) / totalCant) / 100
            : 0;
    l.descuento = Math.round((descuento - descuentoNueva) * 100) / 100;

    form.items.splice(i + 1, 0, {
        ...l,
        cantidad: nueva,
        bonificacion: 0,
        descuento: descuentoNueva,
        numero_lote: '',
        fecha_vencimiento: '',
    });
    lotesBloqueados.value.splice(i + 1, 0, false);
};

/* Vencimiento corto: dentro de los días de alerta configurados en la empresa */
const vencimientoCorto = (l: LineaComprobante) =>
    !!l.fecha_vencimiento &&
    diasHasta(l.fecha_vencimiento) <= props.diasAlertaVencimiento;

/* Número: relleno con ceros y verificación de duplicado en vivo */
const rellenarNumero = () => {
    const n = form.numero.trim();
    if (/^\d+$/.test(n) && n.length < 8) {
        form.numero = n.padStart(8, '0');
    }
    form.serie = form.serie.trim().toUpperCase();
};
const { duplicado, estadoConsulta } = useDuplicado(form);
const opcionesPresentacion = (l: LineaComprobante) =>
    l.producto.presentaciones.map((p) => ({
        value: p.id,
        label: `${p.nombre} (×${cant(p.factor)})`,
    }));

const subtotal = computed(() =>
    form.items.reduce((t, l) => t + importeLinea(l), 0),
);
/** La nota de venta y otros documentos no discriminan IGV. */
const igvAplicable = computed(() =>
    props.tiposConIgv.includes(form.tipo_comprobante) ? props.igv : 0,
);
const igvMonto = computed(
    () => Math.round(subtotal.value * igvAplicable.value) / 100,
);
const total = computed(() => subtotal.value + igvMonto.value);

/* Cuadre contra el total impreso en el comprobante */
const totalImpreso = ref<number | string>('');
const diferencia = computed(() =>
    totalImpreso.value === ''
        ? 0
        : Math.round((Number(totalImpreso.value) - total.value) * 100) / 100,
);

const guardar = () => {
    if (form.processing || !form.items.length) return;
    if (
        diferencia.value &&
        !window.confirm(
            'El total impreso difiere del calculado en ' +
                num(diferencia.value) +
                '. ¿Registrar de todos modos?',
        )
    )
        return;
    form.transform((d) => ({
        ...d,
        items: d.items.map(
            // eslint-disable-next-line @typescript-eslint/no-unused-vars
            ({ producto, pendiente, recepcion, ...resto }) =>
                // El lote de lo recibido ya está registrado en la nota de ingreso
                resto.recepcion_detalle_id
                    ? { ...resto, numero_lote: null, fecha_vencimiento: null }
                    : resto,
        ),
    })).submit(ComprobanteCompraController.store(), { preserveScroll: true });
};

// Aviso al abandonar el formulario con cambios sin guardar
const salida = useCambiosSinGuardar(() => form.isDirty && !form.processing);
const teclaDocumento = useTecladoDocumento(() => form.errors);
</script>

<template>
    <Head title="Registrar comprobante de compra" />
    <form
        ref="documento"
        @keydown.capture="teclaDocumento"
        class="compacto flex flex-1 flex-col gap-3 p-3 md:p-4"
        novalidate
        @submit.prevent="guardar"
    >
        <EstadoDocumento :errores="form.errors" selector :producto="!o" />
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
                <div
                    class="flex size-8 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                >
                    <Receipt class="size-4" />
                </div>
                <div>
                    <h1
                        class="text-base leading-tight font-semibold tracking-tight"
                    >
                        Registrar comprobante de compra
                    </h1>
                    <p class="text-xs text-muted-foreground">
                        La mercadería ingresa al almacén por lote y el saldo
                        queda en cuentas por pagar
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="ComprobanteCompraController.index()"
                        >Cancelar</Link
                    >
                </Button>
                <Button
                    type="submit"
                    size="sm"
                    :disabled="form.processing || !form.items.length"
                >
                    <Spinner v-if="form.processing" />
                    <Save v-else />
                    Registrar comprobante
                </Button>
            </div>
        </div>

        <section class="rounded-lg border bg-card shadow-xs">
            <header class="border-b px-4 py-2.5">
                <h2 class="text-sm font-semibold">Datos del comprobante</h2>
            </header>
            <div class="grid grid-cols-12 gap-3 p-4">
                <Campo
                    label="Orden de compra"
                    :ayuda="
                        o
                            ? `Condición: ${condicionPago(o.condicion_pago)}. Se cargó lo recibido en almacén que falta facturar.`
                            : 'Compra directa: la mercadería ingresa al almacén con este comprobante. Elige una orden para facturar lo ya recibido.'
                    "
                    class="col-span-12 lg:col-span-6"
                >
                    <SelectorDocumento
                        etiqueta="Orden de compra"
                        :url="urlOrdenes"
                        :actual="o?.numero ?? ''"
                        @orden="elegirOrden"
                        vacio="— Sin orden de compra (compra directa) —"
                    />
                </Campo>
                <Campo
                    label="Tipo"
                    requerido
                    :error="form.errors.tipo_comprobante"
                    class="col-span-4 lg:col-span-2"
                >
                    <CampoSelect
                        v-model="form.tipo_comprobante"
                        :opciones="tipos"
                    />
                </Campo>
                <Campo
                    label="Serie"
                    requerido
                    :error="form.errors.serie"
                    class="col-span-3 lg:col-span-1"
                >
                    <Input
                        v-model="form.serie"
                        maxlength="10"
                        placeholder="F001"
                        class="uppercase"
                        @blur="rellenarNumero"
                    />
                </Campo>
                <Campo
                    label="Número"
                    requerido
                    :error="
                        form.errors.numero ??
                        (duplicado
                            ? 'Este comprobante ya está registrado para el proveedor.'
                            : undefined)
                    "
                    class="col-span-5 lg:col-span-3"
                >
                    <Input
                        v-model="form.numero"
                        maxlength="20"
                        inputmode="numeric"
                        placeholder="00000123"
                        :aria-invalid="!!duplicado || undefined"
                        @blur="rellenarNumero"
                    />
                    <span role="status" class="text-xs text-muted-foreground">{{
                        estadoConsulta
                    }}</span>
                    <Link
                        v-if="duplicado"
                        :href="ComprobanteCompraController.show(duplicado.id)"
                        class="text-xs text-primary underline-offset-2 hover:underline"
                        >Ver el comprobante registrado</Link
                    >
                </Campo>

                <Campo
                    label="Proveedor"
                    requerido
                    :error="form.errors.proveedor_id"
                    class="col-span-12 lg:col-span-6"
                >
                    <SelectorDocumento
                        etiqueta="Proveedor"
                        :url="urlProveedores"
                        :actual="
                            proveedor
                                ? proveedor.razon_social +
                                  ' · ' +
                                  proveedor.numero_documento
                                : ''
                        "
                        @proveedor="elegirProveedor"
                        vacio="Seleccione proveedor"
                        :disabled="!!o"
                    />
                </Campo>
                <Campo
                    label="Almacén de ingreso"
                    requerido
                    :error="form.errors.almacen_id"
                    class="col-span-12 sm:col-span-6 lg:col-span-6"
                >
                    <CampoSelect
                        v-model="form.almacen_id"
                        :opciones="opcionesAlmacen"
                        vacio="— Seleccione —"
                    />
                </Campo>

                <Campo
                    label="Emisión"
                    requerido
                    :error="form.errors.fecha_emision"
                    class="col-span-6 sm:col-span-3 lg:col-span-2"
                >
                    <Input v-model="form.fecha_emision" type="date" />
                </Campo>
                <Campo
                    label="Vence el pago"
                    :error="form.errors.fecha_vencimiento_pago"
                    :ayuda="
                        diasCredito
                            ? `Crédito ${diasCredito} días`
                            : 'Al contado'
                    "
                    class="col-span-6 sm:col-span-3 lg:col-span-2"
                >
                    <Input
                        v-model="form.fecha_vencimiento_pago"
                        type="date"
                        @input="vencimientoManual = true"
                    />
                </Campo>
                <Campo
                    label="Moneda"
                    requerido
                    :error="form.errors.moneda_id"
                    class="col-span-6 sm:col-span-3 lg:col-span-2"
                >
                    <CampoSelect
                        v-model="form.moneda_id"
                        :opciones="opcionesMoneda"
                    />
                </Campo>
                <Campo
                    label="Tipo de cambio"
                    requerido
                    :error="form.errors.tipo_cambio"
                    class="col-span-6 sm:col-span-3 lg:col-span-2"
                >
                    <Input
                        v-model="form.tipo_cambio"
                        type="number"
                        step="0.0001"
                        min="0"
                        :disabled="esBase"
                    />
                </Campo>
                <Campo
                    label="Observación"
                    :error="form.errors.observacion"
                    class="col-span-12 lg:col-span-4"
                >
                    <Input v-model="form.observacion" maxlength="255" />
                </Campo>
            </div>
        </section>

        <section class="rounded-lg border bg-card shadow-xs">
            <header
                class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5"
            >
                <h2 class="text-sm font-semibold">
                    {{ o ? 'Mercadería recibida por facturar' : 'Productos' }}
                    <span class="font-normal text-muted-foreground"
                        >({{ form.items.length }})</span
                    >
                </h2>
                <div v-if="!o" class="w-full sm:w-[28rem]">
                    <BuscadorProductos
                        :almacen-id="form.almacen_id"
                        :agregados="[]"
                        @elegir="agregar"
                    />
                </div>
            </header>

            <div
                v-if="form.items.length"
                class="max-h-[55vh] overflow-auto [&_td]:tabular-nums [&_thead]:sticky [&_thead]:top-0 [&_thead]:z-10 [&_thead]:bg-muted"
            >
                <table class="w-full text-sm">
                    <thead
                        class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-3 py-2 text-left">Producto</th>
                            <th class="w-44 px-2 py-2 text-left">
                                Presentación
                            </th>
                            <th class="w-24 px-2 py-2 text-right">Cantidad</th>
                            <th class="w-20 px-2 py-2 text-right">Bonif.</th>
                            <th class="w-28 px-2 py-2 text-right">P. unit.</th>
                            <th class="w-24 px-2 py-2 text-right">Dscto.</th>
                            <th class="w-32 px-2 py-2 text-left">Lote</th>
                            <th class="w-36 px-2 py-2 text-left">Vence</th>
                            <th class="w-28 px-2 py-2 text-right">Importe</th>
                            <th class="w-10" />
                        </tr>
                    </thead>
                    <tbody @keydown.enter="avanzarLinea">
                        <tr
                            v-for="(l, i) in form.items"
                            :key="i"
                            class="border-t align-top"
                        >
                            <td class="px-3 py-2">
                                <div class="font-medium">
                                    {{ l.producto.nombre }}
                                    <span
                                        v-if="l.producto.concentracion"
                                        class="font-normal text-muted-foreground"
                                        >{{ l.producto.concentracion }}</span
                                    >
                                </div>
                                <p class="text-[11px] text-muted-foreground">
                                    <span class="font-mono">{{
                                        l.producto.codigo
                                    }}</span>
                                    <template v-if="l.producto.laboratorio">
                                        · {{ l.producto.laboratorio }}</template
                                    >
                                    <template v-if="l.recepcion_detalle_id">
                                        · {{ l.recepcion }} · por facturar:
                                        {{ cant(l.pendiente) }}</template
                                    >
                                </p>
                                <p
                                    v-if="error(i, 'producto_id')"
                                    class="text-xs text-destructive"
                                >
                                    {{ error(i, 'producto_id') }}
                                </p>
                            </td>
                            <td class="px-2 py-2">
                                <CampoSelect
                                    v-model="l.producto_presentacion_id"
                                    :opciones="opcionesPresentacion(l)"
                                    :disabled="!!l.orden_compra_detalle_id"
                                    :invalido="
                                        !!error(i, 'producto_presentacion_id')
                                    "
                                />
                            </td>
                            <td class="px-2 py-2">
                                <Input
                                    v-model="l.cantidad"
                                    type="number"
                                    min="0"
                                    step="any"
                                    class="text-right"
                                    :aria-invalid="!!error(i, 'cantidad')"
                                />
                                <p
                                    v-if="error(i, 'cantidad')"
                                    class="text-xs text-destructive"
                                >
                                    {{ error(i, 'cantidad') }}
                                </p>
                            </td>
                            <td class="px-2 py-2">
                                <Input
                                    v-model="l.bonificacion"
                                    :disabled="!!l.recepcion_detalle_id"
                                    type="number"
                                    min="0"
                                    step="any"
                                    class="text-right"
                                />
                            </td>
                            <td class="px-2 py-2">
                                <Input
                                    v-model="l.precio_unitario"
                                    type="number"
                                    min="0"
                                    step="any"
                                    class="text-right"
                                    :aria-invalid="
                                        !!error(i, 'precio_unitario')
                                    "
                                />
                            </td>
                            <td class="px-2 py-2">
                                <Input
                                    v-model="l.descuento"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    class="text-right"
                                    :aria-invalid="!!error(i, 'descuento')"
                                />
                                <p
                                    v-if="error(i, 'descuento')"
                                    class="text-xs text-destructive"
                                >
                                    {{ error(i, 'descuento') }}
                                </p>
                            </td>
                            <td class="px-2 py-2">
                                <span
                                    v-if="l.recepcion_detalle_id"
                                    class="mt-1.5 inline-flex items-center gap-1 font-mono text-xs"
                                    ><Lock
                                        class="size-3 text-muted-foreground"
                                    />{{ l.numero_lote }}</span
                                >
                                <CampoLote
                                    v-else
                                    v-model="l.numero_lote"
                                    :producto-id="l.producto_id"
                                    :invalido="!!error(i, 'numero_lote')"
                                    @existente="alElegirLote(i, $event)"
                                />
                                <p
                                    v-if="lotesBloqueados[i]"
                                    class="mt-0.5 flex items-center gap-1 text-[11px] text-muted-foreground"
                                >
                                    <Lock class="size-3" /> Lote existente
                                </p>
                                <p
                                    v-if="error(i, 'numero_lote')"
                                    class="text-xs text-destructive"
                                >
                                    {{ error(i, 'numero_lote') }}
                                </p>
                            </td>
                            <td class="px-2 py-2">
                                <span
                                    v-if="l.recepcion_detalle_id"
                                    class="mt-1.5 inline-block text-xs"
                                    >{{ fecha(l.fecha_vencimiento) }}</span
                                >
                                <Input
                                    v-else
                                    v-model="l.fecha_vencimiento"
                                    type="date"
                                    :disabled="lotesBloqueados[i]"
                                    :class="{
                                        'border-amber-500 focus-visible:ring-amber-500/30':
                                            vencimientoCorto(l) &&
                                            !error(i, 'fecha_vencimiento'),
                                    }"
                                    :aria-invalid="
                                        !!error(i, 'fecha_vencimiento')
                                    "
                                />
                                <p
                                    v-if="
                                        vencimientoCorto(l) &&
                                        !error(i, 'fecha_vencimiento')
                                    "
                                    class="mt-0.5 flex items-center gap-1 text-[11px] text-amber-600 dark:text-amber-400"
                                >
                                    <AlertTriangle class="size-3" />
                                    {{
                                        diasHasta(l.fecha_vencimiento) < 0
                                            ? 'Ya vencido'
                                            : `Vence en ${diasHasta(l.fecha_vencimiento)} días`
                                    }}
                                </p>
                                <p
                                    v-if="error(i, 'fecha_vencimiento')"
                                    class="text-xs text-destructive"
                                >
                                    {{ error(i, 'fecha_vencimiento') }}
                                </p>
                            </td>
                            <td
                                class="px-2 py-2 pt-3.5 text-right font-medium tabular-nums"
                            >
                                {{ num(importeLinea(l)) }}
                            </td>
                            <td class="px-1 py-2 whitespace-nowrap">
                                <button
                                    v-if="!l.recepcion_detalle_id"
                                    type="button"
                                    class="mt-0.5 inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                                    title="Dividir en otro lote"
                                    :aria-label="`Dividir ${l.producto.nombre} en otro lote`"
                                    @click="dividir(i)"
                                >
                                    <Split class="size-3.5" />
                                </button>
                                <button
                                    type="button"
                                    class="mt-0.5 inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                    :aria-label="`Quitar ${l.producto.nombre}`"
                                    @click="quitar(i)"
                                >
                                    <Trash2 class="size-3.5" />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                    <TotalesComprobante
                        v-model="totalImpreso"
                        :simbolo="moneda?.simbolo"
                        :subtotal="subtotal"
                        :igv-aplicable="igvAplicable"
                        :igv-monto="igvMonto"
                        :total="total"
                        :diferencia="diferencia"
                    />
                </table>
            </div>
            <div
                v-else
                class="flex flex-col items-center gap-2 px-4 py-10 text-center text-sm text-muted-foreground"
            >
                <PackageSearch class="size-8 opacity-50" />
                {{
                    o
                        ? 'Lo recibido de esta orden ya está facturado. Si llegó más mercadería, regístrala primero en Almacén › Recepciones.'
                        : 'Elige una orden de compra para facturar lo recibido, o busca productos para una compra directa.'
                }}
            </div>
        </section>

        <!-- Pie fijo: el total y el botón siempre a la vista en comprobantes largos -->
        <div
            v-if="form.items.length"
            class="sticky bottom-0 z-10 -mx-3 flex flex-wrap items-center justify-end gap-x-4 gap-y-1 border-t bg-background/95 px-4 py-2 backdrop-blur md:-mx-4"
        >
            <span class="text-xs text-muted-foreground"
                >{{ form.items.length }}
                {{ form.items.length === 1 ? 'línea' : 'líneas' }}</span
            >
            <span
                v-if="totalImpreso !== '' && diferencia !== 0"
                class="flex items-center gap-1 text-xs text-amber-600 dark:text-amber-400"
            >
                <AlertTriangle class="size-3.5" /> No cuadra con el total del
                comprobante
            </span>
            <span class="text-sm">
                Total
                <strong class="tabular-nums"
                    >{{ moneda?.simbolo }} {{ num(total) }}</strong
                >
            </span>
            <Button
                type="submit"
                size="sm"
                :disabled="form.processing || !form.items.length"
            >
                <Spinner v-if="form.processing" />
                <Save v-else />
                Registrar comprobante
            </Button>
        </div>
    </form>
    <ConfirmarAccion
        v-model:abierto="salida.abierto.value"
        titulo="¿Salir sin guardar?"
        texto-confirmar="Salir y descartar"
        destructivo
        @confirmar="salida.salir"
    >
        Hay cambios que todavía no se han guardado. Si sales ahora se perderán.
    </ConfirmarAccion>
</template>
