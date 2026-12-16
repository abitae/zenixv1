<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, nextTick, watch } from 'vue';
import CotizacionCompraController from '@/actions/App/Http/Controllers/Compras/CotizacionCompraController';
import { Campo, CampoSelect, DialogoFormulario } from '@/components/maestros';
import { Input } from '@/components/ui/input';
import LineasCotizacion from './LineasCotizacion.vue';
import { CONDICIONES_PAGO, hoyLocal } from './requerimientos';
import type {
    Cotizacion,
    DatosCotizacion,
    MonedaOpcion,
    ProveedorOpcion,
    Requerimiento,
} from './requerimientos';

const props = defineProps<{
    requerimiento: Requerimiento;
    proveedores: ProveedorOpcion[];
    monedas: MonedaOpcion[];
    tiposCambio: Record<number, number>;
    igv: number;
}>();

const abierto = defineModel<boolean>('abierto', { required: true });

let editando: Cotizacion | null = null;
let cargando = false;

const form = useForm<DatosCotizacion>({
    proveedor_id: null,
    numero_proveedor: null,
    fecha: hoyLocal(),
    valida_hasta: null,
    moneda_id: null,
    tipo_cambio: 1,
    condicion_pago: 'CONTADO',
    dias_entrega: null,
    lineas: [],
});

const base = computed(
    () => props.monedas.find((m) => m.es_base) ?? props.monedas[0],
);
const esBase = computed(() => form.moneda_id === base.value?.id);
const simbolo = computed(
    () => props.monedas.find((m) => m.id === form.moneda_id)?.simbolo ?? 'S/',
);

/** Abre el diálogo para un proveedor (nueva cotización) o para editar una existente. */
function abrir(opciones: { proveedorId?: number; cotizacion?: Cotizacion }) {
    editando = opciones.cotizacion ?? null;
    const c = editando;
    const proveedor = props.proveedores.find(
        (p) => p.id === (c?.proveedor_id ?? opciones.proveedorId),
    );

    const monedaId =
        c?.moneda_id ?? proveedor?.moneda_id ?? base.value?.id ?? null;

    cargando = true;
    form.clearErrors();
    form.defaults({
        proveedor_id: proveedor?.id ?? null,
        numero_proveedor: c?.numero_proveedor ?? null,
        fecha: c?.fecha.slice(0, 10) ?? hoyLocal(),
        valida_hasta: c?.valida_hasta?.slice(0, 10) ?? hoyLocal(15),
        moneda_id: monedaId,
        tipo_cambio: c
            ? Number(c.tipo_cambio)
            : monedaId && monedaId !== base.value?.id
              ? (props.tiposCambio[monedaId] ?? 1)
              : 1,
        condicion_pago:
            c?.condicion_pago ??
            (proveedor?.dias_credito
                ? `CREDITO_${proveedor.dias_credito}`
                : 'CONTADO'),
        dias_entrega: c?.dias_entrega ?? null,
        lineas: props.requerimiento.detalles.map((item) => {
            const o = c?.detalles.find(
                (d) => d.solicitud_detalle_id === item.id,
            );

            return {
                solicitud_detalle_id: item.id,
                disponible: o ? o.disponible : true,
                producto_presentacion_id:
                    o?.producto_presentacion_id ??
                    item.producto_presentacion_id,
                cantidad_ofertada: o?.disponible
                    ? Number(o.cantidad_ofertada)
                    : Number(item.cantidad),
                precio_unitario: o?.disponible
                    ? Number(o.precio_unitario)
                    : null,
                descuento_porcentaje: o?.disponible
                    ? Number(o.descuento_porcentaje) || null
                    : null,
                bonificacion: o?.disponible
                    ? Number(o.bonificacion) || null
                    : null,
                fecha_vencimiento_ofertada:
                    o?.fecha_vencimiento_ofertada?.slice(0, 10) ?? null,
                dias_entrega: o?.dias_entrega ?? null,
            };
        }),
    });
    form.reset();
    abierto.value = true;
    void nextTick(() => (cargando = false));
}

defineExpose({ abrir });

// Al cambiar de moneda se propone el tipo de cambio del día
watch(
    () => form.moneda_id,
    (id, anterior) => {
        if (cargando || id === anterior) {
            return;
        }
        form.tipo_cambio =
            id && !esBase.value ? (props.tiposCambio[id] ?? 1) : 1;
    },
);

// En una cotización nueva, al elegir el proveedor se proponen su moneda y su condición de pago
watch(
    () => form.proveedor_id,
    (id) => {
        if (cargando || editando || !id) {
            return;
        }
        const p = props.proveedores.find((x) => x.id === id);
        if (p?.moneda_id) {
            form.moneda_id = p.moneda_id;
        }
        form.condicion_pago = p?.dias_credito
            ? `CREDITO_${p.dias_credito}`
            : 'CONTADO';
    },
);

