<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Receipt, Save, TriangleAlert } from '@lucide/vue';
import { computed, ref } from 'vue';
import ComprobanteVentaController from '@/actions/App/Http/Controllers/Ventas/ComprobanteVentaController';
import SelectorVentaController from '@/actions/App/Http/Controllers/Ventas/SelectorVentaController';
import EstadoDocumento from '@/components/compras/EstadoDocumento.vue';
import SelectorDocumento from '@/components/compras/SelectorDocumento.vue';
import { Campo, CampoSelect, ConfirmarAccion } from '@/components/maestros';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import LineasVenta from '@/components/ventas/LineasVenta.vue';
import { hoy, importesLinea } from '@/components/ventas/ventas';
import type {
    CatalogosVenta,
    ClienteVenta,
    DatosDocumentoVenta,
} from '@/components/ventas/ventas';
import { useCambiosSinGuardar } from '@/composables/useCambiosSinGuardar';
import {
    avanzarLinea,
    useTecladoDocumento,
} from '@/composables/useTecladoDocumento';
import { cant, num } from '@/lib/formato';

type LineaPedido = {
    id: number;
    producto: { codigo: string; nombre: string; laboratorio: string | null };
    presentacion: string;
    factor: number;
    cantidad: number;
    pendiente: number;
    precio_unitario: number;
    descuento: number;
    tipo_afectacion_igv: string;
    reservado: number;
};

type Pedido = {
    id: number;
    numero: string;
    estado: string;
    tipo_cambio: number;
    condicion_pago: string;
    dias_credito: number;
    cliente: ClienteVenta;
    moneda: { id: number; codigo: string; simbolo: string };
    almacen: { id: number; codigo: string; nombre: string };
    vendedor: { id: number; nombres: string } | null;
    detalles: LineaPedido[];
};

const props = defineProps<
    CatalogosVenta & {
        pedido: Pedido | null;
        tipos: { value: string; label: string }[];
        urlPedidos: string;
    }
>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Ventas' },
            {
                title: 'Comprobantes',
                href: ComprobanteVentaController.index().url,
            },
            { title: 'Emitir' },
        ],
    },
});

const p = props.pedido;
const modo = ref<'pedido' | 'directa'>(p ? 'pedido' : 'directa');
const cliente = ref<ClienteVenta | null>(p?.cliente ?? null);
const monedaBase = props.monedas.find((m) => m.es_base) ?? props.monedas[0];
const tipoPara = (c: ClienteVenta | null) =>
    c?.tipo_documento === 'RUC' ? 'FACTURA' : 'BOLETA';

type Datos = DatosDocumentoVenta & {
    tipo_comprobante: string;
    fecha_emision: string;
    pedido_id: number | null;
    lineas: { pedido_detalle_id: number; cantidad: number | string }[];
};

const form = useForm<Datos>({
    tipo_comprobante: tipoPara(cliente.value),
    fecha_emision: hoy(),
    pedido_id: p?.id ?? null,
    fecha: hoy(),
    valido_hasta: null,
    cliente_id: p?.cliente.id ?? null,
    cliente_direccion_id: null,
    vendedor_id: null,
    almacen_id: props.almacenDefecto,
    lista_precio_id: props.listasPrecio.find((l) => l.es_defecto)?.id ?? null,
    moneda_id: monedaBase?.id ?? null,
    tipo_cambio: 1,
    condicion_pago: 'CONTADO',
    dias_credito: 0,
    observacion: '',
    items: [],
    lineas: (p?.detalles ?? []).map((d) => ({
        pedido_detalle_id: d.id,
        cantidad: d.pendiente,
    })),
});

const elegirPedido = (id: number | null) => {
    if (id)
        router.get(
            ComprobanteVentaController.create({ query: { pedido: id } }).url,
        );
};
const elegirCliente = (c: ClienteVenta | null) => {
    cliente.value = c;
    form.cliente_id = c?.id ?? null;
    form.tipo_comprobante = tipoPara(c);
    form.cliente_direccion_id =
        c?.direcciones.find((x) => x.principal)?.id ?? null;
    if (!c) return;
    if (c.lista_precio_id) form.lista_precio_id = c.lista_precio_id;
    if (c.vendedor_id) form.vendedor_id = c.vendedor_id;
    form.condicion_pago = c.condicion_pago || 'CONTADO';
    form.dias_credito = c.dias_credito ?? 0;
};
const cambiarModo = (m: 'pedido' | 'directa') => {
    if (m === modo.value) return;
    if (p) {
        router.get(ComprobanteVentaController.create().url);
        return;
    }
    modo.value = m;
};

