<script setup lang="ts">
import { computed } from 'vue';
import Campo from '@/components/maestros/Campo.vue';
import CampoSelect from '@/components/maestros/CampoSelect.vue';
import Interruptor from '@/components/maestros/Interruptor.vue';
import { Input } from '@/components/ui/input';
import TablaHijos from './TablaHijos.vue';
import { TIPOS_DOCUMENTO } from './tipos';
import type { Contacto, FormProveedor } from './tipos';

const props = defineProps<{
    form: FormProveedor;
    monedas: { id: number; codigo: string; nombre: string }[];
}>();

const opcionesMoneda = computed(() =>
    props.monedas.map((m) => ({
        value: m.id,
        label: `${m.codigo} — ${m.nombre}`,
    })),
);
const errores = computed(
    () => props.form.errors as Record<string, string | undefined>,
);
const largoDocumento = () =>
    props.form.tipo_documento === 'RUC'
        ? 11
        : props.form.tipo_documento === 'DNI'
          ? 8
          : 15;

const nuevoContacto = (): Contacto => ({
    id: null,
    nombre: '',
    cargo: null,
    telefono: null,
    email: null,
    principal: !props.form.contactos.length,
});

const marcarPrincipal = (i: number) =>
    props.form.contactos.forEach((c, j) => (c.principal = i === j));

const columnasContacto = [
    { key: 'nombre', label: 'Nombre' },
    { key: 'cargo', label: 'Cargo', class: 'w-36' },
    { key: 'telefono', label: 'Teléfono', class: 'w-32' },
    { key: 'email', label: 'Correo', class: 'w-48' },
    { key: 'principal', label: 'Ppal.', class: 'w-12 text-center' },
];
</script>

<template>
    <div class="grid gap-4">
        <fieldset class="grid grid-cols-12 gap-3">
            <legend
                class="col-span-12 mb-1 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
            >
                Datos del proveedor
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
                label="Razón social"
                requerido
                :error="form.errors.razon_social"
                class="col-span-12 sm:col-span-7"
            >
                <Input v-model="form.razon_social" maxlength="255" />
            </Campo>
            <Campo
                label="Nombre comercial"
                :error="form.errors.nombre_comercial"
                class="col-span-12 sm:col-span-5"
            >
                <Input v-model="form.nombre_comercial" maxlength="255" />
            </Campo>
            <Campo
                label="Teléfono"
                :error="form.errors.telefono"
                class="col-span-6 sm:col-span-3"
            >
                <Input v-model="form.telefono" maxlength="30" />
            </Campo>
            <Campo
                label="Correo (para solicitudes de cotización)"
                :error="form.errors.email"
                class="col-span-6 sm:col-span-4"
            >
                <Input v-model="form.email" type="email" maxlength="255" />
            </Campo>
            <Campo
                label="Dirección"
                :error="form.errors.direccion"
                class="col-span-12"
            >
                <Input v-model="form.direccion" maxlength="255" />
            </Campo>
            <Campo
                label="Moneda habitual"
                :error="form.errors.moneda_id"
                class="col-span-6 sm:col-span-4"
            >
                <CampoSelect
                    v-model="form.moneda_id"
                    :opciones="opcionesMoneda"
                    vacio="— Sin definir —"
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
                />
            </Campo>
            <div class="col-span-12 flex items-end pb-1 sm:col-span-6">
                <Interruptor
                    v-model="form.activo"
                    label="Activo"
                    descripcion="Los inactivos no se invitan a cotizar."
                />
            </div>
        </fieldset>

        <div class="border-t pt-3">
            <TablaHijos
                v-model="form.contactos"
                titulo="Contactos"
                :columnas="columnasContacto"
                :nueva="nuevoContacto"
                :errores="errores"
                prefijo="contactos"
                vacio="Sin contactos registrados."
            >
                <template #col-nombre="{ fila, invalido }"
                    ><Input
                        v-model="fila.nombre"
                        maxlength="255"
                        :aria-invalid="invalido('nombre')"
                /></template>
                <template #col-cargo="{ fila }"
                    ><Input v-model="fila.cargo" maxlength="100"
                /></template>
                <template #col-telefono="{ fila }"
                    ><Input v-model="fila.telefono" maxlength="30"
                /></template>
                <template #col-email="{ fila, invalido }"
                    ><Input
                        v-model="fila.email"
                        type="email"
                        maxlength="255"
                        :aria-invalid="invalido('email')"
                /></template>
                <template #col-principal="{ fila, i }">
                    <input
                        type="radio"
                        name="contacto_principal"
                        class="mt-2 size-3.5 accent-primary"
                        :checked="fila.principal"
                        @change="marcarPrincipal(i)"
                    />
                </template>
            </TablaHijos>
        </div>
    </div>
</template>
