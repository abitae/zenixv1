import type { Tono } from '@/components/compras/requerimientos';

/** Estado de facturación de una nota de ingreso vigente. */
export const FACTURACION: Record<string, { label: string; tono: Tono }> = {
    PENDIENTE: { label: 'Por facturar', tono: 'ambar' },
    PARCIAL: { label: 'Facturada en parte', tono: 'azul' },
    FACTURADA: { label: 'Facturada', tono: 'verde' },
};

/** Etiqueta de una recepción: anulada o su estado de facturación. */
export const estadoRecepcion = (r: {
    estado: string;
    estado_facturacion: string;
}): { label: string; tono: Tono } =>
    r.estado === 'ANULADA'
        ? { label: 'Anulada', tono: 'rojo' }
        : (FACTURACION[r.estado_facturacion] ?? {
              label: r.estado_facturacion,
              tono: 'gris',
          });
