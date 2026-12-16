<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Save, TriangleAlert } from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import SelectorVentaController from '@/actions/App/Http/Controllers/Ventas/SelectorVentaController';
import EstadoDocumento from '@/components/compras/EstadoDocumento.vue';
import SelectorDocumento from '@/components/compras/SelectorDocumento.vue';
import { Campo, CampoSelect, ConfirmarAccion } from '@/components/maestros';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useCambiosSinGuardar } from '@/composables/useCambiosSinGuardar';
import { useTecladoDocumento } from '@/composables/useTecladoDocumento';
import { num } from '@/lib/formato';
import LineasVenta from './LineasVenta.vue';
import { hoy } from './ventas';
import type {
    CatalogosVenta,
    ClienteVenta,
    DatosDocumentoVenta,
    ItemVenta,
} from './ventas';

export type DocumentoFormulario = Omit<DatosDocumentoVenta, 'items'> & {
    id: number;
    numero: string;
    estado: string;
    cliente: ClienteVenta | null;
    items: ItemVenta[];
};

type Ruta = {
    url: string;
    method: 'get' | 'post' | 'put' | 'patch' | 'delete';
};

const props = defineProps<
    CatalogosVenta & {
        documento: DocumentoFormulario | null;
        /** cotización | pedido */
        nombre: string;
        icono: Component;
        descripcion: string;
        guardarEn: Ruta;
        cancelar: Ruta | string;
        diasValidez?: number;
        aviso?: string;
    }
>();

const d = props.documento;
const titulo = d
    ? `Editar ${props.nombre} ${d.numero}`
    : `Nueva ${props.nombre}`.replace('Nueva pedido', 'Nuevo pedido');

const cliente = ref<ClienteVenta | null>(d?.cliente ?? null);
const monedaBase = props.monedas.find((m) => m.es_base) ?? props.monedas[0];

const form = useForm<DatosDocumentoVenta>({
    fecha: d?.fecha ?? hoy(),
    valido_hasta: d?.valido_hasta ?? null,
    cliente_id: d?.cliente_id ?? null,
    cliente_direccion_id: d?.cliente_direccion_id ?? null,
    vendedor_id: d?.vendedor_id ?? null,
    almacen_id: d?.almacen_id ?? props.almacenDefecto,
    lista_precio_id:
        d?.lista_precio_id ??
        props.listasPrecio.find((l) => l.es_defecto)?.id ??
        null,
    moneda_id: d?.moneda_id ?? monedaBase?.id ?? null,
    tipo_cambio: d?.tipo_cambio ?? 1,
    condicion_pago: d?.condicion_pago ?? 'CONTADO',
    dias_credito: d?.dias_credito ?? 0,
    observacion: d?.observacion ?? '',
    version: d?.version,
    items: d?.items ?? [],
});

const elegirCliente = (c: ClienteVenta | null) => {
    cliente.value = c;
    form.cliente_id = c?.id ?? null;
    form.cliente_direccion_id =
        c?.direcciones.find((x) => x.principal)?.id ?? null;
    if (!c) return;
    if (c.lista_precio_id) form.lista_precio_id = c.lista_precio_id;
    if (c.vendedor_id) form.vendedor_id = c.vendedor_id;
    form.condicion_pago = c.condicion_pago || 'CONTADO';
    form.dias_credito = c.dias_credito ?? 0;
};

