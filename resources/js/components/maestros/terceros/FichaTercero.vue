<script setup lang="ts">
import { ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import DialogoFormulario from '../DialogoFormulario.vue';
import { Button } from '@/components/ui/button';
import { fecha, num } from '@/lib/formato';
import { puede } from '@/lib/permisos';

const props = defineProps<{ url: string; proveedor?: boolean }>();
const abierto = defineModel<boolean>({ required: true });
type Documento = {
    id: number;
    serie: string;
    numero: string;
    tipo_comprobante: string;
    fecha_emision: string;
    total: string;
    saldo: string;
    moneda: { codigo: string };
    estado: string;
};
type Datos = {
    registro: {
        id: number;
        razon_social?: string;
        nombres?: string;
        numero_documento?: string;
        telefono?: string;
        email?: string;
        direccion_fiscal?: string;
        direccion?: string;
        codigo?: string;
        contactos?: {
            id: number;
            nombre: string;
            telefono: string;
            email: string;
            principal: boolean;
        }[];
        direcciones?: {
            id: number;
            nombre: string;
            direccion: string;
            principal: boolean;
        }[];
    };
    restringido?: boolean;
    documentos: Documento[];
    mas: boolean;
    comisiones: { estado: string; cantidad: number }[];
};
const datos = ref<Datos>();
const pagina = ref(1);
const error = ref(false);
const intento = ref(0);
watch(abierto, () => {
    pagina.value = 1;
});
watch(
    [abierto, pagina, intento, () => props.url],
    async ([visible], _, limpiar) => {
        datos.value = undefined;
        error.value = false;
        if (!visible) return;
        const control = new AbortController();
        limpiar(() => control.abort());
        try {
            const r = await fetch(props.url + '?page=' + pagina.value, {
                signal: control.signal,
                headers: { Accept: 'application/json' },
            });
            if (!r.ok) throw new Error();
            const resultado = await r.json();
            if (!control.signal.aborted) datos.value = resultado;
        } catch {
            if (!control.signal.aborted) error.value = true;
        }
    },
);
</script>
<template>
    <DialogoFormulario
        v-model:abierto="abierto"
        ancho="xl"
        :con-guardar="false"
        :titulo="
            datos?.registro.razon_social ||
            datos?.registro.nombres ||
            'Ficha de tercero'
        "
        :descripcion="
            [
                datos?.registro.codigo,
                datos?.registro.numero_documento,
                datos?.registro.telefono,
                datos?.registro.email,
            ]
                .filter(Boolean)
                .join(' · ')
        "
    >
        <button
            type="button"
            v-if="error"
            class="text-sm underline"
            @click="intento++"
        >
            No se pudo abrir la ficha. Reintentar
        </button>
        <p role="status" v-else-if="!datos" class="text-sm">Cargando ficha…</p>
        <div v-else class="grid gap-3 text-sm">
            <p
                v-if="
                    datos.registro.direccion_fiscal || datos.registro.direccion
                "
            >
                {{
                    datos.registro.direccion_fiscal || datos.registro.direccion
                }}
            </p>
            <div v-for="c in datos.registro.contactos" :key="c.id">
                {{ c.nombre }} {{ c.principal ? '· Principal' : '' }} ·
                {{ c.telefono || 'Sin teléfono' }} · {{ c.email }}
            </div>
            <div v-for="d in datos.registro.direcciones" :key="d.id">
                {{ d.nombre }} {{ d.principal ? '· Principal' : '' }} ·
                {{ d.direccion }}
            </div>
            <p v-for="c in datos.comisiones" :key="c.estado">
                {{ c.cantidad }} comisiones · {{ c.estado.toLowerCase() }}
            </p>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="font-semibold">
                    Historial de {{ proveedor ? 'compras' : 'ventas' }}
                </h3>
                <div v-if="proveedor" class="flex gap-3 text-xs underline">
                    <Link
                        v-if="puede('compras.comprobantes.ver')"
                        :href="
                            '/compras/comprobantes?proveedor_id=' +
                            datos.registro.id +
                            '&desde=&hasta='
                        "
                        >Compras</Link
                    >
                    <Link
                        v-if="puede('compras.cuentas_pagar.ver')"
                        :href="
                            '/compras/cuentas-por-pagar?proveedor_id=' +
                            datos.registro.id
                        "
                        >Cuentas por pagar</Link
                    >
                </div>
            </div>
            <div v-if="datos.documentos.length" class="overflow-auto">
                <table class="w-full text-xs tabular-nums">
                    <thead>
                        <tr class="bg-muted text-left">
                            <th class="p-2">Fecha</th>
                            <th>Documento</th>
                            <th>Estado</th>
                            <th class="text-right">Total</th>
                            <th class="pr-2 text-right">Saldo</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="d in datos.documentos"
                            :key="d.id"
                            class="border-b"
                        >
                            <td class="p-2">{{ fecha(d.fecha_emision) }}</td>
                            <td>
                                <Link
                                    v-if="
                                        proveedor &&
                                        puede('compras.comprobantes.ver')
                                    "
                                    class="underline"
                                    :href="'/compras/comprobantes/' + d.id"
                                    >{{ d.serie }}-{{ d.numero }}</Link
                                ><span v-else
                                    >{{ d.serie }}-{{ d.numero }}</span
                                >
                            </td>
                            <td>{{ d.estado }}</td>
                            <td class="text-right">
                                {{ d.moneda.codigo }} {{ num(d.total) }}
                            </td>
                            <td class="pr-2 text-right">
                                {{ d.moneda.codigo }} {{ num(d.saldo) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="text-muted-foreground">
                {{
                    datos.restringido
                        ? 'Se requiere acceso a Comprobantes para consultar el historial.'
                        : 'Sin documentos registrados.'
                }}
            </p>
            <div
                v-if="pagina > 1 || datos.mas"
                class="flex items-center justify-end gap-2"
            >
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    :disabled="pagina === 1"
                    @click="pagina--"
                    >Anterior</Button
                >{{ pagina
                }}<Button
                    type="button"
                    size="sm"
                    variant="outline"
                    :disabled="!datos.mas"
                    @click="pagina++"
                    >Siguiente</Button
                >
            </div>
        </div></DialogoFormulario
    >
</template>
