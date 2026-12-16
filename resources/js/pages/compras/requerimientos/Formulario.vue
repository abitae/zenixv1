<script setup lang="ts">
import EstadoDocumento from '@/components/compras/EstadoDocumento.vue';
import { useTecladoDocumento } from '@/composables/useTecladoDocumento';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ClipboardList, Save } from '@lucide/vue';
import { computed } from 'vue';
import RequerimientoController from '@/actions/App/Http/Controllers/Compras/RequerimientoController';
import ItemsRequerimiento from '@/components/compras/ItemsRequerimiento.vue';
import ProveedoresRequerimiento from '@/components/compras/ProveedoresRequerimiento.vue';
import type {
    DatosRequerimiento,
    InvitacionFormulario,
    ItemFormulario,
    ProveedorCatalogo,
} from '@/components/compras/requerimientos';
import { Campo, CampoSelect, ConfirmarAccion } from '@/components/maestros';
import { useCambiosSinGuardar } from '@/composables/useCambiosSinGuardar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';

type Requerimiento = {
    id: number;
    numero: string;
    estado: string;
    fecha: string;
    fecha_limite: string | null;
    almacen_id: number;
    observacion: string | null;
    items: ItemFormulario[];
    proveedores: InvitacionFormulario[];
};

const props = defineProps<{
    requerimiento: Requerimiento | null;
    almacenes: {
        id: number;
        codigo: string;
        nombre: string;
        es_principal: boolean;
    }[];
    proveedores: ProveedorCatalogo[];
    almacenDefecto: number | null;
}>();

const r = props.requerimiento;
const titulo = r
    ? `Editar requerimiento ${r.numero}`
    : 'Nuevo requerimiento de compra';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Compras' },
            {
                title: 'Requerimientos',
                href: RequerimientoController.index().url,
            },
            { title: 'Requerimiento' },
        ],
    },
});

const local = (dias = 0) => {
    const d = new Date();
    d.setDate(d.getDate() + dias);

    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

const form = useForm<DatosRequerimiento>({
    fecha: r?.fecha ?? local(),
    fecha_limite: r?.fecha_limite ?? local(3),
    almacen_id: r?.almacen_id ?? props.almacenDefecto,
    observacion: r?.observacion ?? '',
    items: r?.items ?? [],
    proveedores: r?.proveedores ?? [],
});

const opcionesAlmacen = computed(() =>
    props.almacenes.map((a) => ({
        value: a.id,
        label: `${a.codigo} — ${a.nombre}`,
    })),
);

const guardar = () => {
    form.transform((datos) => ({
        ...datos,
        items: datos.items.map(
            ({
                id,
                producto_id,
                producto_presentacion_id,
                cantidad,
                especificaciones,
            }) => ({
                id,
                producto_id,
                producto_presentacion_id,
                cantidad,
                especificaciones,
            }),
        ),
        proveedores: datos.proveedores.map(
            ({ proveedor_id, proveedor_contacto_id }) => ({
                proveedor_id,
                proveedor_contacto_id,
            }),
        ),
    }));

    form.submit(
        r
            ? RequerimientoController.update(r.id)
            : RequerimientoController.store(),
        {
            preserveScroll: true,
        },
    );
};

const cancelar = r
    ? RequerimientoController.show(r.id)
    : RequerimientoController.index();

// Aviso al abandonar el formulario con cambios sin guardar
const salida = useCambiosSinGuardar(() => form.isDirty && !form.processing);
const teclaDocumento = useTecladoDocumento(() => form.errors);
</script>

<template>
    <Head :title="titulo" />
    <form
        ref="documento"
        @keydown.capture="teclaDocumento"
        class="compacto flex flex-1 flex-col gap-3 p-3 md:p-4"
        novalidate
        @submit.prevent="guardar"
    >
        <EstadoDocumento :errores="form.errors" producto />
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
                <div
                    class="flex size-8 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                >
                    <ClipboardList class="size-4" />
                </div>
                <div>
                    <h1
                        class="text-base leading-tight font-semibold tracking-tight"
                    >
                        {{ titulo }}
                    </h1>
                    <p class="text-xs text-muted-foreground">
                        Define qué productos necesitas y a qué proveedores
                        pedirás cotización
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
                    Guardar requerimiento
                </Button>
            </div>
        </div>

        <div class="grid items-start gap-3 xl:grid-cols-[1fr_340px]">
            <div class="grid content-start gap-3">
                <section class="rounded-lg border bg-card shadow-xs">
                    <header class="border-b px-4 py-2.5">
                        <h2 class="text-sm font-semibold">Datos generales</h2>
                    </header>
                    <div class="grid grid-cols-12 gap-3 p-4">
                        <Campo
                            label="Fecha"
                            requerido
                            :error="form.errors.fecha"
                            class="col-span-6 sm:col-span-3"
                        >
                            <Input v-model="form.fecha" type="date" />
                        </Campo>
                        <Campo
                            label="Responder hasta"
                            :error="form.errors.fecha_limite"
                            ayuda="Plazo para que los proveedores coticen."
                            class="col-span-6 sm:col-span-3"
                        >
                            <Input v-model="form.fecha_limite" type="date" />
                        </Campo>
                        <Campo
                            label="Sucursal de destino"
                            requerido
                            :error="form.errors.almacen_id"
                            class="col-span-12 sm:col-span-6"
                        >
                            <CampoSelect
                                v-model="form.almacen_id"
                                :opciones="opcionesAlmacen"
                                vacio="— Seleccione —"
                            />
                        </Campo>
                        <Campo
                            label="Observación"
                            :error="form.errors.observacion"
                            class="col-span-12"
                        >
                            <Input
                                v-model="form.observacion"
                                maxlength="255"
                                placeholder="Ej.: Reposición quincenal de antibióticos"
                            />
                        </Campo>
                    </div>
                </section>

                <ItemsRequerimiento :form="form" />
            </div>

            <aside class="xl:sticky xl:top-3">
                <ProveedoresRequerimiento
                    :form="form"
                    :proveedores="proveedores"
                />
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