const moneda = computed(
    () => props.monedas.find((m) => m.id === form.moneda_id) ?? monedaBase,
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
const opcionesDireccion = computed(() =>
    (cliente.value?.direcciones ?? []).map((x) => ({
        value: x.id,
        label: `${x.nombre} — ${x.direccion}`,
    })),
);
const condiciones = [
    { value: 'CONTADO', label: 'Contado' },
    { value: 'CREDITO', label: 'Crédito' },
];

const lineas = ref<InstanceType<typeof LineasVenta> | null>(null);
const total = computed(() => lineas.value?.totales.total ?? 0);
const excedeCredito = computed(
    () =>
        form.condicion_pago === 'CREDITO' &&
        moneda.value?.es_base &&
        cliente.value?.credito_disponible !== null &&
        cliente.value?.credito_disponible !== undefined &&
        total.value > cliente.value.credito_disponible,
);

const guardar = () => {
    form.transform((datos) => ({
        ...datos,
        items: datos.items.map(({ producto: _p, ...resto }) => resto),
    }));
    form.submit(props.guardarEn, { preserveScroll: true });
};

const salida = useCambiosSinGuardar(() => form.isDirty && !form.processing);
const teclaDocumento = useTecladoDocumento(() => form.errors);
</script>

<template>
    <Head :title="titulo" />
    <form
        ref="documento"
        class="compacto flex flex-1 flex-col gap-3 p-3 md:p-4"
        novalidate
        @keydown.capture="teclaDocumento"
        @submit.prevent="guardar"
    >
        <EstadoDocumento
            :errores="form.errors"
            producto
            selector
            texto-selector="Buscar cliente"
        />
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
                <div
                    class="flex size-8 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                >
                    <component :is="icono" class="size-4" />
                </div>
                <div>
                    <h1
                        class="text-base leading-tight font-semibold tracking-tight"
                    >
                        {{ titulo }}
                    </h1>
                    <p class="text-xs text-muted-foreground">
                        {{ descripcion }}
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="cancelar">Cancelar</Link>
                </Button>
                <Button type="submit" size="sm" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    <Save v-else />
                    Guardar {{ nombre }}
                </Button>
            </div>
        </div>
        <p
            v-if="aviso"
            class="rounded-md border border-amber-300/60 bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300"
        >
            {{ aviso }}
        </p>

        <div class="grid items-start gap-3 xl:grid-cols-[1fr_320px]">
            <div class="grid content-start gap-3">
                <section class="rounded-lg border bg-card shadow-xs">
                    <header class="border-b px-4 py-2.5">
                        <h2 class="text-sm font-semibold">Datos generales</h2>
                    </header>
                    <div class="grid grid-cols-12 gap-3 p-4">
                        <Campo
                            label="Cliente"
                            requerido
                            :error="form.errors.cliente_id"
                            class="col-span-12 sm:col-span-8"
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
                            label="Fecha"
                            requerido
                            :error="form.errors.fecha"
                            class="col-span-6 sm:col-span-2"
                        >
                            <Input v-model="form.fecha" type="date" />
                        </Campo>
                        <Campo
                            label="Válido hasta"
                            :error="form.errors.valido_hasta"
                            :ayuda="
                                form.valido_hasta
                                    ? undefined
                                    : `Por defecto, ${diasValidez ?? 7} días.`
                            "
                            class="col-span-6 sm:col-span-2"
                        >
                            <Input v-model="form.valido_hasta" type="date" />
                        </Campo>
                        <Campo
                            label="Dirección de entrega"
                            :error="form.errors.cliente_direccion_id"
                            class="col-span-12 sm:col-span-6"
                        >
                            <CampoSelect
                                v-model="form.cliente_direccion_id"
                                :opciones="opcionesDireccion"
                                vacio="Dirección fiscal"
                            />
                        </Campo>
                        <Campo
                            label="Almacén de despacho"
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
                            :error="form.errors.lista_precio_id"
                            ayuda="Se aplica a los productos que agregue."
                            class="col-span-6 sm:col-span-3"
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
                            class="col-span-6 sm:col-span-3"
                        >
                            <CampoSelect
                                :model-value="form.moneda_id"
                                :opciones="opcionesMoneda"
                                @update:model-value="
                                    (v) =>
                                        cambiarMoneda(
                                            v === null ? null : Number(v),
                                        )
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
                        <Campo
                            label="Observación"
                            :error="form.errors.observacion"
                            class="col-span-12"
                            :class="
                                form.condicion_pago === 'CREDITO'
                                    ? 'sm:col-span-6'
                                    : 'sm:col-span-8'
                            "
                        >
                            <Input
                                v-model="form.observacion"
                                maxlength="255"
                                placeholder="Condiciones comerciales, referencia del cliente…"
                            />
                        </Campo>
                    </div>
                </section>

                <LineasVenta
                    ref="lineas"
                    :form="form"
                    :igv="igv"
                    :simbolo="moneda?.simbolo ?? ''"
                    :informativo="nombre === 'cotización'"
                />
            </div>

            <aside class="grid gap-3 xl:sticky xl:top-3">
                <section class="rounded-lg border bg-card p-4 shadow-xs">
                    <h2 class="mb-2 text-sm font-semibold">Cliente</h2>
                    <p v-if="!cliente" class="text-xs text-muted-foreground">
                        Seleccione el cliente para tomar su lista de precios,
                        vendedor y condición de pago.
                    </p>
                    <dl v-else class="grid gap-1.5 text-xs">
                        <div class="flex justify-between gap-2">
                            <dt class="text-muted-foreground">Documento</dt>
                            <dd>
                                {{ cliente.tipo_documento }}
                                {{ cliente.numero_documento }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-muted-foreground">Condición</dt>
                            <dd>
                                {{
                                    cliente.condicion_pago === 'CREDITO'
                                        ? `Crédito ${cliente.dias_credito} días`
                                        : 'Contado'
                                }}
                            </dd>
                        </div>
                        <div
                            v-if="cliente.limite_credito > 0"
                            class="flex justify-between gap-2"
                        >
                            <dt class="text-muted-foreground">
                                Crédito disponible (PEN)
                            </dt>
                            <dd
                                class="tabular-nums"
                                :class="{
                                    'font-medium text-destructive':
                                        (cliente.credito_disponible ?? 0) <= 0,
                                }"
                            >
                                S/ {{ num(cliente.credito_disponible) }} de
                                {{ num(cliente.limite_credito) }}
                            </dd>
                        </div>
                    </dl>
                    <p
                        v-if="cliente?.bloqueado"
                        class="mt-2 flex items-center gap-1 text-xs font-medium text-destructive"
                    >
                        <TriangleAlert class="size-3.5" /> Cliente bloqueado: no
                        se le vende a crédito.
                    </p>
                    <p
                        v-if="excedeCredito"
                        class="mt-2 flex items-center gap-1 text-xs font-medium text-amber-600 dark:text-amber-400"
                    >
                        <TriangleAlert class="size-3.5" /> El total supera el
                        crédito disponible.
                    </p>
                </section>
            </aside>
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
