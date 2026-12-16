import type { InertiaForm } from '@inertiajs/vue3';
import type {
    PresentacionOpcion,
    ProductoOpcion,
    Tono,
} from '@/components/compras/requerimientos';

type Estado = { label: string; tono: Tono };

export const ESTADOS_COTIZACION: Record<string, Estado> = {
    BORRADOR: { label: 'Borrador', tono: 'gris' },
    ENVIADA: { label: 'Enviada', tono: 'azul' },
    ACEPTADA: { label: 'Aceptada', tono: 'verde' },
    RECHAZADA: { label: 'Rechazada', tono: 'rojo' },
    VENCIDA: { label: 'Vencida', tono: 'ambar' },
    CONVERTIDA: { label: 'Convertida', tono: 'violeta' },
    ANULADA: { label: 'Anulada', tono: 'rojo' },
};

export const ESTADOS_PEDIDO: Record<string, Estado> = {
    BORRADOR: { label: 'Borrador', tono: 'gris' },
    APROBADO: { label: 'Aprobado', tono: 'azul' },
    PARCIAL: { label: 'Facturado parcial', tono: 'cian' },
    FACTURADO: { label: 'Facturado', tono: 'verde' },
    VENCIDO: { label: 'Vencido', tono: 'ambar' },
    ANULADO: { label: 'Anulado', tono: 'rojo' },
};

export const ESTADOS_PAGO: Record<string, Estado> = {
    PENDIENTE: { label: 'Por cobrar', tono: 'ambar' },
    PARCIAL: { label: 'Cobro parcial', tono: 'azul' },
    PAGADO: { label: 'Cobrado', tono: 'verde' },
};

export const TIPOS_COMPROBANTE: Record<string, string> = {
    FACTURA: 'Factura',
    BOLETA: 'Boleta',
    NOTA_VENTA: 'Nota de venta',
    NOTA_CREDITO: 'Nota de crédito',
};

/** Estado de un comprobante: anulado o su situación de cobro. */
export function estadoComprobante(c: {
    estado: string;
    estado_pago: string;
    tipo_comprobante?: string;
}): Estado {
    if (c.estado === 'ANULADA') return { label: 'Anulado', tono: 'rojo' };
    if (c.tipo_comprobante === 'NOTA_CREDITO')
        return { label: 'Emitida', tono: 'violeta' };

    return (
        ESTADOS_PAGO[c.estado_pago] ?? { label: c.estado_pago, tono: 'gris' }
    );
}

export type PresentacionVenta = PresentacionOpcion & {
    es_venta: boolean;
    precio: number;
    precio_minimo: number | null;
};

export type ProductoVenta = Omit<ProductoOpcion, 'presentaciones'> & {
    tipo_afectacion_igv: string;
    stock_almacen: number;
    presentaciones: PresentacionVenta[];
};

export type ClienteVenta = {
    id: number;
    tipo_documento: string;
    numero_documento: string;
    razon_social: string;
    lista_precio_id: number | null;
    vendedor_id: number | null;
    condicion_pago: string;
    dias_credito: number;
    limite_credito: number;
    bloqueado: boolean;
    credito_disponible: number | null;
    direccion_fiscal: string | null;
    direcciones: {
        id: number;
        nombre: string;
        direccion: string;
        principal: boolean;
    }[];
};

export type ItemVenta = {
    id?: number | null;
    origen_detalle_id?: number | null;
    producto_id: number;
    producto_presentacion_id: number | null;
    cantidad: number | string;
    precio_unitario: number | string;
    descuento: number | string;
    producto: ProductoVenta | null;
};

export type DatosDocumentoVenta = {
    fecha: string;
    valido_hasta: string | null;
    cliente_id: number | null;
    cliente_direccion_id: number | null;
    vendedor_id: number | null;
    almacen_id: number | null;
    lista_precio_id: number | null;
    moneda_id: number | null;
    tipo_cambio: number | string;
    condicion_pago: string;
    dias_credito: number | string;
    observacion: string | null;
    version?: string;
    items: ItemVenta[];
};

export type FormDocumentoVenta = InertiaForm<DatosDocumentoVenta>;

export type CatalogosVenta = {
    almacenes: {
        id: number;
        codigo: string;
        nombre: string;
        es_principal: boolean;
    }[];
    monedas: {
        id: number;
        codigo: string;
        simbolo: string;
        es_base: boolean;
    }[];
    vendedores: { id: number; codigo: string; nombres: string }[];
    listasPrecio: {
        id: number;
        nombre: string;
        moneda_id: number;
        es_defecto: boolean;
    }[];
    tiposCambio: Record<number, number | null>;
    igv: number;
    almacenDefecto: number | null;
};

export type DatosTrazabilidadVenta = {
    cotizacion: { id: number; numero: string; estado: string } | null;
    pedidos: { id: number; numero: string; estado: string }[];
    comprobantes: {
        id: number;
        numero: string;
        tipo: string;
        estado: string;
        estado_pago: string;
    }[];
    notas: {
        id: number;
        numero: string;
        tipo: string;
        estado: string;
        estado_pago: string;
    }[];
    cobros: { id: number; numero: string; estado: string }[];
};

const redondear = (n: number) => Math.round(n * 100) / 100;

/** Importes de una línea con precio que incluye IGV (como LineasVenta::importes). */
export function importesLinea(
    cantidad: number,
    precio: number,
    descuento: number,
    afectacion: string,
    igv: number,
) {
    const total = redondear(cantidad * precio - descuento);
    const subtotal =
        afectacion === '10' ? redondear(total / (1 + igv / 100)) : total;

    return { total, subtotal, igv: redondear(total - subtotal) };
}

export function totalesDocumento(
    lineas: {
        cantidad: number;
        precio: number;
        descuento: number;
        afectacion: string;
    }[],
    igv: number,
) {
    const t = {
        op_gravada: 0,
        op_exonerada: 0,
        op_inafecta: 0,
        descuento: 0,
        igv: 0,
        total: 0,
    };
    for (const l of lineas) {
        const imp = importesLinea(
            l.cantidad,
            l.precio,
            l.descuento,
            l.afectacion,
            igv,
        );
        if (l.afectacion === '20') t.op_exonerada += imp.subtotal;
        else if (l.afectacion === '30') t.op_inafecta += imp.subtotal;
        else t.op_gravada += imp.subtotal;
        t.igv += imp.igv;
        t.total += imp.total;
        t.descuento += l.descuento;
    }

    return Object.fromEntries(
        Object.entries(t).map(([k, v]) => [k, redondear(v)]),
    ) as typeof t;
}

export const hoy = (dias = 0) => {
    const d = new Date();
    d.setDate(d.getDate() + dias);

    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};
