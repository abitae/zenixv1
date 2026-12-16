<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import RecepcionController from '@/actions/App/Http/Controllers/Almacen/RecepcionController';
import { estadoRecepcion } from '@/components/almacen/recepciones';
import ComprobanteCompraController from '@/actions/App/Http/Controllers/Compras/ComprobanteCompraController';
import CuentaPagarController from '@/actions/App/Http/Controllers/Compras/CuentaPagarController';
import OrdenCompraController from '@/actions/App/Http/Controllers/Compras/OrdenCompraController';
import RequerimientoController from '@/actions/App/Http/Controllers/Compras/RequerimientoController';
import { ESTADOS_COMPROBANTE, ESTADOS_PAGO } from './comprobantes';
import { ESTADOS, ESTADOS_OC } from './requerimientos';
import type { Tono } from './requerimientos';

export type DatosTrazabilidad = {
    requerimiento: { id: number; numero: string; estado: string } | null;
    cotizaciones: { recibidas: number; invitados: number } | null;
    ordenes: { id: number; numero: string; estado: string }[];
    recepciones: {
        id: number;
        numero: string;
        estado: string;
        estado_facturacion: string;
    }[];
    comprobantes: {
        id: number;
        numero: string;
        estado: string;
        estado_pago: string;
    }[];
    pagos: { id: number; numero: string; estado: string }[];
};

const props = defineProps<{
    traza: DatosTrazabilidad;
    /** Documento que se está viendo (se resalta). */
    actual: {
        tipo: 'requerimiento' | 'orden' | 'recepcion' | 'comprobante';
        id: number;
    };
}>();

type Documento = {
    clave: string;
    numero: string;
    estado: string;
    tono: Tono;
    href: ReturnType<typeof RequerimientoController.show> | string | null;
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
    const req = t.requerimiento;
    const lista: { titulo: string; vacio: string; docs: Documento[] }[] = [];

    if (req) {
        lista.push({
            titulo: 'Requerimiento',
            vacio: '',
            docs: [
                {
                    clave: `r${req.id}`,
                    numero: req.numero,
                    estado: ESTADOS[req.estado]?.label ?? req.estado,
                    tono: ESTADOS[req.estado]?.tono ?? 'gris',
                    href: RequerimientoController.show(req.id),
                    actual:
                        props.actual.tipo === 'requerimiento' &&
                        props.actual.id === req.id,
                    anulado: req.estado === 'ANULADA',
                },
            ],
        });
        lista.push({
            titulo: 'Cotizaciones',
            vacio: 'Sin cotizaciones',
            docs: t.cotizaciones?.recibidas
                ? [
                      {
                          clave: 'cot',
                          numero: `${t.cotizaciones.recibidas} de ${t.cotizaciones.invitados} proveedores`,
                          estado: 'recibidas',
                          tono: 'azul',
                          href: RequerimientoController.show(req.id, {
                              query: { pestana: 'cotizaciones' },
                          }),
                          actual: false,
                          anulado: false,
                      },
                  ]
                : [],
        });
    }

    lista.push({
        titulo: 'Órdenes de compra',
        vacio: 'Sin órdenes',
        docs: t.ordenes.map((o) => {
            const e = ESTADOS_OC[o.estado as keyof typeof ESTADOS_OC];

            return {
                clave: `o${o.id}`,
                numero: o.numero,
                estado: e?.label ?? o.estado,
                tono: e?.tono ?? 'gris',
                href: OrdenCompraController.show(o.id),
                actual:
                    props.actual.tipo === 'orden' && props.actual.id === o.id,
                anulado: o.estado === 'ANULADA',
            };
        }),
    });

    lista.push({
        titulo: 'Recepciones',
        vacio: 'Sin recepciones',
        docs: (t.recepciones ?? []).map((r) => {
            const e = estadoRecepcion(r);

            return {
                clave: `n${r.id}`,
                numero: r.numero,
                estado: e.label,
                tono: e.tono,
                href: RecepcionController.show(r.id),
                actual:
                    props.actual.tipo === 'recepcion' &&
                    props.actual.id === r.id,
                anulado: r.estado === 'ANULADA',
            };
        }),
    });

    lista.push({
        titulo: 'Comprobantes',
        vacio: 'Sin comprobantes',
        docs: t.comprobantes.map((c) => {
            const e =
                c.estado === 'ANULADA'
                    ? ESTADOS_COMPROBANTE.ANULADA
                    : ESTADOS_PAGO[c.estado_pago];

            return {
                clave: `c${c.id}`,
                numero: c.numero,
                estado: e?.label ?? c.estado,
                tono: e?.tono ?? 'gris',
                href: ComprobanteCompraController.show(c.id),
                actual:
                    props.actual.tipo === 'comprobante' &&
                    props.actual.id === c.id,
                anulado: c.estado === 'ANULADA',
            };
        }),
    });

    lista.push({
        titulo: 'Pagos',
        vacio: 'Sin pagos',
        docs: t.pagos.map((p) => ({
            clave: `p${p.id}`,
            numero: p.numero,
            estado: p.estado === 'ANULADO' ? 'Anulado' : 'Registrado',
            tono: p.estado === 'ANULADO' ? 'rojo' : 'verde',
            href: CuentaPagarController.pagoPdf(p.id).url,
            actual: false,
            anulado: p.estado === 'ANULADO',
        })),
    });

    return lista;
});
</script>

<template>
    <nav
        aria-label="Trazabilidad de la compra"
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
