import type { InertiaForm } from '@inertiajs/vue3';

export type Tono =
    | 'gris'
    | 'azul'
    | 'verde'
    | 'ambar'
    | 'rojo'
    | 'violeta'
    | 'cian';

export const ESTADOS: Record<string, { label: string; tono: Tono }> = {
    BORRADOR: { label: 'Borrador', tono: 'gris' },
    ENVIADA: { label: 'Enviado', tono: 'azul' },
    EN_EVALUACION: { label: 'En evaluación', tono: 'ambar' },
    ADJUDICADA: { label: 'Adjudicado', tono: 'verde' },
    CERRADA: { label: 'Cerrado', tono: 'violeta' },
    ANULADA: { label: 'Anulado', tono: 'rojo' },
};

/** Estados en los que se pueden registrar o editar cotizaciones. */
export const ACEPTA_COTIZACIONES = ['BORRADOR', 'ENVIADA', 'EN_EVALUACION'];

export type PresentacionOpcion = {
    id: number;
    nombre: string;
    factor: number;
    es_compra: boolean;
};

export type ProductoOpcion = {
    id: number;
    codigo: string;
    nombre: string;
    concentracion: string | null;
    laboratorio: string | null;
    presentaciones: PresentacionOpcion[];
    stock_almacen?: number;
    stock_minimo?: number;
};

export type ItemFormulario = {
    id?: number | null;
    producto_id: number;
    producto_presentacion_id: number | null;
    cantidad: number | string;
    especificaciones: string | null;
    cotizado?: boolean;
    producto: ProductoOpcion;
};

export type InvitacionFormulario = {
    proveedor_id: number;
    proveedor_contacto_id: number | null;
    cotizo?: boolean;
};

export type DatosRequerimiento = {
    fecha: string;
    fecha_limite: string | null;
    almacen_id: number | null;
    observacion: string | null;
    items: ItemFormulario[];
    proveedores: InvitacionFormulario[];
};

export type FormRequerimiento = InertiaForm<DatosRequerimiento>;

export type ProveedorCatalogo = {
    id: number;
    numero_documento: string;
    razon_social: string;
    email: string | null;
    contactos: {
        id: number;
        nombre: string;
        email: string | null;
        principal: boolean;
    }[];
};

/* Detalle del requerimiento (página de seguimiento) */

export type Oferta = {
    id: number;
    cotizacion_id: number;
    solicitud_detalle_id: number;
    producto_presentacion_id: number;
    cantidad_ofertada: string;
    precio_unitario: string;
    descuento_porcentaje: string;
    bonificacion: string;
    precio_efectivo: string | null;
    fecha_vencimiento_ofertada: string | null;
    dias_entrega: number | null;
    disponible: boolean;
    seleccionado: boolean;
    motivo_seleccion: string | null;
};

export type Cotizacion = {
    id: number;
    proveedor_id: number;
    numero_proveedor: string | null;
    fecha: string;
    valida_hasta: string | null;
    moneda_id: number;
    tipo_cambio: string;
    condicion_pago: string | null;
    dias_entrega: number | null;
    subtotal: string;
    igv: string;
    total: string;
    proveedor: { id: number; numero_documento: string; razon_social: string };
    moneda: { id: number; codigo: string; simbolo: string };
    detalles: Oferta[];
};

export type ItemRequerimiento = {
    id: number;
    producto_id: number;
    producto_presentacion_id: number;
    cantidad: string;
    especificaciones: string | null;
    stock_almacen: number;
    producto: {
        id: number;
        codigo: string;
        nombre: string;
        concentracion: string | null;
        stock_minimo: string;
        laboratorio: { id: number; nombre: string } | null;
        presentaciones: {
            id: number;
            nombre: string;
            factor: string;
            es_compra: boolean;
        }[];
    };
    presentacion: { id: number; nombre: string; factor: string };
};

export type Invitacion = {
    id: number;
    proveedor_id: number;
    enviado_at: string | null;
    estado: 'PENDIENTE' | 'RESPONDIO' | 'NO_RESPONDIO';
    /** Enlace del portal para que el proveedor llene su cotización (null en borrador). */
    enlace: string | null;
    proveedor: {
        id: number;
        numero_documento: string;
        razon_social: string;
        email: string | null;
        telefono: string | null;
        moneda_id: number | null;
        dias_credito: number;
    };
    contacto: {
        id: number;
        nombre: string;
        email: string | null;
        telefono: string | null;
    } | null;
};

