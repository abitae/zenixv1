<script setup lang="ts">
import { computed, useTemplateRef } from 'vue';
import Campo from '@/components/maestros/Campo.vue';
import CampoSelect from '@/components/maestros/CampoSelect.vue';
import Interruptor from '@/components/maestros/Interruptor.vue';
import { Input } from '@/components/ui/input';
import { etiqueta } from '@/lib/formato';
import TablaHijos from './TablaHijos.vue';
import { TIPOS_DOCUMENTO } from './tipos';
import type { Direccion, FormCliente } from './tipos';

const props = defineProps<{
    form: FormCliente;
    vendedores: { id: number; codigo: string; nombres: string }[];
    listas: { id: number; nombre: string }[];
    tipos: string[];
}>();

const opcionesTipo = computed(() =>
    props.tipos.map((t) => ({ value: t, label: etiqueta(t) })),
);
const opcionesVendedor = computed(() =>
    props.vendedores.map((v) => ({
        value: v.id,
        label: `${v.codigo} — ${v.nombres}`,
    })),
);
const opcionesLista = computed(() =>
    props.listas.map((l) => ({ value: l.id, label: l.nombre })),
);
const condiciones = [
    { value: 'CONTADO', label: 'Contado' },
    { value: 'CREDITO', label: 'Crédito' },
];

const errores = computed(
    () => props.form.errors as Record<string, string | undefined>,
);
const esCredito = () => props.form.condicion_pago === 'CREDITO';
const largoDocumento = () =>
    props.form.tipo_documento === 'RUC'
        ? 11
        : props.form.tipo_documento === 'DNI'
          ? 8
          : 15;

const nuevaDireccion = (): Direccion => ({
    id: null,
    nombre: props.form.direcciones.length ? '' : 'Principal',
    direccion: '',
    ubigeo: null,
    contacto: null,
    telefono: null,
    principal: !props.form.direcciones.length,
});

const marcarPrincipal = (i: number) =>
    props.form.direcciones.forEach((d, j) => (d.principal = i === j));

const columnasDireccion = [
    { key: 'nombre', label: 'Local', class: 'w-36' },
    { key: 'direccion', label: 'Dirección' },
    { key: 'ubigeo', label: 'Ubigeo', class: 'w-24' },
    { key: 'telefono', label: 'Teléfono', class: 'w-28' },
    { key: 'principal', label: 'Ppal.', class: 'w-12 text-center' },
];
const locales = useTemplateRef('locales');
const irALocales = () => locales.value?.querySelector('button')?.focus();
</script>

