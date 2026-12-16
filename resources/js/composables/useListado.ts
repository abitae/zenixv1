import { router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { computed, reactive, watch } from 'vue';
import FiltroController from '@/actions/App/Http/Controllers/FiltroController';
import type { FiltrosBase } from '@/types/maestros';

const iso = (d: Date) =>
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

/** Rango por defecto de los listados (igual que el trait RangoFechas del servidor). */
const RANGO_DEFECTO = (() => {
    const hasta = new Date();
    const desde = new Date();
    desde.setDate(desde.getDate() - 30);

    return { desde: iso(desde), hasta: iso(hasta) };
})();

/**
 * Estado de los filtros de un listado. No se muestran en la URL: se envían por POST al servidor,
 * que los guarda en la sesión y vuelve al listado con la URL limpia (ver RecordarFiltros).
 * El texto de búsqueda se aplica con debounce; el resto de filtros, al instante.
 */
export function useListado<F extends FiltrosBase>(inicial: F) {
    const filtros = reactive({ ...inicial }) as F;

    const enviar = (pagina?: number) => {
        router.post(
            FiltroController.url(),
            {
                url: window.location.pathname,
                filtros: {
                    ...filtros,
                    ...(pagina && pagina > 1 ? { page: pagina } : {}),
                },
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    // Al cambiar cualquier filtro se vuelve a la primera página
    const aplicar = () => enviar();
    const aplicarConRetardo = useDebounceFn(aplicar, 300);

    watch(
        () => ({ ...filtros }),
        (nuevo, anterior) => {
            if (nuevo.q !== anterior.q) {
                void aplicarConRetardo();
            } else {
                aplicar();
            }
        },
    );

    const ordenar = (columna: string) => {
        if (filtros.sort === columna) {
            filtros.dir = filtros.dir === 'asc' ? 'desc' : 'asc';
        } else {
            filtros.sort = columna;
            filtros.dir = 'asc';
        }
    };

    /** Recibe el enlace del paginador y solo toma de él el número de página. */
    const irA = (url: string | null) => {
        if (url) {
            enviar(
                Number(
                    new URL(url, window.location.origin).searchParams.get(
                        'page',
                    ),
                ) || 1,
            );
        }
    };

    /** Vacía los filtros indicados. */
    const limpiarFiltros = (claves: (keyof F)[]) => {
        for (const clave of claves) {
            (filtros[clave] as unknown) = '';
        }
    };

    /**
     * Hay filtros aplicados distintos de los por defecto (búsqueda, selects o un rango de fechas
     * distinto de los últimos 30 días). Las pestañas de estado, el orden y la paginación no cuentan.
     */
    const hayFiltros = computed(() => {
        const valores = filtros as Record<string, unknown>;

        return Object.entries(valores).some(([clave, valor]) => {
            if (['estado', 'sort', 'dir', 'per_page'].includes(clave)) {
                return false;
            }
            if (clave === 'desde' || clave === 'hasta') {
                return valor !== RANGO_DEFECTO[clave];
            }

            return valor !== '' && valor !== null && valor !== undefined;
        });
    });

    /** Vuelve a los filtros por defecto del listado (los decide el servidor), conservando registros por página. */
    const restablecer = () => {
        router.post(
            FiltroController.url(),
            {
                url: window.location.pathname,
                filtros: { per_page: filtros.per_page },
            },
            { preserveScroll: true, replace: true },
        );
    };

    return { filtros, ordenar, irA, limpiarFiltros, hayFiltros, restablecer };
}
