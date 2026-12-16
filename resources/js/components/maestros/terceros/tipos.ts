import type { InertiaForm } from '@inertiajs/vue3';

export const TIPOS_DOCUMENTO = [
    { value: 'RUC', label: 'RUC' },
    { value: 'DNI', label: 'DNI' },
    { value: 'CE', label: 'C. extranjería' },
];

export type ImporteMoneda = {
    importe: string | number;
    moneda: { codigo: string };
};
export type Direccion = {
    id?: number | null;
    nombre: string;
    direccion: string;
    ubigeo: string | null;
    contacto: string | null;
    telefono: string | null;
    principal: boolean;
};

export type Cliente = {
    id: number;
    tipo_documento: string;
    numero_documento: string;
    razon_social: string;
    tipo_cliente: string;
    autorizacion_digemid: string | null;
    direccion_fiscal: string | null;
    ubigeo: string | null;
    telefono: string | null;
    email: string | null;
    lista_precio_id: number | null;
    vendedor_id: number | null;
    condicion_pago: string;
    limite_credito: string;
    dias_credito: number;
    bloqueado: boolean;
    activo: boolean;
    vendedor: { id: number; codigo: string; nombres: string } | null;
    lista_precio: { id: number; nombre: string } | null;
    ventas: ImporteMoneda[];
    direcciones_count: number;
    direcciones: (Direccion & { id: number })[];
    deuda: string | null;
};

export type DatosCliente = Omit<
    Cliente,
    | 'id'
    | 'ventas'
    | 'direcciones_count'
    | 'vendedor'
    | 'lista_precio'
    | 'deuda'
    | 'direcciones'
> & {
    direcciones: Direccion[];
};

export type FormCliente = InertiaForm<DatosCliente>;

export type Contacto = {
    id?: number | null;
    nombre: string;
    cargo: string | null;
    telefono: string | null;
    email: string | null;
    principal: boolean;
};

export type Proveedor = {
    id: number;
    tipo_documento: string;
    numero_documento: string;
    razon_social: string;
    nombre_comercial: string | null;
    direccion: string | null;
    telefono: string | null;
    email: string | null;
    moneda_id: number | null;
    dias_credito: number;
    activo: boolean;
    moneda: { id: number; codigo: string; simbolo: string } | null;
    compras: ImporteMoneda[];
    contacto_principal: Contacto | null;
    contactos: (Contacto & { id: number })[];
    productos_count: number;
    deuda: string | null;
};

export type DatosProveedor = Omit<
    Proveedor,
    | 'id'
    | 'compras'
    | 'contacto_principal'
    | 'moneda'
    | 'contactos'
    | 'productos_count'
    | 'deuda'
> & {
    contactos: Contacto[];
};

export type FormProveedor = InertiaForm<DatosProveedor>;
