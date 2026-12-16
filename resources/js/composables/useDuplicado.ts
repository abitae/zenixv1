import { ref, watch } from 'vue';
import ComprobanteCompraController from '@/actions/App/Http/Controllers/Compras/ComprobanteCompraController';
import type { DatosComprobante } from '@/components/compras/comprobantes';

export function useDuplicado(form: DatosComprobante) {
    const duplicado = ref<{ id: number; estado: string } | null>(null);
    const estadoConsulta = ref('');
    watch(
        () => [
            form.proveedor_id,
            form.tipo_comprobante,
            form.serie,
            form.numero,
        ],
        (_, _anterior, limpiar) => {
            duplicado.value = null;
            estadoConsulta.value = '';
            if (!form.proveedor_id || !form.serie.trim() || !form.numero.trim())
                return;
            const url = ComprobanteCompraController.existe.url({
                query: {
                    proveedor_id: form.proveedor_id,
                    tipo_comprobante: form.tipo_comprobante,
                    serie: form.serie,
                    numero: form.numero,
                },
            });
            const solicitud = new AbortController();
            estadoConsulta.value = 'Verificando…';
            const timer = setTimeout(async () => {
                try {
                    const r = await fetch(url, {
                        signal: solicitud.signal,
                        headers: { Accept: 'application/json' },
                    });
                    if (!r.ok) throw new Error();
                    const datos = await r.json();
                    if (solicitud.signal.aborted) return;
                    if (typeof datos.existe !== 'boolean') throw new Error();
                    duplicado.value = datos.existe
                        ? { id: datos.id, estado: datos.estado }
                        : null;
                    estadoConsulta.value = datos.existe
                        ? ''
                        : 'Sin coincidencias';
                } catch {
                    if (!solicitud.signal.aborted)
                        estadoConsulta.value =
                            'No se pudo verificar. Se validará al guardar.';
                }
            }, 400);
            limpiar(() => {
                clearTimeout(timer);
                solicitud.abort();
            });
        },
    );
    return { duplicado, estadoConsulta };
}
