<script setup lang="ts">
import { puedeActual, puede } from '@/lib/permisos';
import CeldaProducto from '@/components/almacen/CeldaProducto.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Ban, PackageCheck, Printer, Receipt } from '@lucide/vue';
import { computed, ref } from 'vue';
import RecepcionController from '@/actions/App/Http/Controllers/Almacen/RecepcionController';
import ComprobanteCompraController from '@/actions/App/Http/Controllers/Compras/ComprobanteCompraController';
import OrdenCompraController from '@/actions/App/Http/Controllers/Compras/OrdenCompraController';
import { ESTADOS_LOTE } from '@/components/almacen/inventario';
import { estadoRecepcion } from '@/components/almacen/recepciones';
import Trazabilidad from '@/components/compras/Trazabilidad.vue';
import type { DatosTrazabilidad } from '@/components/compras/Trazabilidad.vue';
import { Campo, ConfirmarAccion, Etiqueta } from '@/components/maestros';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import VistaPreviaPdf from '@/components/VistaPreviaPdf.vue';
import { cant, fecha } from '@/lib/formato';

type Recepcion = {
    id: number;
    numero: string;
    fecha: string;
    guia_remision: string | null;
    estado: string;
    estado_facturacion: string;
    observacion: string | null;
    proveedor: { id: number; numero_documento: string; razon_social: string };
    almacen: { id: number; codigo: string; nombre: string };
    orden_compra: { id: number; numero: string; estado: string };
    usuario: { id: number; name: string } | null;
    detalles: {
        id: number;
        cantidad: string;
        bonificacion: string;
        factor: string;
        cantidad_unidades: string;
        cantidad_facturada: string;
        producto: {
            id: number;
            codigo: string;
            nombre: string;
            concentracion: string | null;
            laboratorio: { id: number; nombre: string } | null;
        };
        presentacion: { id: number; nombre: string; factor: string };
        lote: {
            id: number;
            numero_lote: string;
            fecha_vencimiento: string;
            estado: string;
        };
    }[];
};

const props = defineProps<{
    recepcion: Recepcion;
    trazabilidad: DatosTrazabilidad;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Almacén' },
            { title: 'Recepciones', href: RecepcionController.index().url },
            { title: 'Detalle' },
        ],
    },
});

const r = computed(() => props.recepcion);
const estado = computed(() => estadoRecepcion(r.value));
const vigente = computed(() => r.value.estado !== 'ANULADA');
const facturado = computed(() =>
    r.value.detalles.some((d) => Number(d.cantidad_facturada) > 0),
);
const porFacturar = computed(
    () => vigente.value && r.value.estado_facturacion !== 'FACTURADA',
);
const unidades = computed(() =>
    r.value.detalles.reduce((t, d) => t + Number(d.cantidad_unidades), 0),
);

const pdfAbierto = ref(false);

const confirmando = ref(false);
const formAnular = useForm({ motivo: '' });
const anular = () =>
    formAnular.submit(RecepcionController.anular(r.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            confirmando.value = false;
            formAnular.reset();
        },
    });
</script>