<template>
    <div class="grid gap-4">
        <fieldset class="grid grid-cols-12 gap-3">
            <legend
                class="col-span-12 mb-1 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
            >
                Identificación
                <button
                    type="button"
                    class="ml-3 text-xs normal-case underline"
                    @click="irALocales"
                >
                    Locales ({{ form.direcciones.length }})
                </button>
            </legend>
            <Campo
                label="Tipo doc."
                requerido
                :error="form.errors.tipo_documento"
                class="col-span-4 sm:col-span-2"
            >
                <CampoSelect
                    v-model="form.tipo_documento"
                    :opciones="TIPOS_DOCUMENTO"
                />
            </Campo>
            <Campo
                label="Número"
                requerido
                :error="form.errors.numero_documento"
                class="col-span-8 sm:col-span-3"
            >
                <Input
                    v-model="form.numero_documento"
                    v-focus
                    :maxlength="largoDocumento()"
                    inputmode="numeric"
                    class="font-mono"
                />
            </Campo>
            <Campo
                label="Razón social / nombres"
                requerido
                :error="form.errors.razon_social"
                class="col-span-12 sm:col-span-7"
            >
                <Input v-model="form.razon_social" maxlength="255" />
            </Campo>
            <Campo
                label="Tipo de cliente"
                requerido
                :error="form.errors.tipo_cliente"
                class="col-span-6 sm:col-span-3"
            >
                <CampoSelect
                    v-model="form.tipo_cliente"
                    :opciones="opcionesTipo"
                />
            </Campo>
            <Campo
                label="Autorización DIGEMID"
                :requerido="['FARMACIA', 'BOTICA'].includes(form.tipo_cliente)"
                :error="form.errors.autorizacion_digemid"
                ayuda="Obligatorio para farmacias y boticas."
                class="col-span-6 sm:col-span-4"
            >
                <Input v-model="form.autorizacion_digemid" maxlength="255" />
            </Campo>
            <Campo
                label="Teléfono"
                :error="form.errors.telefono"
                class="col-span-6 sm:col-span-2"
            >
                <Input v-model="form.telefono" maxlength="30" />
            </Campo>
            <Campo
                label="Correo"
                :error="form.errors.email"
                class="col-span-6 sm:col-span-3"
            >
                <Input v-model="form.email" type="email" maxlength="255" />
            </Campo>
            <Campo
                label="Dirección fiscal"
                :error="form.errors.direccion_fiscal"
                class="col-span-9 sm:col-span-10"
            >
                <Input v-model="form.direccion_fiscal" maxlength="255" />
            </Campo>
            <Campo
                label="Ubigeo"
                :error="form.errors.ubigeo"
                class="col-span-3 sm:col-span-2"
            >
                <Input
                    v-model="form.ubigeo"
                    maxlength="6"
                    inputmode="numeric"
                    class="font-mono"
                />
            </Campo>
        </fieldset>

        <fieldset class="grid grid-cols-12 gap-3 border-t pt-3">
            <legend class="sr-only">Comercial</legend>
            <p
                class="col-span-12 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
            >
                Condiciones comerciales
            </p>
            <Campo
                label="Vendedor"
                :error="form.errors.vendedor_id"
                class="col-span-12 sm:col-span-4"
            >
                <CampoSelect
                    v-model="form.vendedor_id"
                    :opciones="opcionesVendedor"
                    vacio="— Sin vendedor —"
                />
            </Campo>
            <Campo
                label="Lista de precio"
                :error="form.errors.lista_precio_id"
                class="col-span-12 sm:col-span-4"
            >
                <CampoSelect
                    v-model="form.lista_precio_id"
                    :opciones="opcionesLista"
                    vacio="— Por defecto —"
                />
            </Campo>
            <Campo
                label="Condición de pago"
                requerido
                :error="form.errors.condicion_pago"
                class="col-span-12 sm:col-span-4"
            >
                <CampoSelect
                    v-model="form.condicion_pago"
                    :opciones="condiciones"
                />
            </Campo>
            <Campo
                label="Límite de crédito (S/)"
                requerido
                :error="form.errors.limite_credito"
                class="col-span-6 sm:col-span-4"
            >
                <Input
                    v-model="form.limite_credito"
                    type="number"
                    min="0"
                    step="0.01"
                    class="text-right"
                    :disabled="!esCredito()"
                />
            </Campo>
            <Campo
                label="Días de crédito"
                requerido
                :error="form.errors.dias_credito"
                class="col-span-6 sm:col-span-2"
            >
                <Input
                    v-model.number="form.dias_credito"
                    type="number"
                    min="0"
                    max="365"
                    class="text-right"
                    :disabled="!esCredito()"
                />
            </Campo>
            <div
                class="col-span-12 flex flex-wrap items-end gap-x-6 gap-y-2 pb-1 sm:col-span-6"
            >
                <Interruptor
                    v-model="form.bloqueado"
                    label="Bloqueado"
                    descripcion="No se le puede vender."
                />
                <Interruptor v-model="form.activo" label="Activo" />
            </div>
        </fieldset>

        <div ref="locales" class="border-t pt-3">
            <TablaHijos
                v-model="form.direcciones"
                titulo="Locales y direcciones de entrega"
                :columnas="columnasDireccion"
                :nueva="nuevaDireccion"
                :errores="errores"
                prefijo="direcciones"
                vacio="Sin locales registrados; se entregará en la dirección fiscal."
            >
                <template #col-nombre="{ fila, invalido }"
                    ><Input
                        v-model="fila.nombre"
                        maxlength="100"
                        :aria-invalid="invalido('nombre')"
                /></template>
                <template #col-direccion="{ fila, invalido }"
                    ><Input
                        v-model="fila.direccion"
                        maxlength="255"
                        :aria-invalid="invalido('direccion')"
                /></template>
                <template #col-ubigeo="{ fila, invalido }"
                    ><Input
                        v-model="fila.ubigeo"
                        maxlength="6"
                        class="font-mono"
                        :aria-invalid="invalido('ubigeo')"
                /></template>
                <template #col-telefono="{ fila }"
                    ><Input v-model="fila.telefono" maxlength="30"
                /></template>
                <template #col-principal="{ fila, i }">
                    <input
                        type="radio"
                        name="direccion_principal"
                        class="mt-2 size-3.5 accent-primary"
                        :checked="fila.principal"
                        @change="marcarPrincipal(i)"
                    />
                </template>
            </TablaHijos>
        </div>
    </div>
</template>
