<script setup lang="ts">
import { Campo } from '@/components/maestros';
import { Input } from '@/components/ui/input';
import type { FormEmpresa } from './tipos';

defineProps<{ form: FormEmpresa }>();
</script>

<template>
    <section class="rounded-lg border bg-card shadow-xs">
        <header class="border-b px-4 py-2.5">
            <h2 class="text-sm font-semibold">Datos fiscales</h2>
        </header>
        <div class="grid grid-cols-12 gap-3 p-4">
            <Campo
                label="RUC"
                requerido
                :error="form.errors.ruc"
                class="col-span-12 sm:col-span-3"
            >
                <Input
                    v-model="form.ruc"
                    maxlength="11"
                    inputmode="numeric"
                    class="font-mono"
                />
            </Campo>
            <Campo
                label="Razón social"
                requerido
                :error="form.errors.razon_social"
                class="col-span-12 sm:col-span-9"
            >
                <Input v-model="form.razon_social" maxlength="255" />
            </Campo>
            <Campo
                label="Nombre comercial"
                :error="form.errors.nombre_comercial"
                class="col-span-12 sm:col-span-6"
            >
                <Input v-model="form.nombre_comercial" maxlength="255" />
            </Campo>
            <Campo
                label="Representante legal"
                :error="form.errors.representante_legal"
                class="col-span-8 sm:col-span-4"
            >
                <Input v-model="form.representante_legal" maxlength="255" />
            </Campo>
            <Campo
                label="DNI"
                :error="form.errors.dni_representante"
                class="col-span-4 sm:col-span-2"
            >
                <Input
                    v-model="form.dni_representante"
                    maxlength="15"
                    class="font-mono"
                />
            </Campo>
            <Campo
                label="Dirección fiscal"
                :error="form.errors.direccion_fiscal"
                class="col-span-12"
            >
                <Input v-model="form.direccion_fiscal" maxlength="255" />
            </Campo>
            <Campo
                label="Ubigeo"
                :error="form.errors.ubigeo"
                class="col-span-6 sm:col-span-3"
            >
                <Input
                    v-model="form.ubigeo"
                    maxlength="6"
                    inputmode="numeric"
                    class="font-mono"
                />
            </Campo>
            <Campo
                label="Departamento"
                :error="form.errors.departamento"
                class="col-span-6 sm:col-span-3"
            >
                <Input v-model="form.departamento" maxlength="100" />
            </Campo>
            <Campo
                label="Provincia"
                :error="form.errors.provincia"
                class="col-span-6 sm:col-span-3"
            >
                <Input v-model="form.provincia" maxlength="100" />
            </Campo>
            <Campo
                label="Distrito"
                :error="form.errors.distrito"
                class="col-span-6 sm:col-span-3"
            >
                <Input v-model="form.distrito" maxlength="100" />
            </Campo>
            <Campo
                label="Teléfono"
                :error="form.errors.telefono"
                class="col-span-6 sm:col-span-3"
            >
                <Input v-model="form.telefono" maxlength="30" />
            </Campo>
            <Campo
                label="Celular"
                :error="form.errors.celular"
                class="col-span-6 sm:col-span-3"
            >
                <Input v-model="form.celular" maxlength="30" />
            </Campo>
            <Campo
                label="Correo"
                :error="form.errors.email"
                class="col-span-12 sm:col-span-3"
            >
                <Input v-model="form.email" type="email" maxlength="255" />
            </Campo>
            <Campo
                label="Sitio web"
                :error="form.errors.web"
                class="col-span-12 sm:col-span-3"
            >
                <Input
                    v-model="form.web"
                    type="url"
                    maxlength="255"
                    placeholder="https://…"
                />
            </Campo>
        </div>
    </section>

    <!-- Regulatorio -->
    <section class="rounded-lg border bg-card shadow-xs">
        <header class="border-b px-4 py-2.5">
            <h2 class="text-sm font-semibold">
                Autorización sanitaria (DIGEMID)
            </h2>
        </header>
        <div class="grid grid-cols-12 gap-3 p-4">
            <Campo
                label="N° de autorización / resolución"
                :error="form.errors.autorizacion_digemid"
                class="col-span-12 sm:col-span-4"
            >
                <Input v-model="form.autorizacion_digemid" maxlength="255" />
            </Campo>
            <Campo
                label="Director técnico (Q.F.)"
                :error="form.errors.director_tecnico"
                class="col-span-8 sm:col-span-5"
            >
                <Input v-model="form.director_tecnico" maxlength="255" />
            </Campo>
            <Campo
                label="Colegiatura (C.Q.F.P.)"
                :error="form.errors.colegiatura_director"
                class="col-span-4 sm:col-span-3"
            >
                <Input
                    v-model="form.colegiatura_director"
                    maxlength="20"
                    class="font-mono"
                />
            </Campo>
        </div>
    </section>
</template>
