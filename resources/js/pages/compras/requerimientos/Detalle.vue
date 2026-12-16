<script setup lang="ts">
import { puedeActual, puede } from '@/lib/permisos';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    Ban,
    ClipboardList,
    FileCheck2,
    Pencil,
    Plus,
    Printer,
    Send,
    Trash2,
} from '@lucide/vue';
import { computed, ref, useTemplateRef, watch } from 'vue';
import CotizacionCompraController from '@/actions/App/Http/Controllers/Compras/CotizacionCompraController';
import RequerimientoController from '@/actions/App/Http/Controllers/Compras/RequerimientoController';
import CotizacionesRecibidas from '@/components/compras/CotizacionesRecibidas.vue';
import CuadroComparativo from '@/components/compras/CuadroComparativo.vue';
import DialogoCotizacion from '@/components/compras/DialogoCotizacion.vue';
import DialogoGenerarOrdenes from '@/components/compras/DialogoGenerarOrdenes.vue';
import OrdenesRequerimiento from '@/components/compras/OrdenesRequerimiento.vue';
import {
    ACEPTA_COTIZACIONES,
    ESTADOS,
} from '@/components/compras/requerimientos';
import type {
    Cotizacion,
    MonedaOpcion,
    ProveedorOpcion,
    Requerimiento,
} from '@/components/compras/requerimientos';
import ResumenRequerimiento from '@/components/compras/ResumenRequerimiento.vue';
import Trazabilidad from '@/components/compras/Trazabilidad.vue';
import type { DatosTrazabilidad } from '@/components/compras/Trazabilidad.vue';
import { ConfirmarAccion, Etiqueta } from '@/components/maestros';
import { Button } from '@/components/ui/button';
import { fecha } from '@/lib/formato';
import VistaPreviaPdf from '@/components/VistaPreviaPdf.vue';

const props = defineProps<{
    requerimiento: Requerimiento;
    proveedores: ProveedorOpcion[];
    monedas: MonedaOpcion[];
    tiposCambio: Record<number, number>;
    igv: number;
    trazabilidad: DatosTrazabilidad;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Compras' },
            {
                title: 'Requerimientos',
                href: RequerimientoController.index().url,
            },
            { title: 'Detalle' },
        ],
    },
});

const r = computed(() => props.requerimiento);
const estado = computed(
    () =>
        ESTADOS[r.value.estado] ?? {
            label: r.value.estado,
            tono: 'gris' as const,
        },
);
const puedeCotizar = computed(() =>
    ACEPTA_COTIZACIONES.includes(r.value.estado),
);
const editable = computed(() =>
    ['BORRADOR', 'ENVIADA', 'EN_EVALUACION'].includes(r.value.estado),
);
const anulable = computed(
    () =>
        r.value.estado !== 'ANULADA' &&
        r.value.estado !== 'CERRADA' &&
        !r.value.ordenes_count,
);

/* Pestañas (la pestaña inicial puede venir en ?pestana=) */
type Pestana = 'resumen' | 'cotizaciones' | 'comparativo' | 'ordenes';
const inicial = new URLSearchParams(window.location.search).get(
    'pestana',
) as Pestana | null;
const pestana = ref<Pestana>(
    inicial ??
        (r.value.ordenes.length
            ? 'ordenes'
            : ['EN_EVALUACION', 'ADJUDICADA'].includes(r.value.estado)
              ? 'comparativo'
              : 'resumen'),
);
const pestanas = computed(() => [
    { valor: 'resumen' as const, label: 'Resumen' },
    {
        valor: 'cotizaciones' as const,
        label: 'Cotizaciones',
        cantidad: r.value.cotizaciones.length,
    },
    { valor: 'comparativo' as const, label: 'Cuadro comparativo' },
    ...(r.value.ordenes.length
        ? [
              {
                  valor: 'ordenes' as const,
                  label: 'Órdenes de compra',
                  cantidad: r.value.ordenes.length,
              },
          ]
        : []),
]);

/* Órdenes de compra: se generan una vez adjudicado y mientras no existan órdenes vigentes */
const puedeGenerarOrdenes = computed(
    () => r.value.estado === 'ADJUDICADA' && !r.value.ordenes_count,
);
const generarAbierto = ref(false);

