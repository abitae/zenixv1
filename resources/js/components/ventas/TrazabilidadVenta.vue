<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import ComprobanteVentaController from '@/actions/App/Http/Controllers/Ventas/ComprobanteVentaController';
import CotizacionVentaController from '@/actions/App/Http/Controllers/Ventas/CotizacionVentaController';
import CuentaCobrarController from '@/actions/App/Http/Controllers/Ventas/CuentaCobrarController';
import NotaCreditoController from '@/actions/App/Http/Controllers/Ventas/NotaCreditoController';
import PedidoVentaController from '@/actions/App/Http/Controllers/Ventas/PedidoVentaController';
import type { Tono } from '@/components/compras/requerimientos';
import {
    ESTADOS_COTIZACION,
    ESTADOS_PEDIDO,
    estadoComprobante,
} from './ventas';
import type { DatosTrazabilidadVenta } from './ventas';

const props = defineProps<{
    traza: DatosTrazabilidadVenta;
    actual: {
        tipo: 'cotizacion' | 'pedido' | 'comprobante' | 'nota';
        id: number;
    };
}>();

type Documento = {
    clave: string;
    numero: string;
    estado: string;
    tono: Tono;
    href: { url: string } | string | null;
    actual: boolean;
    anulado: boolean;
};

const PUNTO: Record<Tono, string> = {
    gris: 'bg-muted-foreground/50',
    azul: 'bg-blue-500',
    verde: 'bg-emerald-500',
    ambar: 'bg-amber-500',
    rojo: 'bg-red-500',
    violeta: 'bg-violet-500',
    cian: 'bg-cyan-500',
};

const pasos = computed(() => {
    const t = props.traza;
    const es = (tipo: string, id: number) =>
        props.actual.tipo === tipo && props.actual.id === id;
    const lista: { titulo: string; vacio: string; docs: Documento[] }[] = [];

    if (t.cotizacion) {
        const c = t.cotizacion;
        lista.push({
            titulo: 'Cotización',
            vacio: '',
            docs: [
                {
                    clave: `c${c.id}`,
                    numero: c.numero,
                    estado: ESTADOS_COTIZACION[c.estado]?.label ?? c.estado,
                    tono: ESTADOS_COTIZACION[c.estado]?.tono ?? 'gris',
                    href: CotizacionVentaController.show(c.id),
                    actual: es('cotizacion', c.id),
                    anulado: c.estado === 'ANULADA',
                },
            ],
        });
    }
    if (t.cotizacion || t.pedidos.length) {
        lista.push({
            titulo: 'Pedidos',
            vacio: 'Sin pedido',
            docs: t.pedidos.map((p) => ({
                clave: `p${p.id}`,
                numero: p.numero,
                estado: ESTADOS_PEDIDO[p.estado]?.label ?? p.estado,
                tono: ESTADOS_PEDIDO[p.estado]?.tono ?? 'gris',
                href: PedidoVentaController.show(p.id),
                actual: es('pedido', p.id),
                anulado: p.estado === 'ANULADO',
            })),
        });
    }
    lista.push({
        titulo: 'Comprobantes',
        vacio: 'Sin comprobantes',
        docs: t.comprobantes.map((v) => {
            const e = estadoComprobante({
                estado: v.estado,
                estado_pago: v.estado_pago,
            });

            return {
                clave: `v${v.id}`,
                numero: v.numero,
                estado: e.label,
                tono: e.tono,
                href: ComprobanteVentaController.show(v.id),
                actual: es('comprobante', v.id),
                anulado: v.estado === 'ANULADA',
            };
        }),
    });
    lista.push({
        titulo: 'Notas de crédito',
        vacio: 'Sin notas',
        docs: t.notas.map((n) => ({
            clave: `n${n.id}`,
            numero: n.numero,
            estado: n.estado === 'ANULADA' ? 'Anulada' : 'Emitida',
            tono: n.estado === 'ANULADA' ? 'rojo' : 'violeta',
            href: NotaCreditoController.show(n.id),
            actual: es('nota', n.id),
            anulado: n.estado === 'ANULADA',
        })),
    });
    lista.push({
        titulo: 'Cobros',
        vacio: 'Sin cobros',
        docs: t.cobros.map((c) => ({
            clave: `b${c.id}`,
            numero: c.numero,
            estado: c.estado === 'ANULADO' ? 'Anulado' : 'Registrado',
            tono: c.estado === 'ANULADO' ? 'rojo' : 'verde',
            href: CuentaCobrarController.cobroPdf(c.id).url,
            actual: false,
            anulado: c.estado === 'ANULADO',
        })),
    });

    return lista;
});
</script>

<template>
    <nav
        aria-label="Trazabilidad de la venta"
        class="flex items-stretch gap-1 overflow-x-auto rounded-lg border bg-card px-3 py-2 shadow-xs"
    >
        <template v-for="(paso, i) in pasos" :key="paso.titulo">
            <ChevronRight
                v-if="i > 0"
                class="mt-5 size-4 shrink-0 text-muted-foreground/60"
            />
            <div class="min-w-36 shrink-0">
                <p
                    class="mb-1 text-[10px] font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    {{ paso.titulo }}
                </p>
                <div class="flex flex-col gap-1">
                    <component
                        :is="d.href && !d.actual ? Link : 'span'"
                        v-for="d in paso.docs"
                        :key="d.clave"
                        :href="d.href && !d.actual ? d.href : undefined"
                        :target="
                            typeof d.href === 'string' ? '_blank' : undefined
                        "
                        class="inline-flex items-center gap-1.5 rounded-md px-1.5 py-0.5 text-xs whitespace-nowrap"
                        :class="[
                            d.actual
                                ? 'bg-primary/10 font-semibold text-foreground ring-1 ring-primary/40'
                                : 'hover:bg-accent',
                            { 'line-through opacity-60': d.anulado },
                        ]"
                        :title="d.estado"
                        :aria-current="d.actual ? 'page' : undefined"
                    >
                        <span
                            class="size-1.5 shrink-0 rounded-full"
                            :class="PUNTO[d.tono]"
                        />
                        <span class="font-mono">{{ d.numero }}</span>
                        <span class="text-[10px] text-muted-foreground">{{
                            d.estado
                        }}</span>
                    </component>
                    <span
                        v-if="!paso.docs.length"
                        class="px-1.5 text-xs text-muted-foreground/70"
                        >{{ paso.vacio }}</span
                    >
                </div>
            </div>
        </template>
    </nav>
</template>
