import type { InertiaForm } from '@inertiajs/vue3';

export type Cuenta = {
    banco: string;
    moneda: string;
    cuenta: string;
    cci: string;
};

export type CampoImagen = 'logo' | 'logo_ticket' | 'isotipo';

export type DatosEmpresa = {
    ruc: string;
    razon_social: string;
    nombre_comercial: string;
    direccion_fiscal: string;
    ubigeo: string;
    departamento: string;
    provincia: string;
    distrito: string;
    telefono: string;
    celular: string;
    email: string;
    web: string;
    color_primario: string;
    representante_legal: string;
    dni_representante: string;
    autorizacion_digemid: string;
    director_tecnico: string;
    colegiatura_director: string;
    moneda_id: number | null;
    igv_porcentaje: string | number;
    metodo_costeo: string;
    dias_alerta_vencimiento: number;
    decimales_precio: number;
    permitir_stock_negativo: boolean;
    permitir_vender_bajo_costo: boolean;
    pie_comprobante: string;
    cuentas_bancarias: Cuenta[];
    zona_horaria: string;
    logo: File | null;
    logo_ticket: File | null;
    isotipo: File | null;
    quitar: string[];
};

export type FormEmpresa = InertiaForm<DatosEmpresa>;
