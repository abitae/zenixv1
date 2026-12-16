import type { InertiaForm } from '@inertiajs/vue3';
import type { LineaCotizacion } from '@/components/compras/requerimientos';

/** Producto pedido, tal como lo ve el proveedor en el portal (sin stock ni datos internos). */
export type ItemPortal = {
    id: number;
    cantidad: number;
    especificaciones: string | null;
    producto: { codigo: string; nombre: string; laboratorio: string | null };
    presentacion_id: number;
    presentaciones: { id: number; nombre: string; factor: number }[];
};

export type DatosCotizacionPortal = {
    numero_proveedor: string | null;
    valida_hasta: string | null;
    moneda_id: number | null;
    condicion_pago: string | null;
    dias_entrega: number | string | null;
    lineas: LineaCotizacion[];
};

export type FormCotizacionPortal = InertiaForm<DatosCotizacionPortal>;

export const subtotalLinea = (l: LineaCotizacion): number =>
    l.disponible
        ? Number(l.cantidad_ofertada || 0) *
          Number(l.precio_unitario || 0) *
          (1 - (Number(l.descuento_porcentaje) || 0) / 100)
        : 0;
