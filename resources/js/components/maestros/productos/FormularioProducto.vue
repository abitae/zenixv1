<script setup lang="ts">
import { Plus, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import Campo from '@/components/maestros/Campo.vue';
import CampoSelect from '@/components/maestros/CampoSelect.vue';
import Interruptor from '@/components/maestros/Interruptor.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { AFECTACION_IGV, ALMACENAMIENTO, CONDICIONES_VENTA } from './tipos';
import type { CatalogosProducto, FormProducto } from './tipos';

const props = defineProps<{
    form: FormProducto;
    catalogos: CatalogosProducto;
}>();

const opciones = (lista: { id: number; nombre: string }[]) =>
    lista.map((x) => ({ value: x.id, label: x.nombre }));
const categorias = computed(() => opciones(props.catalogos.categorias));
const laboratorios = computed(() => opciones(props.catalogos.laboratorios));
const formas = computed(() => opciones(props.catalogos.formas));
const unidades = computed(() =>
    props.catalogos.unidades.map((u) => ({
        value: u.id,
        label: `${u.nombre} (${u.codigo})`,
    })),
);

const errores = computed(
    () => props.form.errors as Record<string, string | undefined>,
);
const errorFila = (i: number, campo: string) =>
    errores.value[`presentaciones.${i}.${campo}`];
const erroresFilas = computed(() =>
    Object.entries(errores.value)
        .filter(([clave, msg]) => clave.startsWith('presentaciones.') && msg)
        .map(
            ([clave, msg]) => `Fila ${Number(clave.split('.')[1]) + 1}: ${msg}`,
        ),
);
const requiereTemperatura = () =>
    props.form.condicion_almacenamiento !== 'AMBIENTE';

const agregar = () => {
    const base = props.form.presentaciones[0];
    props.form.presentaciones.push({
        id: null,
        unidad_medida_id: null,
        nombre: '',
        factor: base ? '' : 1,
        codigo_barras: null,
        precio_venta: '',
        es_compra: false,
        es_venta: !base,
        activo: true,
    });
};

/** Solo una presentación por defecto para compra y otra para venta. */
const marcar = (i: number, campo: 'es_compra' | 'es_venta') => {
    props.form.presentaciones.forEach((p, j) => (p[campo] = j === i));
};

/** Precio por unidad mínima, para comparar presentaciones. */
const precioUnitario = (i: number) => {
    const p = props.form.presentaciones[i];
    const factor = Number(p.factor);

    return factor > 0 && p.precio_venta !== ''
        ? (Number(p.precio_venta) / factor).toFixed(4)
        : '—';
};
</script>

<template>
    <div class="grid gap-4">
        <!-- Identificación -->
        <fieldset class="grid grid-cols-12 gap-3">
            <legend
                class="col-span-12 mb-1 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
            >
                Identificación
            </legend>
            <Campo
                label="Código"
                requerido
                :error="form.errors.codigo"
                class="col-span-6 sm:col-span-3"
            >
                <Input
                    v-model="form.codigo"
                    v-focus
                    maxlength="30"
                    class="font-mono uppercase"
                />
            </Campo>
            <Campo
                label="Nombre comercial"
                requerido
                :error="form.errors.nombre"
                class="col-span-12 sm:col-span-9"
            >
                <Input
                    v-model="form.nombre"
                    maxlength="255"
                    placeholder="Ej.: Amoxicilina 500 mg x 100 cápsulas"
                />
            </Campo>
            <Campo
                label="Principio activo (DCI)"
                :error="form.errors.principio_activo"
                class="col-span-12 sm:col-span-5"
            >
                <Input v-model="form.principio_activo" maxlength="255" />
            </Campo>
            <Campo
                label="Concentración"
                :error="form.errors.concentracion"
                class="col-span-6 sm:col-span-3"
            >
                <Input
                    v-model="form.concentracion"
                    maxlength="100"
                    placeholder="500 mg"
                />
            </Campo>
            <Campo
                label="Forma farmacéutica"
                :error="form.errors.forma_farmaceutica_id"
                class="col-span-6 sm:col-span-4"
            >
                <CampoSelect
                    v-model="form.forma_farmaceutica_id"
                    :opciones="formas"
                    vacio="— Seleccione —"
                />
            </Campo>
            <Campo
                label="Categoría"
                :error="form.errors.categoria_id"
                class="col-span-12 sm:col-span-6"
            >
                <CampoSelect
                    v-model="form.categoria_id"
                    :opciones="categorias"
                    vacio="— Sin categoría —"
                />
            </Campo>
            <Campo
                label="Laboratorio"
                :error="form.errors.laboratorio_id"
                class="col-span-12 sm:col-span-6"
            >
                <CampoSelect
                    v-model="form.laboratorio_id"
                    :opciones="laboratorios"
                    vacio="— Sin laboratorio —"
                />
            </Campo>
        </fieldset>

        <!-- Regulatorio y venta -->
        <fieldset class="grid grid-cols-12 gap-3 border-t pt-3">
            <legend class="sr-only">Regulatorio</legend>
            <p
                class="col-span-12 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
            >
                Registro sanitario y venta
            </p>
            <Campo
                label="Registro sanitario"
                :error="form.errors.registro_sanitario"
                class="col-span-6 sm:col-span-3"
            >
                <Input
                    v-model="form.registro_sanitario"
                    maxlength="50"
                    class="font-mono"
                />
            </Campo>
            <Campo
                label="Vence registro"
                :error="form.errors.vencimiento_registro"
                class="col-span-6 sm:col-span-3"
            >
                <Input v-model="form.vencimiento_registro" type="date" />
            </Campo>
            <Campo
                label="Código DIGEMID"
                :error="form.errors.codigo_digemid"
                class="col-span-6 sm:col-span-3"
            >
                <Input
                    v-model="form.codigo_digemid"
                    maxlength="30"
                    class="font-mono"
                />
            </Campo>
            <Campo
                label="Afectación IGV"
                requerido
                :error="form.errors.tipo_afectacion_igv"
                class="col-span-6 sm:col-span-3"
            >
                <CampoSelect
                    v-model="form.tipo_afectacion_igv"
                    :opciones="AFECTACION_IGV"
                />
            </Campo>
            <Campo
                label="Condición de venta"
                requerido
                :error="form.errors.condicion_venta"
                class="col-span-6 sm:col-span-3"
            >
                <CampoSelect
                    v-model="form.condicion_venta"
                    :opciones="CONDICIONES_VENTA"
                />
            </Campo>
            <Campo
                label="Almacenamiento"
                requerido
                :error="form.errors.condicion_almacenamiento"
                class="col-span-6 sm:col-span-3"
            >
                <CampoSelect
                    v-model="form.condicion_almacenamiento"
                    :opciones="ALMACENAMIENTO"
                />
            </Campo>
            <Campo
                label="T° mín. (°C)"
                :error="form.errors.temperatura_min"
                class="col-span-3 sm:col-span-2"
            >
                <Input
                    v-model="form.temperatura_min"
                    type="number"
                    step="0.1"
                    class="text-right"
                    :disabled="!requiereTemperatura()"
                />
            </Campo>
            <Campo
                label="T° máx. (°C)"
                :error="form.errors.temperatura_max"
                class="col-span-3 sm:col-span-2"
            >
                <Input
                    v-model="form.temperatura_max"
                    type="number"
                    step="0.1"
                    class="text-right"
                    :disabled="!requiereTemperatura()"
                />
            </Campo>
            <div class="col-span-6 flex items-end pb-1.5 sm:col-span-2">
                <Interruptor v-model="form.controlado" label="Controlado" />
            </div>
            <Campo
                label="Stock mínimo"
                requerido
                :error="form.errors.stock_minimo"
                ayuda="En unidad mínima"
                class="col-span-6 sm:col-span-3"
            >
                <Input
                    v-model="form.stock_minimo"
                    type="number"
                    min="0"
                    class="text-right"
                />
            </Campo>
            <Campo
                label="Stock máximo"
                :error="form.errors.stock_maximo"
                class="col-span-6 sm:col-span-3"
            >
                <Input
                    v-model="form.stock_maximo"
                    type="number"
                    min="0"
                    class="text-right"
                />
            </Campo>
            <div class="col-span-12 flex items-end pb-1.5 sm:col-span-6">
                <Interruptor
                    v-model="form.activo"
                    label="Producto activo"
                    descripcion="Los inactivos no aparecen en compras ni ventas."
                />
            </div>
        </fieldset>

        <!-- Presentaciones -->
        <fieldset class="grid gap-2 border-t pt-3">
            <legend class="sr-only">Presentaciones</legend>
            <div class="flex items-center justify-between">
                <div>
                    <p
                        class="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Presentaciones y precios
                    </p>
                    <p class="text-[11px] text-muted-foreground">
                        Factor = unidades mínimas que contiene. La de factor 1
                        es la unidad de stock. Precios incluyen IGV.
                    </p>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="h-7 text-xs"
                    @click="agregar"
                    ><Plus /> Agregar</Button
                >
            </div>
            <p
                v-if="form.errors.presentaciones"
                class="text-xs text-destructive"
            >
                {{ form.errors.presentaciones }}
            </p>
            <div class="overflow-x-auto rounded-md border">
                <table class="w-full min-w-[760px] text-sm">
                    <thead
                        class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-2 py-1.5 text-left">Unidad</th>
                            <th class="px-2 py-1.5 text-left">Descripción</th>
                            <th class="w-20 px-2 py-1.5 text-right">Factor</th>
                            <th class="px-2 py-1.5 text-left">Cód. barras</th>
                            <th class="w-28 px-2 py-1.5 text-right">Precio</th>
                            <th class="w-20 px-2 py-1.5 text-right">
                                P. unit.
                            </th>
                            <th
                                class="w-14 px-1 py-1.5 text-center"
                                title="Presentación de compra por defecto"
                            >
                                Compra
                            </th>
                            <th
                                class="w-14 px-1 py-1.5 text-center"
                                title="Presentación de venta por defecto"
                            >
                                Venta
                            </th>
                            <th class="w-9" />
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(p, i) in form.presentaciones"
                            :key="i"
                            class="border-t align-top"
                            :class="{ 'opacity-50': !p.activo }"
                        >
                            <td class="p-1.5">
                                <CampoSelect
                                    v-model="p.unidad_medida_id"
                                    :opciones="unidades"
                                    vacio="—"
                                    :invalido="
                                        !!errorFila(i, 'unidad_medida_id')
                                    "
                                    class="w-36"
                                />
                            </td>
                            <td class="p-1.5">
                                <Input
                                    v-model="p.nombre"
                                    maxlength="100"
                                    placeholder="Caja x 100"
                                    :aria-invalid="!!errorFila(i, 'nombre')"
                                />
                            </td>
                            <td class="p-1.5">
                                <Input
                                    v-model="p.factor"
                                    type="number"
                                    min="0.001"
                                    step="any"
                                    class="text-right"
                                    :aria-invalid="!!errorFila(i, 'factor')"
                                />
                            </td>
                            <td class="p-1.5">
                                <Input
                                    v-model="p.codigo_barras"
                                    maxlength="50"
                                    class="font-mono"
                                    :aria-invalid="
                                        !!errorFila(i, 'codigo_barras')
                                    "
                                />
                            </td>
                            <td class="p-1.5">
                                <Input
                                    v-model="p.precio_venta"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    class="text-right"
                                    :aria-invalid="
                                        !!errorFila(i, 'precio_venta')
                                    "
                                />
                            </td>
                            <td
                                class="px-2 py-3 text-right text-xs text-muted-foreground tabular-nums"
                            >
                                {{ precioUnitario(i) }}
                            </td>
                            <td class="px-1 py-1.5 text-center">
                                <input
                                    type="radio"
                                    name="es_compra"
                                    class="mt-2 size-3.5 accent-primary"
                                    :checked="p.es_compra"
                                    @change="marcar(i, 'es_compra')"
                                />
                            </td>
                            <td class="px-1 py-1.5 text-center">
                                <input
                                    type="radio"
                                    name="es_venta"
                                    class="mt-2 size-3.5 accent-primary"
                                    :checked="p.es_venta"
                                    @change="marcar(i, 'es_venta')"
                                />
                            </td>
                            <td class="p-1.5 text-center">
                                <button
                                    type="button"
                                    class="inline-flex size-8 items-center justify-center rounded-md text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                    aria-label="Quitar presentación"
                                    @click="form.presentaciones.splice(i, 1)"
                                >
                                    <Trash2 class="size-3.5" />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <ul v-if="erroresFilas.length" class="grid gap-0.5">
                <li
                    v-for="mensaje in erroresFilas"
                    :key="mensaje"
                    class="text-xs text-destructive"
                >
                    {{ mensaje }}
                </li>
            </ul>
        </fieldset>
    </div>
</template>