// Tras guardar, el servidor indica en ?pestana= qué pestaña mostrar
const page = usePage();
watch(
    () => page.url,
    (url) => {
        const destino = new URL(url, window.location.origin).searchParams.get(
            'pestana',
        ) as Pestana | null;
        if (destino) {
            pestana.value = destino;
        }
    },
);

const pdfAbierto = ref(false);

/* Cotización */
const dialogo = useTemplateRef('dialogo');
const dialogoAbierto = ref(false);
const registrar = (proveedorId?: number) =>
    dialogo.value?.abrir({ proveedorId });
const editar = (cotizacion: Cotizacion) => dialogo.value?.abrir({ cotizacion });

/* Acciones con confirmación */
type Accion = 'enviar' | 'anular' | 'eliminar' | 'eliminarCotizacion';
const accion = ref<Accion | null>(null);
const cotizacionAEliminar = ref<Cotizacion | null>(null);
const procesando = ref(false);
const confirmando = computed({
    get: () => accion.value !== null,
    set: (v) => !v && (accion.value = null),
});

const textos = computed(() => {
    switch (accion.value) {
        case 'enviar':
            return {
                titulo: '¿Marcar como enviado?',
                boton: 'Marcar enviado',
                mensaje: `Se registrará que la solicitud fue enviada a ${r.value.invitaciones.length} proveedor(es). Podrás seguir agregando productos y proveedores.`,
            };
        case 'anular':
            return {
                titulo: '¿Anular el requerimiento?',
                boton: 'Anular',
                mensaje:
                    'El requerimiento y su adjudicación quedarán sin efecto. Las cotizaciones registradas se conservan como historial.',
            };
        case 'eliminar':
            return {
                titulo: '¿Eliminar el borrador?',
                boton: 'Eliminar',
                mensaje: `Se eliminará ${r.value.numero} de forma permanente.`,
            };
        default:
            return {
                titulo: '¿Eliminar la cotización?',
                boton: 'Eliminar',
                mensaje: `Se eliminará la cotización de ${cotizacionAEliminar.value?.proveedor.razon_social ?? ''} y sus precios.`,
            };
    }
});

const confirmar = () => {
    const id = r.value.id;
    const ruta = {
        enviar: () => RequerimientoController.enviar(id),
        anular: () => RequerimientoController.anular(id),
        eliminar: () => RequerimientoController.destroy(id),
        eliminarCotizacion: () =>
            CotizacionCompraController.destroy({
                requerimiento: id,
                cotizacion: cotizacionAEliminar.value!.id,
            }),
    }[accion.value!]();

    router.visit(ruta, {
        preserveScroll: true,
        onStart: () => (procesando.value = true),
        onFinish: () => {
            procesando.value = false;
            accion.value = null;
        },
    });
};

const eliminarCotizacion = (c: Cotizacion) => {
    cotizacionAEliminar.value = c;
    accion.value = 'eliminarCotizacion';
};
</script>

