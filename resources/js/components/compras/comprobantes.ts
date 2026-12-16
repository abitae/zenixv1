import type { ProductoOpcion, Tono } from './requerimientos';

export const TIPOS_COMPROBANTE: Record<string, string> = {
    BOLETA: 'Boleta',
    FACTURA: 'Factura',
    NOTA_VENTA: 'Nota de venta',
    OTRO: 'Otro',
    NOTA_CREDITO: 'Nota de crédito',
    NOTA_DEBITO: 'Nota de débito',
};

export const ESTADOS_COMPROBANTE: Record<
    string,
    { label: string; tono: Tono }
> = {
    REGISTRADA: { label: 'Registrado', tono: 'verde' },
    ANULADA: { label: 'Anulado', tono: 'rojo' },
};

export const ESTADOS_PAGO: Record<string, { label: string; tono: Tono }> = {
    PENDIENTE: { label: 'Pendiente', tono: 'ambar' },
    PARCIAL: { label: 'Pago parcial', tono: 'azul' },
    PAGADO: { label: 'Pagado', tono: 'verde' },
};

/** Tipos que se pueden registrar como comprobante de compra (en el orden del selector). */
export const TIPOS_REGISTRABLES = [
    { value: 'BOLETA', label: 'Boleta' },
    { value: 'FACTURA', label: 'Factura' },
    { value: 'NOTA_VENTA', label: 'Nota de venta' },
    { value: 'OTRO', label: 'Otros' },
] as const;

export type TipoComprobanteCompra =
    (typeof TIPOS_REGISTRABLES)[number]['value'];

/** Pago aplicado a un comprobante. */
export type PagoAplicado = {
    id: number;
    monto: string;
    pago: {
        id: number;
        numero: string;
        fecha: string;
        referencia: string | null;
        estado: 'REGISTRADO' | 'ANULADO';
        metodo_pago: { id: number; nombre: string } | null;
    };
};

export type LineaComprobante = {
    orden_compra_detalle_id: number | null;
    /** Línea de la nota de ingreso que se factura (comprobante con orden de compra). */
    recepcion_detalle_id?: number | null;
    /** Número de la nota de ingreso, para mostrarlo. */
    recepcion?: string;
    producto_id: number;
    producto_presentacion_id: number | null;
    cantidad: number | string;
    /** Cantidad recibida pendiente de facturar (solo líneas de una recepción). */
    pendiente?: number;
    bonificacion: number | string;
    precio_unitario: number | string;
    descuento: number | string;
    numero_lote: string;
    fecha_vencimiento: string;
    producto: ProductoOpcion;
};

export type DatosComprobante = {
    orden_compra_id: number | null;
    tipo_comprobante: TipoComprobanteCompra;
    serie: string;
    numero: string;
    proveedor_id: number | null;
    almacen_id: number | null;
    fecha_emision: string;
    fecha_vencimiento_pago: string | null;
    moneda_id: number | null;
    tipo_cambio: number | string;
    observacion: string;
    items: LineaComprobante[];
};

export const importeLinea = (l: LineaComprobante) =>
    Math.max(
        0,
        Number(l.cantidad || 0) * Number(l.precio_unitario || 0) -
            Number(l.descuento || 0),
    );

export function sumarDias(fecha: string, dias: number): string {
    const [a, m, d] = fecha.split('-').map(Number);
    const f = new Date(a, m - 1, d + dias);

    return `${f.getFullYear()}-${String(f.getMonth() + 1).padStart(2, '0')}-${String(f.getDate()).padStart(2, '0')}`;
}