<template>
    <Head :title="`Nota de ingreso ${r.numero}`" />
    <div class="flex flex-1 flex-col gap-3 p-3 md:p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
                <div
                    class="flex size-8 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                >
                    <PackageCheck class="size-4" />
                </div>
                <div>
                    <h1
                        class="flex items-center gap-2 text-base leading-tight font-semibold tracking-tight"
                    >
                        Nota de ingreso
                        <span class="font-mono">{{ r.numero }}</span>
                        <Etiqueta :tono="estado.tono">{{
                            estado.label
                        }}</Etiqueta>
                    </h1>
                    <p class="text-xs text-muted-foreground">
                        {{ r.proveedor.razon_social }} ·
                        <span class="font-mono">{{
                            r.proveedor.numero_documento
                        }}</span>
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Button
                    v-if="puedeActual('exportar')"
                    variant="outline"
                    size="sm"
                    @click="pdfAbierto = true"
                >
                    <Printer /> Imprimir
                </Button>
                <Button
                    v-if="puedeActual('anular') && vigente"
                    variant="outline"
                    size="sm"
                    class="text-destructive hover:text-destructive"
                    :disabled="facturado"
                    :title="
                        facturado
                            ? 'Ya tiene comprobantes de compra: anúlelos primero'
                            : 'Anular la recepción y retirar el stock'
                    "
                    @click="confirmando = true"
                >
                    <Ban /> Anular
                </Button>
                <Button
                    v-if="puede('compras.comprobantes.crear') && porFacturar"
                    size="sm"
                    as-child
                >
                    <Link
                        :href="
                            ComprobanteCompraController.create({
                                query: { orden: r.orden_compra.id },
                            })
                        "
                    >
                        <Receipt /> Registrar comprobante
                    </Link>
                </Button>
            </div>
        </div>

        <Trazabilidad
            :traza="trazabilidad"
            :actual="{ tipo: 'recepcion', id: r.id }"
        />

        <section
            class="grid gap-x-6 gap-y-3 rounded-lg border bg-card p-4 text-sm shadow-xs sm:grid-cols-2 lg:grid-cols-4"
        >
            <div>
                <p class="text-xs text-muted-foreground">Fecha de recepción</p>
                <p>{{ fecha(r.fecha) }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Orden de compra</p>
                <Link
                    :href="OrdenCompraController.show(r.orden_compra.id)"
                    class="font-mono text-primary hover:underline"
                    >{{ r.orden_compra.numero }}</Link
                >
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Almacén</p>
                <p>{{ r.almacen.codigo }} — {{ r.almacen.nombre }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Guía de remisión</p>
                <p class="font-mono">{{ r.guia_remision ?? '—' }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Recibido por</p>
                <p>{{ r.usuario?.name ?? '—' }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Unidades ingresadas</p>
                <p class="tabular-nums">{{ cant(unidades) }}</p>
            </div>
            <div v-if="r.observacion" class="sm:col-span-2">
                <p class="text-xs text-muted-foreground">Observación</p>
                <p>{{ r.observacion }}</p>
            </div>
        </section>

        <section class="overflow-x-auto rounded-lg border bg-card shadow-xs">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                >
                    <tr>
                        <th class="px-3 py-2 text-left">Producto</th>
                        <th class="px-3 py-2 text-right">Cantidad</th>
                        <th class="px-3 py-2 text-right">Bonif.</th>
                        <th class="px-3 py-2 text-right">Unidades</th>
                        <th class="px-3 py-2 text-left">Lote</th>
                        <th class="px-3 py-2 text-left">Vence</th>
                        <th class="px-3 py-2 text-right">Facturado</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="d in r.detalles"
                        :key="d.id"
                        class="border-t hover:bg-muted/30"
                    >
                        <td class="px-3 py-2">
                            <CeldaProducto :producto="d.producto">
                                · {{ d.presentacion.nombre }}
                            </CeldaProducto>
                        </td>
                        <td class="px-3 py-2 text-right tabular-nums">
                            {{ cant(d.cantidad) }}
                        </td>
                        <td class="px-3 py-2 text-right tabular-nums">
                            {{
                                Number(d.bonificacion)
                                    ? cant(d.bonificacion)
                                    : '—'
                            }}
                        </td>
                        <td
                            class="px-3 py-2 text-right font-medium tabular-nums"
                        >
                            {{ cant(d.cantidad_unidades) }}
                        </td>
                        <td class="px-3 py-2">
                            <span class="font-mono text-xs">{{
                                d.lote.numero_lote
                            }}</span>
                            <Etiqueta
                                v-if="d.lote.estado !== 'LIBERADO'"
                                :tono="
                                    ESTADOS_LOTE[d.lote.estado]?.tono ?? 'gris'
                                "
                                class="ml-1"
                                >{{
                                    ESTADOS_LOTE[d.lote.estado]?.label ??
                                    d.lote.estado
                                }}</Etiqueta
                            >
                        </td>
                        <td class="px-3 py-2">
                            {{ fecha(d.lote.fecha_vencimiento) }}
                        </td>
                        <td
                            class="px-3 py-2 text-right tabular-nums"
                            :class="
                                Number(d.cantidad_facturada) <
                                    Number(d.cantidad) && vigente
                                    ? 'text-amber-600 dark:text-amber-400'
                                    : 'text-muted-foreground'
                            "
                        >
                            {{ cant(d.cantidad_facturada) }} /
                            {{ cant(d.cantidad) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>

    <VistaPreviaPdf
        v-model:abierto="pdfAbierto"
        :titulo="`Nota de ingreso ${r.numero}`"
        :url="RecepcionController.pdf(r.id).url"
    />

    <ConfirmarAccion
        v-model:abierto="confirmando"
        titulo="Anular recepción"
        texto-confirmar="Anular recepción"
        destructivo
        :procesando="formAnular.processing"
        @confirmar="anular"
    >
        Se retirarán del almacén {{ cant(unidades) }} unidades ingresadas con
        {{ r.numero }} y la orden {{ r.orden_compra.numero }} volverá a quedar
        pendiente de recibir.
        <template #extra>
            <Campo label="Motivo" :error="formAnular.errors.motivo">
                <Input
                    v-model="formAnular.motivo"
                    maxlength="150"
                    placeholder="Opcional. Ej.: se registró en el almacén equivocado"
                />
            </Campo>
        </template>
    </ConfirmarAccion>
</template>