<template>
    <Head :title="`Requerimiento ${r.numero}`" />
    <div class="flex flex-1 flex-col gap-3 p-3 md:p-4">
        <!-- Cabecera -->
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex items-start gap-2.5">
                <div
                    class="flex size-9 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                >
                    <ClipboardList class="size-4" />
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <h1
                            class="font-mono text-base font-semibold tracking-tight"
                        >
                            {{ r.numero }}
                        </h1>
                        <Etiqueta :tono="estado.tono">{{
                            estado.label
                        }}</Etiqueta>
                    </div>
                    <p class="text-sm">
                        {{ r.observacion || 'Requerimiento de compra' }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ fecha(r.fecha) }} · responder hasta
                        {{ fecha(r.fecha_limite) }} · destino
                        {{ r.almacen.nombre }} · {{ r.usuario?.name ?? '—' }}
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="puedeActual('eliminar') && r.estado === 'BORRADOR'"
                    variant="ghost"
                    size="sm"
                    @click="accion = 'eliminar'"
                >
                    <Trash2 /> Eliminar
                </Button>
                <Button
                    v-else-if="puedeActual('anular') && anulable"
                    variant="ghost"
                    size="sm"
                    class="text-destructive"
                    @click="accion = 'anular'"
                >
                    <Ban /> Anular
                </Button>
                <Button
                    v-if="puedeActual('exportar')"
                    variant="outline"
                    size="sm"
                    @click="pdfAbierto = true"
                >
                    <Printer /> Imprimir
                </Button>
                <Button
                    v-if="puedeActual('editar') && editable"
                    variant="outline"
                    size="sm"
                    as-child
                >
                    <Link :href="RequerimientoController.edit(r.id)"
                        ><Pencil /> Editar</Link
                    >
                </Button>
                <Button
                    v-if="puedeActual('enviar') && r.estado === 'BORRADOR'"
                    variant="outline"
                    size="sm"
                    @click="accion = 'enviar'"
                >
                    <Send /> Marcar enviado
                </Button>
                <Button
                    v-if="puede('compras.cotizaciones.crear') && puedeCotizar"
                    size="sm"
                    @click="registrar()"
                    ><Plus /> Registrar cotización</Button
                >
                <Button
                    v-if="
                        puede('compras.ordenes_compra.generar') &&
                        puedeGenerarOrdenes
                    "
                    size="sm"
                    @click="generarAbierto = true"
                >
                    <FileCheck2 /> Generar órdenes de compra
                </Button>
            </div>
        </div>

        <Trazabilidad
            v-if="r.estado !== 'BORRADOR'"
            :traza="trazabilidad"
            :actual="{ tipo: 'requerimiento', id: r.id }"
        />

        <!-- Pestañas -->
        <div class="flex gap-1 border-b" role="tablist">
            <button
                v-for="p in pestanas"
                :key="p.valor"
                type="button"
                role="tab"
                :aria-selected="pestana === p.valor"
                class="-mb-px inline-flex items-center gap-1.5 border-b-2 px-3 py-1.5 text-sm font-medium transition-colors"
                :class="
                    pestana === p.valor
                        ? 'border-primary text-foreground'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                @click="pestana = p.valor"
            >
                {{ p.label }}
                <span
                    v-if="p.cantidad !== undefined"
                    class="rounded-full bg-muted px-1.5 text-[10px] tabular-nums"
                    >{{ p.cantidad }}</span
                >
            </button>
        </div>

        <ResumenRequerimiento
            v-if="pestana === 'resumen'"
            :requerimiento="r"
            :puede-cotizar="puedeCotizar && puede('compras.cotizaciones.crear')"
            @registrar="registrar"
        />
        <CotizacionesRecibidas
            v-else-if="pestana === 'cotizaciones'"
            :requerimiento="r"
            :puede-cotizar="puedeCotizar"
            @editar="editar"
            @eliminar="eliminarCotizacion"
        />
        <OrdenesRequerimiento
            v-else-if="pestana === 'ordenes'"
            :ordenes="r.ordenes"
        />
        <CuadroComparativo v-else :key="r.estado" :requerimiento="r" />
    </div>

    <DialogoGenerarOrdenes
        v-if="puedeGenerarOrdenes"
        v-model:abierto="generarAbierto"
        :requerimiento="r"
        :igv="igv"
    />

    <DialogoCotizacion
        ref="dialogo"
        v-model:abierto="dialogoAbierto"
        :requerimiento="r"
        :proveedores="proveedores"
        :monedas="monedas"
        :tipos-cambio="tiposCambio"
        :igv="igv"
    />

    <VistaPreviaPdf
        v-model:abierto="pdfAbierto"
        :titulo="`Solicitud de cotización ${r.numero}`"
        :url="RequerimientoController.pdf(r.id).url"
    />

    <ConfirmarAccion
        v-model:abierto="confirmando"
        :titulo="textos.titulo"
        :texto-confirmar="textos.boton"
        :destructivo="accion !== 'enviar'"
        :procesando="procesando"
        @confirmar="confirmar"
    >
        {{ textos.mensaje }}
    </ConfirmarAccion>
</template>
