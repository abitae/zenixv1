<script setup lang="ts">
import { Mail, Phone, Plus, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import { Etiqueta } from '@/components/maestros';
import EnlaceProveedor from './EnlaceProveedor.vue';
import { cant, fecha, num } from '@/lib/formato';
import type { Requerimiento } from './requerimientos';

const props = defineProps<{
    requerimiento: Requerimiento;
    puedeCotizar: boolean;
}>();
const emit = defineEmits<{ registrar: [proveedorId: number] }>();

const cotizacionDe = (proveedorId: number) =>
    props.requerimiento.cotizaciones.find(
        (c) => c.proveedor_id === proveedorId,
    );

const estados = {
    PENDIENTE: { label: 'Pendiente', tono: 'ambar' },
    RESPONDIO: { label: 'Cotizó', tono: 'verde' },
    NO_RESPONDIO: { label: 'No respondió', tono: 'gris' },
} as const;

// El proveedor puede llenar o corregir su cotización por enlace hasta que se adjudique
const portalAbierto = computed(() =>
    ['ENVIADA', 'EN_EVALUACION'].includes(props.requerimiento.estado),
);

const respondieron = computed(
    () =>
        props.requerimiento.invitaciones.filter((i) => i.estado === 'RESPONDIO')
            .length,
);
</script>

<template>
    <div class="grid items-start gap-3 xl:grid-cols-[1fr_360px]">
        <section class="rounded-lg border bg-card shadow-xs">
            <header class="border-b px-4 py-2.5">
                <h2 class="text-sm font-semibold">Productos solicitados</h2>
                <p class="text-xs text-muted-foreground">
                    {{ requerimiento.detalles.length }} producto(s) · stock
                    actual en {{ requerimiento.almacen.nombre }}
                </p>
            </header>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead
                        class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="w-8 px-3 py-1.5 text-right">#</th>
                            <th class="px-3 py-1.5 text-left">Producto</th>
                            <th class="px-3 py-1.5 text-right">Cantidad</th>
                            <th class="px-3 py-1.5 text-left">Presentación</th>
                            <th class="px-3 py-1.5 text-right">Stock</th>
                            <th class="px-3 py-1.5 text-left">
                                Especificaciones
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(d, i) in requerimiento.detalles"
                            :key="d.id"
                            class="border-t"
                        >
                            <td
                                class="px-3 py-1.5 text-right text-xs text-muted-foreground"
                            >
                                {{ i + 1 }}
                            </td>
                            <td class="px-3 py-1.5">
                                <div class="font-medium">
                                    {{ d.producto.nombre }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    <span class="font-mono">{{
                                        d.producto.codigo
                                    }}</span>
                                    ·
                                    {{
                                        d.producto.laboratorio?.nombre ??
                                        'Sin laboratorio'
                                    }}
                                </div>
                            </td>
                            <td
                                class="px-3 py-1.5 text-right font-medium tabular-nums"
                            >
                                {{ cant(d.cantidad) }}
                            </td>
                            <td class="px-3 py-1.5 text-xs">
                                {{ d.presentacion.nombre }}
                                <span
                                    v-if="Number(d.presentacion.factor) !== 1"
                                    class="text-muted-foreground"
                                    >× {{ cant(d.presentacion.factor) }}</span
                                >
                            </td>
                            <td class="px-3 py-1.5 text-right tabular-nums">
                                <span
                                    :class="{
                                        'font-medium text-amber-600 dark:text-amber-400':
                                            d.stock_almacen <
                                            Number(d.producto.stock_minimo),
                                    }"
                                >
                                    <TriangleAlert
                                        v-if="
                                            d.stock_almacen <
                                            Number(d.producto.stock_minimo)
                                        "
                                        class="inline size-3"
                                    />
                                    {{ cant(d.stock_almacen) }}
                                </span>
                                <div class="text-[10px] text-muted-foreground">
                                    mín. {{ cant(d.producto.stock_minimo) }}
                                </div>
                            </td>
                            <td
                                class="px-3 py-1.5 text-xs text-muted-foreground"
                            >
                                {{ d.especificaciones || '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rounded-lg border bg-card shadow-xs">
            <header class="border-b px-4 py-2.5">
                <h2 class="text-sm font-semibold">Proveedores invitados</h2>
                <p class="text-xs text-muted-foreground">
                    {{ respondieron }} de
                    {{ requerimiento.invitaciones.length }} enviaron su
                    cotización
                </p>
                <p
                    v-if="requerimiento.estado === 'BORRADOR'"
                    class="mt-1 text-[11px] text-muted-foreground"
                >
                    Al marcarlo como enviado se crea un enlace para que cada
                    proveedor llene su cotización.
                </p>
            </header>
            <ul class="divide-y">
                <li
                    v-for="inv in requerimiento.invitaciones"
                    :key="inv.id"
                    class="grid gap-1 px-4 py-2.5"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium">
                                {{ inv.proveedor.razon_social }}
                            </p>
                            <p
                                class="font-mono text-[11px] text-muted-foreground"
                            >
                                {{ inv.proveedor.numero_documento }}
                            </p>
                        </div>
                        <Etiqueta :tono="estados[inv.estado].tono">{{
                            estados[inv.estado].label
                        }}</Etiqueta>
                    </div>
                    <div
                        class="flex flex-wrap gap-x-3 text-[11px] text-muted-foreground"
                    >
                        <span v-if="inv.contacto">{{
                            inv.contacto.nombre
                        }}</span>
                        <a
                            v-if="inv.contacto?.email || inv.proveedor.email"
                            :href="`mailto:${inv.contacto?.email || inv.proveedor.email}?subject=Solicitud de cotización ${requerimiento.numero}`"
                            class="inline-flex items-center gap-1 hover:text-primary"
                            ><Mail class="size-3" />
                            {{ inv.contacto?.email || inv.proveedor.email }}</a
                        >
                        <span
                            v-if="
                                inv.contacto?.telefono || inv.proveedor.telefono
                            "
                            class="inline-flex items-center gap-1"
                            ><Phone class="size-3" />
                            {{
                                inv.contacto?.telefono || inv.proveedor.telefono
                            }}</span
                        >
                    </div>
                    <div
                        class="flex items-center justify-between text-[11px] text-muted-foreground"
                    >
                        <span>{{
                            inv.enviado_at
                                ? `Enviado ${fecha(inv.enviado_at)}`
                                : 'Sin enviar'
                        }}</span>
                        <span
                            v-if="cotizacionDe(inv.proveedor_id)"
                            class="font-medium text-foreground tabular-nums"
                        >
                            {{ cotizacionDe(inv.proveedor_id)!.moneda.simbolo }}
                            {{ num(cotizacionDe(inv.proveedor_id)!.total) }}
                        </span>
                        <button
                            v-else-if="puedeCotizar"
                            type="button"
                            class="inline-flex items-center gap-1 font-medium text-primary hover:underline"
                            @click="emit('registrar', inv.proveedor_id)"
                        >
                            <Plus class="size-3" /> Registrar cotización
                        </button>
                    </div>
                    <EnlaceProveedor
                        v-if="portalAbierto && inv.enlace"
                        :invitacion="{ ...inv, enlace: inv.enlace }"
                        :requerimiento="requerimiento"
                    />
                </li>
                <li
                    v-if="!requerimiento.invitaciones.length"
                    class="px-4 py-6 text-center text-xs text-muted-foreground"
                >
                    No hay proveedores invitados.
                </li>
            </ul>
        </section>
    </div>
</template>