const titulo = computed(() => {
    const p = props.proveedores.find((x) => x.id === form.proveedor_id);

    return editando
        ? `Cotización de ${p?.razon_social ?? 'proveedor'}`
        : 'Registrar cotización';
});

const opcionesProveedor = computed(() => {
    const yaCotizaron = props.requerimiento.cotizaciones
        .filter((c) => c.id !== editando?.id)
        .map((c) => c.proveedor_id);
    const invitados = props.requerimiento.invitaciones.map(
        (i) => i.proveedor_id,
    );

    return props.proveedores
        .filter((p) => !yaCotizaron.includes(p.id))
        .sort(
            (a, b) =>
                Number(invitados.includes(b.id)) -
                Number(invitados.includes(a.id)),
        )
        .map((p) => ({
            value: p.id,
            label: `${invitados.includes(p.id) ? '★ ' : ''}${p.razon_social} — ${p.numero_documento}`,
        }));
});

const opcionesMoneda = computed(() =>
    props.monedas.map((m) => ({
        value: m.id,
        label: `${m.codigo} (${m.simbolo})`,
    })),
);

const guardar = () => {
    form.transform((d) => ({
        ...d,
        tipo_cambio: esBase.value ? 1 : d.tipo_cambio,
    }));
    const accion = editando
        ? CotizacionCompraController.update({
              requerimiento: props.requerimiento.id,
              cotizacion: editando.id,
          })
        : CotizacionCompraController.store(props.requerimiento.id);

    form.submit(accion, {
        preserveScroll: true,
        onSuccess: () => (abierto.value = false),
    });
};
</script>

<template>
    <DialogoFormulario
        v-model:abierto="abierto"
        :titulo="titulo"
        descripcion="Registra la propuesta tal como la envió el proveedor: precios sin IGV, en su moneda y presentación."
        ancho="2xl"
        :procesando="form.processing"
        texto-guardar="Guardar cotización"
        @guardar="guardar"
    >
        <div class="grid gap-4">
            <p
                v-if="(form.errors as Record<string, string>).estado"
                class="text-sm text-destructive"
            >
                {{ (form.errors as Record<string, string>).estado }}
            </p>
            <div class="grid grid-cols-12 gap-3">
                <Campo
                    label="Proveedor"
                    requerido
                    :error="form.errors.proveedor_id"
                    class="col-span-12 md:col-span-5"
                >
                    <CampoSelect
                        v-model="form.proveedor_id"
                        :opciones="opcionesProveedor"
                        vacio="— Seleccione —"
                        :disabled="!!editando"
                    />
                </Campo>
                <Campo
                    label="N° cotización"
                    :error="form.errors.numero_proveedor"
                    class="col-span-6 md:col-span-2"
                >
                    <Input
                        v-model="form.numero_proveedor"
                        maxlength="30"
                        placeholder="Del proveedor"
                    />
                </Campo>
                <Campo
                    label="Fecha"
                    requerido
                    :error="form.errors.fecha"
                    class="col-span-6 md:col-span-2"
                >
                    <Input v-model="form.fecha" type="date" />
                </Campo>
                <Campo
                    label="Válida hasta"
                    :error="form.errors.valida_hasta"
                    class="col-span-6 md:col-span-3"
                >
                    <Input v-model="form.valida_hasta" type="date" />
                </Campo>
                <Campo
                    label="Moneda"
                    requerido
                    :error="form.errors.moneda_id"
                    class="col-span-6 md:col-span-2"
                >
                    <CampoSelect
                        v-model="form.moneda_id"
                        :opciones="opcionesMoneda"
                    />
                </Campo>
                <Campo
                    label="Tipo de cambio"
                    :error="form.errors.tipo_cambio"
                    :ayuda="
                        esBase
                            ? 'Moneda base'
                            : 'Venta del día; edítalo si el proveedor usa otro.'
                    "
                    class="col-span-6 md:col-span-2"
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
                    label="Condición de pago"
                    :error="form.errors.condicion_pago"
                    class="col-span-6 md:col-span-3"
                >
                    <CampoSelect
                        v-model="form.condicion_pago"
                        :opciones="CONDICIONES_PAGO"
                        vacio="—"
                    />
                </Campo>
                <Campo
                    label="Entrega (días)"
                    :error="form.errors.dias_entrega"
                    ayuda="Plazo general."
                    class="col-span-6 md:col-span-2"
                >
                    <Input v-model="form.dias_entrega" type="number" min="0" />
                </Campo>
            </div>

            <LineasCotizacion
                :form="form"
                :items="requerimiento.detalles"
                :simbolo="simbolo"
                :igv="igv"
            />
        </div>
    </DialogoFormulario>
</template>