const moneda = computed(
    () =>
        props.monedas.find(
            (m) => m.id === (p ? p.moneda.id : form.moneda_id),
        ) ?? monedaBase,
);
const cambiarMoneda = (id: number | null) => {
    form.moneda_id = id;
    const m = props.monedas.find((x) => x.id === id);
    form.tipo_cambio = m?.es_base ? 1 : (props.tiposCambio[id ?? 0] ?? '');
};

const opcion = <T extends { id: number }>(
    lista: T[],
    label: (x: T) => string,
) => lista.map((x) => ({ value: x.id, label: label(x) }));
const opcionesAlmacen = computed(() =>
    opcion(props.almacenes, (a) => `${a.codigo} — ${a.nombre}`),
);
const opcionesVendedor = computed(() =>
    opcion(props.vendedores, (v) => `${v.codigo} — ${v.nombres}`),
);
const opcionesLista = computed(() =>
    opcion(props.listasPrecio, (l) => l.nombre),
);
const opcionesMoneda = computed(() =>
    opcion(props.monedas, (m) => `${m.codigo} (${m.simbolo})`),
);
const condiciones = [
    { value: 'CONTADO', label: 'Contado' },
    { value: 'CREDITO', label: 'Crédito' },
];
const opcionesTipo = computed(() =>
    props.tipos.filter(
        (t) => t.value !== 'FACTURA' || cliente.value?.tipo_documento === 'RUC',
    ),
);

/* Desde pedido: importes de lo que se factura (descuento prorrateado) */
const lineaPedido = (i: number) => p!.detalles[i];
const importePedido = (i: number) => {
    const d = lineaPedido(i);
    const c = Number(form.lineas[i].cantidad || 0);
    const descuento = d.cantidad > 0 ? (d.descuento * c) / d.cantidad : 0;

    return importesLinea(
        c,
        d.precio_unitario,
        descuento,
        d.tipo_afectacion_igv,
        props.igv,
    );
};
const totalPedido = computed(() =>
    p ? form.lineas.reduce((t, _, i) => t + importePedido(i).total, 0) : 0,
);
const errores = computed(
    () => form.errors as Record<string, string | undefined>,
);

const guardar = () => {
    form.transform((d) =>
        modo.value === 'pedido'
            ? {
                  tipo_comprobante: d.tipo_comprobante,
                  pedido_id: d.pedido_id,
                  fecha_emision: d.fecha_emision,
                  observacion: d.observacion,
                  items: d.lineas,
              }
            : {
                  tipo_comprobante: d.tipo_comprobante,
                  fecha_emision: d.fecha_emision,
                  cliente_id: d.cliente_id,
                  cliente_direccion_id: d.cliente_direccion_id,
                  vendedor_id: d.vendedor_id,
                  almacen_id: d.almacen_id,
                  lista_precio_id: d.lista_precio_id,
                  moneda_id: d.moneda_id,
                  tipo_cambio: d.tipo_cambio,
                  condicion_pago: d.condicion_pago,
                  dias_credito: d.dias_credito,
                  observacion: d.observacion,
                  items: d.items.map(({ producto: _p, ...resto }) => resto),
              },
    );
    form.post(ComprobanteVentaController.store().url, { preserveScroll: true });
};

const salida = useCambiosSinGuardar(() => form.isDirty && !form.processing);
const teclaDocumento = useTecladoDocumento(() => form.errors);
</script>

