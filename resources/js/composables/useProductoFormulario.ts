import { computed } from 'vue';
import ProductoController from '@/actions/App/Http/Controllers/Maestros/ProductoController';
import type {
    DatosProducto,
    Producto,
    Unidad,
} from '@/components/maestros/productos/tipos';
import { useMantenimiento } from '@/composables/useMantenimiento';
import type { Ref } from '@/types/maestros';

/** Alta y edición de productos con el diálogo FormularioProducto (listado y ficha). */
export function useProductoFormulario(fuente: {
    categorias: Ref[];
    laboratorios: Ref[];
    formas: Ref[];
    unidades: Unidad[];
}) {
    const catalogos = computed(() => ({
        categorias: fuente.categorias,
        laboratorios: fuente.laboratorios,
        formas: fuente.formas,
        unidades: fuente.unidades,
    }));

    const unidadNIU = () =>
        fuente.unidades.find((u) => u.codigo === 'NIU')?.id ??
        fuente.unidades[0]?.id ??
        null;

    const m = useMantenimiento<Producto, DatosProducto>({
        store: ProductoController.store,
        update: ProductoController.update,
        destroy: ProductoController.destroy,
        vacio: () => ({
            codigo: '',
            codigo_digemid: null,
            nombre: '',
            principio_activo: null,
            concentracion: null,
            categoria_id: null,
            laboratorio_id: null,
            forma_farmaceutica_id: null,
            registro_sanitario: null,
            vencimiento_registro: null,
            tipo_afectacion_igv: '10',
            condicion_venta: 'LIBRE',
            controlado: false,
            condicion_almacenamiento: 'AMBIENTE',
            temperatura_min: null,
            temperatura_max: null,
            stock_minimo: '0',
            stock_maximo: null,
            activo: true,
            presentaciones: [
                {
                    id: null,
                    unidad_medida_id: unidadNIU(),
                    nombre: 'Unidad',
                    factor: 1,
                    codigo_barras: null,
                    precio_venta: '',
                    es_compra: true,
                    es_venta: true,
                    activo: true,
                },
            ],
        }),
        desde: (r) => ({
            codigo: r.codigo,
            codigo_digemid: r.codigo_digemid,
            nombre: r.nombre,
            principio_activo: r.principio_activo,
            concentracion: r.concentracion,
            categoria_id: r.categoria_id,
            laboratorio_id: r.laboratorio_id,
            forma_farmaceutica_id: r.forma_farmaceutica_id,
            registro_sanitario: r.registro_sanitario,
            vencimiento_registro: r.vencimiento_registro?.slice(0, 10) ?? null,
            tipo_afectacion_igv: r.tipo_afectacion_igv,
            condicion_venta: r.condicion_venta,
            controlado: r.controlado,
            condicion_almacenamiento: r.condicion_almacenamiento,
            temperatura_min: r.temperatura_min,
            temperatura_max: r.temperatura_max,
            stock_minimo: r.stock_minimo,
            stock_maximo: r.stock_maximo,
            activo: r.activo,
            presentaciones: [...r.presentaciones]
                .sort((a, b) => Number(a.factor) - Number(b.factor))
                .map((p) => ({
                    id: p.id,
                    unidad_medida_id: p.unidad_medida_id,
                    nombre: p.nombre,
                    factor: Number(p.factor),
                    codigo_barras: p.codigo_barras,
                    precio_venta: Number(p.precio_venta).toFixed(2),
                    es_compra: p.es_compra,
                    es_venta: p.es_venta,
                    activo: p.activo,
                })),
        }),
    });

    return { m, form: m.form, catalogos };
}
