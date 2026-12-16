import type { Tono } from '@/components/compras/requerimientos';

/** Estados de un lote. */
export const ESTADOS_LOTE: Record<string, { label: string; tono: Tono }> = {
    LIBERADO: { label: 'Liberado', tono: 'verde' },
    CUARENTENA: { label: 'Cuarentena', tono: 'ambar' },
    BLOQUEADO: { label: 'Bloqueado', tono: 'rojo' },
    VENCIDO: { label: 'Vencido', tono: 'gris' },
};

/** Tipos de movimiento del kardex. */
export const TIPOS_MOVIMIENTO: Record<string, { label: string; tono: Tono }> = {
    INVENTARIO_INICIAL: { label: 'Inventario inicial', tono: 'gris' },
    COMPRA: { label: 'Compra', tono: 'verde' },
    VENTA: { label: 'Venta', tono: 'azul' },
    DEVOLUCION_CLIENTE: { label: 'Devolución de cliente', tono: 'cian' },
    DEVOLUCION_PROVEEDOR: { label: 'Devolución a proveedor', tono: 'ambar' },
    TRANSF_SALIDA: { label: 'Transferencia (salida)', tono: 'violeta' },
    TRANSF_ENTRADA: { label: 'Transferencia (entrada)', tono: 'violeta' },
    AJUSTE_ENTRADA: { label: 'Ajuste (entrada)', tono: 'cian' },
    AJUSTE_SALIDA: { label: 'Ajuste (salida)', tono: 'ambar' },
    AJUSTE_COSTO: { label: 'Ajuste de costo', tono: 'gris' },
    ANULACION: { label: 'Anulación', tono: 'rojo' },
};

/** Días desde hoy hasta una fecha 'YYYY-MM-DD' (negativo si ya pasó). */
export function diasHasta(fecha: string): number {
    const [a, m, d] = fecha.slice(0, 10).split('-').map(Number);
    const hoy = new Date();

    return Math.round(
        (Date.UTC(a, m - 1, d) -
            Date.UTC(hoy.getFullYear(), hoy.getMonth(), hoy.getDate())) /
            86_400_000,
    );
}

/** Texto y color del vencimiento de un lote según los días de alerta. */
export function vencimientoLote(
    fecha: string,
    diasAlerta: number,
): { texto: string; clase: string } {
    const dias = diasHasta(fecha);
    if (dias < 0) {
        return {
            texto: `Vencido hace ${-dias} ${dias === -1 ? 'día' : 'días'}`,
            clase: 'text-destructive font-medium',
        };
    }
    if (dias <= diasAlerta) {
        return {
            texto: dias === 0 ? 'Vence hoy' : `Vence en ${dias} días`,
            clase: 'text-amber-600 dark:text-amber-400 font-medium',
        };
    }

    return { texto: `${dias} días`, clase: 'text-muted-foreground' };
}

/** Estados de una transferencia entre almacenes. */
export const ESTADOS_TRANSFERENCIA: Record<
    string,
    { label: string; tono: Tono }
> = {
    BORRADOR: { label: 'Borrador', tono: 'gris' },
    EN_TRANSITO: { label: 'En tránsito', tono: 'ambar' },
    RECIBIDA: { label: 'Recibida', tono: 'verde' },
    ANULADA: { label: 'Anulada', tono: 'rojo' },
};

/** Estados de un ajuste de inventario. */
export const ESTADOS_AJUSTE: Record<string, { label: string; tono: Tono }> = {
    BORRADOR: { label: 'Por aprobar', tono: 'ambar' },
    APROBADO: { label: 'Aprobado', tono: 'verde' },
    ANULADO: { label: 'Anulado', tono: 'rojo' },
};

/** Motivos de ajuste; `salida` indica los que solo retiran mercadería. */
export const MOTIVOS_AJUSTE: Record<
    string,
    { label: string; tono: Tono; ayuda: string; salida?: boolean }
> = {
    MERMA: {
        label: 'Merma',
        tono: 'ambar',
        ayuda: 'Pérdida o deterioro de mercadería.',
        salida: true,
    },
    VENCIDO: {
        label: 'Producto vencido',
        tono: 'rojo',
        ayuda: 'Retiro de lotes vencidos para su destrucción o devolución.',
        salida: true,
    },
    ROTURA: {
        label: 'Rotura',
        tono: 'ambar',
        ayuda: 'Envases rotos o dañados.',
        salida: true,
    },
    MUESTRA_MEDICA: {
        label: 'Muestra médica',
        tono: 'violeta',
        ayuda: 'Salida de unidades como muestra médica.',
        salida: true,
    },
    INVENTARIO_INICIAL: {
        label: 'Inventario inicial',
        tono: 'azul',
        ayuda: 'Carga de existencias al empezar a usar el sistema, con su lote y costo.',
    },
    INVENTARIO_FISICO: {
        label: 'Inventario físico',
        tono: 'cian',
        ayuda: 'Se cuenta lo que hay en el almacén y se ajusta la diferencia con el sistema.',
    },
    OTRO: {
        label: 'Otro',
        tono: 'gris',
        ayuda: 'Entrada o salida por otro motivo (explíquelo en la observación).',
    },
};

/** Lote con stock en un almacén (respuesta de LoteController::conStock). */
export type LoteAlmacen = {
    lote_id: number;
    numero_lote: string;
    fecha_vencimiento: string;
    estado: string;
    almacen_id: number;
    almacen: string;
    cantidad: number;
    reservado: number;
    disponible: number;
    costo_unitario: number;
    producto: {
        id: number;
        codigo: string;
        nombre: string;
        concentracion: string | null;
        laboratorio: string | null;
    };
};

/** Lo mínimo que necesita el selector de lote. */
export type LoteOpcion = Pick<
    LoteAlmacen,
    'lote_id' | 'numero_lote' | 'fecha_vencimiento' | 'estado'
> & { cantidad?: number; disponible?: number };