export type Requerimiento = {
    id: number;
    numero: string;
    fecha: string;
    fecha_limite: string | null;
    estado: string;
    observacion: string | null;
    almacen: { id: number; codigo: string; nombre: string };
    usuario: { id: number; name: string } | null;
    detalles: ItemRequerimiento[];
    invitaciones: Invitacion[];
    cotizaciones: Cotizacion[];
    ordenes_count: number;
    ordenes: OrdenCompraResumen[];
};

export type MonedaOpcion = {
    id: number;
    codigo: string;
    simbolo: string;
    es_base: boolean;
};
export type ProveedorOpcion = {
    id: number;
    numero_documento: string;
    razon_social: string;
    moneda_id: number | null;
    dias_credito: number;
};

/* Registro de cotización */

export type LineaCotizacion = {
    solicitud_detalle_id: number;
    disponible: boolean;
    producto_presentacion_id: number | null;
    cantidad_ofertada: number | string | null;
    precio_unitario: number | string | null;
    descuento_porcentaje: number | string | null;
    bonificacion: number | string | null;
    fecha_vencimiento_ofertada: string | null;
    dias_entrega: number | string | null;
};

export type DatosCotizacion = {
    proveedor_id: number | null;
    numero_proveedor: string | null;
    fecha: string;
    valida_hasta: string | null;
    moneda_id: number | null;
    tipo_cambio: number | string | null;
    condicion_pago: string | null;
    dias_entrega: number | string | null;
    lineas: LineaCotizacion[];
};

export type FormCotizacion = InertiaForm<DatosCotizacion>;

export const CONDICIONES_PAGO = [
    { value: 'CONTADO', label: 'Contado' },
    { value: 'CREDITO_15', label: 'Crédito 15 días' },
    { value: 'CREDITO_30', label: 'Crédito 30 días' },
    { value: 'CREDITO_45', label: 'Crédito 45 días' },
    { value: 'CREDITO_60', label: 'Crédito 60 días' },
    { value: 'CREDITO_90', label: 'Crédito 90 días' },
];

/** Misma fórmula que el servidor: costo por unidad mínima en moneda base. */
export function precioEfectivo(
    precio: number,
    descuento: number,
    cantidad: number,
    bonificacion: number,
    factor: number,
    tipoCambio: number,
): number | null {
    if (!(cantidad > 0) || !(factor > 0) || !(precio > 0)) {
        return null;
    }

    return (
        ((precio * (1 - descuento / 100) * cantidad) /
            (cantidad + bonificacion) /
            factor) *
        tipoCambio
    );
}

export function hoyLocal(dias = 0): string {
    const d = new Date();
    d.setDate(d.getDate() + dias);

    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

/** "CREDITO_45" → "Crédito 45 días". */
export function condicionPago(valor: string | null | undefined): string {
    if (!valor) {
        return '—';
    }
    const conocida = CONDICIONES_PAGO.find((c) => c.value === valor);
    if (conocida) {
        return conocida.label;
    }
    const dias = valor.match(/^CREDITO_(\d+)$/)?.[1];

    return dias ? `Crédito ${dias} días` : valor;
}

/* Órdenes de compra generadas desde el requerimiento */

export type OrdenCompraResumen = {
    id: number;
    numero: string;
    fecha: string;
    fecha_entrega: string | null;
    condicion_pago: string | null;
    subtotal: string;
    igv: string;
    total: string;
    estado: 'BORRADOR' | 'APROBADA' | 'PARCIAL' | 'RECIBIDA' | 'ANULADA';
    detalles_count: number;
    proveedor: { id: number; numero_documento: string; razon_social: string };
    moneda: { id: number; codigo: string; simbolo: string };
};

export const ESTADOS_OC: Record<
    OrdenCompraResumen['estado'],
    { label: string; tono: Tono }
> = {
    BORRADOR: { label: 'Borrador', tono: 'gris' },
    APROBADA: { label: 'Aprobada', tono: 'azul' },
    PARCIAL: { label: 'Recepción parcial', tono: 'ambar' },
    RECIBIDA: { label: 'Recibida', tono: 'verde' },
    ANULADA: { label: 'Anulada', tono: 'rojo' },
};