<template>
    <Head title="Emitir comprobante de venta" />
    <form
        ref="documento"
        class="compacto flex flex-1 flex-col gap-3 p-3 md:p-4"
        novalidate
        @keydown.capture="teclaDocumento"
        @submit.prevent="guardar"
    >
        <EstadoDocumento
            :errores="form.errors"
            :producto="modo === 'directa'"
            selector
            :texto-selector="
                modo === 'pedido' ? 'Buscar pedido' : 'Buscar cliente'
            "
        />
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
                        Emitir comprobante de venta
                    </h1>
                    <p class="text-xs text-muted-foreground">
                        Descuenta el stock por lote (primero lo reservado del
                        pedido, luego lo que vence antes) y registra la cuenta
                        por cobrar.
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="ComprobanteVentaController.index()"
                        >Cancelar</Link
                    >
                </Button>
                <Button type="submit" size="sm" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    <Save v-else />
                    Emitir comprobante
                </Button>
            </div>
        </div>

        <div class="flex gap-1 border-b" role="tablist">
            <button
                v-for="m in [
                    { valor: 'pedido' as const, label: 'Desde un pedido' },
                    { valor: 'directa' as const, label: 'Venta directa' },
                ]"
                :key="m.valor"
                type="button"
                role="tab"
                :aria-selected="modo === m.valor"
                class="-mb-px border-b-2 px-3 py-1.5 text-sm font-medium transition-colors"
                :class="
                    modo === m.valor
                        ? 'border-primary text-foreground'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                @click="cambiarModo(m.valor)"
            >
                {{ m.label }}
            </button>
        </div>

        <section class="rounded-lg border bg-card shadow-xs">
            <div class="grid grid-cols-12 gap-3 p-4">
                <Campo
                    v-if="modo === 'pedido'"
                    label="Pedido aprobado"
                    requerido
                    :error="form.errors.pedido_id"
                    class="col-span-12 sm:col-span-6"
                >
                    <SelectorDocumento
                        :url="urlPedidos"
                        :actual="
                            p ? `${p.numero} · ${p.cliente.razon_social}` : ''
                        "
                        vacio="— Seleccione un pedido por facturar (F4) —"
                        etiqueta="Pedido"
                        @orden="elegirPedido"
                    />
                </Campo>
                <Campo
                    v-else
                    label="Cliente"
                    requerido
                    :error="form.errors.cliente_id"
                    class="col-span-12 sm:col-span-6"
                >
                    <SelectorDocumento
                        :url="SelectorVentaController.clientes().url"
                        :actual="
                            cliente
                                ? `${cliente.razon_social} · ${cliente.numero_documento}`
                                : ''
                        "
                        vacio="— Seleccione un cliente (F4) —"
                        etiqueta="Cliente"
                        clientes
                        @cliente="elegirCliente"
                    />
                </Campo>
                <Campo
                    label="Tipo"
                    requerido
                    :error="form.errors.tipo_comprobante"
                    class="col-span-6 sm:col-span-3"
                >
                    <CampoSelect
                        v-model="form.tipo_comprobante"
                        :opciones="opcionesTipo"
                    />
                </Campo>
                <Campo
                    label="Emisión"
                    requerido
                    :error="form.errors.fecha_emision"
                    class="col-span-6 sm:col-span-3"
                >
                    <Input v-model="form.fecha_emision" type="date" />
                </Campo>

                <template v-if="modo === 'directa'">
                    <Campo
                        label="Almacén"
                        requerido
                        :error="form.errors.almacen_id"
                        class="col-span-6 sm:col-span-3"
                    >
                        <CampoSelect
                            v-model="form.almacen_id"
                            :opciones="opcionesAlmacen"
                            vacio="— Seleccione —"
                        />
                    </Campo>
                    <Campo
                        label="Vendedor"
                        :error="form.errors.vendedor_id"
                        class="col-span-6 sm:col-span-3"
                    >
                        <CampoSelect
                            v-model="form.vendedor_id"
                            :opciones="opcionesVendedor"
                            vacio="Sin vendedor"
                        />
                    </Campo>
                    <Campo
                        label="Lista de precios"
                        class="col-span-6 sm:col-span-2"
                    >
                        <CampoSelect
                            v-model="form.lista_precio_id"
                            :opciones="opcionesLista"
                            vacio="Precio base"
                        />
                    </Campo>
                    <Campo
                        label="Moneda"
                        requerido
                        :error="form.errors.moneda_id"
                        class="col-span-6 sm:col-span-2"
                    >
                        <CampoSelect
                            :model-value="form.moneda_id"
                            :opciones="opcionesMoneda"
                            @update:model-value="
                                (v) =>
                                    cambiarMoneda(v === null ? null : Number(v))
                            "
                        />
                    </Campo>
                    <Campo
                        v-if="!moneda?.es_base"
                        label="Tipo de cambio"
                        requerido
                        :error="form.errors.tipo_cambio"
                        class="col-span-6 sm:col-span-2"
                    >
                        <Input
                            v-model="form.tipo_cambio"
                            type="number"
                            min="0"
                            step="0.0001"
                        />
                    </Campo>
                    <Campo
                        label="Condición"
                        requerido
                        :error="form.errors.condicion_pago"
                        class="col-span-6 sm:col-span-2"
                    >
                        <CampoSelect
                            v-model="form.condicion_pago"
                            :opciones="condiciones"
                        />
                    </Campo>
                    <Campo
                        v-if="form.condicion_pago === 'CREDITO'"
                        label="Días de crédito"
                        :error="form.errors.dias_credito"
                        class="col-span-6 sm:col-span-2"
                    >
                        <Input
                            v-model="form.dias_credito"
                            type="number"
                            min="0"
                            max="365"
                        />
                    </Campo>
                </template>
                <div
                    v-else-if="p"
                    class="col-span-12 grid gap-1 rounded-md bg-muted/40 px-3 py-2 text-xs sm:grid-cols-4"
                >
                    <span
                        ><span class="text-muted-foreground">Cliente:</span>
                        {{ p.cliente.razon_social }} ·
                        {{ p.cliente.numero_documento }}</span
                    >
                    <span
                        ><span class="text-muted-foreground">Almacén:</span>
                        {{ p.almacen.nombre }}</span
                    >
                    <span
                        ><span class="text-muted-foreground">Condición:</span>
                        {{
                            p.condicion_pago === 'CREDITO'
                                ? `Crédito ${p.dias_credito} días`
                                : 'Contado'
                        }}
                        · {{ p.moneda.codigo }}</span
                    >
                    <span
                        ><span class="text-muted-foreground">Vendedor:</span>
                        {{ p.vendedor?.nombres ?? '—' }}</span
                    >
                </div>
                <Campo
                    label="Observación"
                    :error="form.errors.observacion"
                    class="col-span-12"
                >
                    <Input v-model="form.observacion" maxlength="255" />
                </Campo>
            </div>
        </section>

        <p
            v-if="cliente?.bloqueado && form.condicion_pago === 'CREDITO'"
            class="flex items-center gap-1 text-xs font-medium text-destructive"
        >
            <TriangleAlert class="size-3.5" /> El cliente está bloqueado: no se
            le vende a crédito.
        </p>

        <LineasVenta
            v-if="modo === 'directa'"
            :form="form"
            :igv="igv"
            :simbolo="moneda?.simbolo ?? ''"
        />

        <section
            v-else-if="p"
            class="overflow-hidden rounded-lg border bg-card shadow-xs"
        >
            <header class="border-b px-4 py-2.5">
                <h2 class="text-sm font-semibold">
                    Líneas pendientes de {{ p.numero }}
                </h2>
                <p class="text-xs text-muted-foreground">
                    Indique cuánto facturar de cada línea; deje 0 para dejarla
                    pendiente. El precio y el descuento son los del pedido.
                </p>
                <p v-if="form.errors.items" class="text-xs text-destructive">
                    {{ form.errors.items }}
                </p>
            </header>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-sm">
                    <thead
                        class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-2 py-1.5 text-left">Producto</th>
                            <th class="w-24 px-2 py-1.5 text-right">Pedido</th>
                            <th class="w-24 px-2 py-1.5 text-right">
                                Pendiente
                            </th>
                            <th class="w-28 px-2 py-1.5 text-right">
                                A facturar
                            </th>
                            <th class="w-24 px-2 py-1.5 text-right">Precio</th>
                            <th class="w-28 px-2 py-1.5 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody @keydown.enter="avanzarLinea">
                        <tr
                            v-for="(l, i) in form.lineas"
                            :key="l.pedido_detalle_id"
                            class="border-t align-top"
                        >
                            <td class="px-2 py-1.5">
                                <div class="font-medium">
                                    {{ lineaPedido(i).producto.nombre }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    <span class="font-mono">{{
                                        lineaPedido(i).producto.codigo
                                    }}</span>
                                    · {{ lineaPedido(i).presentacion }} ·
                                    reservado
                                    {{ cant(lineaPedido(i).reservado) }} u.
                                </div>
                            </td>
                            <td class="px-2 py-2 text-right tabular-nums">
                                {{ cant(lineaPedido(i).cantidad) }}
                            </td>
                            <td class="px-2 py-2 text-right tabular-nums">
                                {{ cant(lineaPedido(i).pendiente) }}
                            </td>
                            <td class="px-2 py-1.5">
                                <Input
                                    v-model="l.cantidad"
                                    type="number"
                                    min="0"
                                    :max="lineaPedido(i).pendiente"
                                    step="any"
                                    class="text-right"
                                    aria-label="Cantidad a facturar"
                                    :aria-invalid="
                                        !!errores[`items.${i}.cantidad`]
                                    "
                                />
                                <p
                                    v-if="errores[`items.${i}.cantidad`]"
                                    class="mt-0.5 text-[11px] text-destructive"
                                >
                                    {{ errores[`items.${i}.cantidad`] }}
                                </p>
                            </td>
                            <td class="px-2 py-2 text-right tabular-nums">
                                {{ num(lineaPedido(i).precio_unitario) }}
                            </td>
                            <td
                                class="px-2 py-2 text-right font-medium tabular-nums"
                            >
                                {{ num(importePedido(i).total) }}
                            </td>
                        </tr>
                    </tbody>
                    <tfoot class="border-t bg-muted/30 font-semibold">
                        <tr>
                            <td colspan="5" class="px-3 py-2 text-right">
                                Total a facturar
                            </td>
                            <td class="px-2 py-2 text-right tabular-nums">
                                {{ p.moneda.simbolo }} {{ num(totalPedido) }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
        <p
            v-else
            class="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            Seleccione un pedido aprobado para facturar sus líneas pendientes.
        </p>
    </form>
    <ConfirmarAccion
        v-model:abierto="salida.abierto.value"
        titulo="¿Salir sin emitir?"
        texto-confirmar="Salir y descartar"
        destructivo
        @confirmar="salida.salir"
    >
        Hay datos que todavía no se han guardado. Si sales ahora se perderán.
    </ConfirmarAccion>
</template>
