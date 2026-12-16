import type { InertiaForm } from '@inertiajs/vue3';
import type { Ref } from '@/types/maestros';

export type Presentacion = {
    id?: number | null;
    unidad_medida_id: number | null;
    nombre: string;
    factor: string | number;
    codigo_barras: string | null;
    precio_venta: string | number;
    es_compra: boolean;
    es_venta: boolean;
    activo: boolean;
};

export type Producto = {
    id: number;
    codigo: string;
    codigo_digemid: string | null;
    nombre: string;
    principio_activo: string | null;
    concentracion: string | null;
    categoria_id: number | null;
    laboratorio_id: number | null;
    forma_farmaceutica_id: number | null;
    registro_sanitario: string | null;
    vencimiento_registro: string | null;
    tipo_afectacion_igv: string;
    condicion_venta: string;
    controlado: boolean;
    condicion_almacenamiento: string;
    temperatura_min: string | null;
    temperatura_max: string | null;
    stock_minimo: string;
    stock_maximo: string | null;
    activo: boolean;
    categoria: Ref | null;
    laboratorio: Ref | null;
    forma_farmaceutica: Ref | null;
    unidad_minima: { id: number; codigo: string; nombre: string } | null;
    presentaciones: (Presentacion & { id: number })[];
};

/** Fila del listado de productos: catálogo más existencias (en unidad mínima). */
export type FilaProducto = Producto & {
    stock: string | number;
    reservado: string | number;
    disponible: string | number;
    valorizado: string | number;
    proximo_vencimiento: string | null;
    almacenes_bajo_minimo: number;
    almacenes_sobre_maximo: number;
};

export type DatosProducto = Omit<
    Producto,
    | 'id'
    | 'categoria'
    | 'laboratorio'
    | 'forma_farmaceutica'
    | 'unidad_minima'
    | 'presentaciones'
> & {
    presentaciones: Presentacion[];
};

export type FormProducto = InertiaForm<DatosProducto>;

export type Unidad = { id: number; codigo: string; nombre: string };

export type CatalogosProducto = {
    categorias: Ref[];
    laboratorios: Ref[];
    formas: Ref[];
    unidades: Unidad[];
};

export const CONDICIONES_VENTA = [
    { value: 'LIBRE', label: 'Venta libre' },
    { value: 'RECETA', label: 'Con receta médica' },
    { value: 'RECETA_RETENIDA', label: 'Receta retenida' },
];

export const ALMACENAMIENTO = [
    { value: 'AMBIENTE', label: 'T° ambiente (15–30 °C)' },
    { value: 'REFRIGERADO', label: 'Refrigerado (2–8 °C)' },
    { value: 'CONGELADO', label: 'Congelado' },
];

export const AFECTACION_IGV = [
    { value: '10', label: 'Gravado (IGV)' },
    { value: '20', label: 'Exonerado' },
    { value: '30', label: 'Inafecto' },
];
