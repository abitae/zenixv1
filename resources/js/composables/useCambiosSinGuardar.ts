import { router } from '@inertiajs/vue3';
import type { PendingVisit } from '@inertiajs/core';
import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Avisa antes de abandonar un formulario con cambios sin guardar: al navegar dentro del sistema
 * (diálogo de confirmación propio) y al cerrar o recargar la pestaña (aviso del navegador).
 * Los envíos del propio formulario (POST/PUT…) no se interrumpen.
 *
 * Uso: const salida = useCambiosSinGuardar(() => form.isDirty && !form.processing);
 *      <ConfirmarAccion v-model:abierto="salida.abierto.value" @confirmar="salida.salir" …>
 */
export function useCambiosSinGuardar(hayCambios: () => boolean) {
    const abierto = ref(false);
    let pendiente: PendingVisit | null = null;
    let permitir = false;

    const alCerrarPestana = (e: BeforeUnloadEvent) => {
        if (hayCambios()) {
            e.preventDefault();
        }
    };

    let quitarListener: (() => void) | null = null;

    onMounted(() => {
        window.addEventListener('beforeunload', alCerrarPestana);
        quitarListener = router.on('before', (event) => {
            const visita = (event as CustomEvent<{ visit: PendingVisit }>)
                .detail.visit;

            if (
                permitir ||
                visita.prefetch ||
                visita.method !== 'get' ||
                !hayCambios()
            ) {
                return;
            }

            event.preventDefault();
            pendiente = visita;
            abierto.value = true;
        });
    });

    onBeforeUnmount(() => {
        window.removeEventListener('beforeunload', alCerrarPestana);
        quitarListener?.();
    });

    /** Descarta los cambios y continúa con la navegación que se detuvo. */
    const salir = () => {
        abierto.value = false;
        if (!pendiente) {
            return;
        }
        permitir = true;
        router.visit(pendiente.url, {
            method: pendiente.method,
            data: pendiente.data,
            replace: pendiente.replace,
            preserveScroll: pendiente.preserveScroll,
            preserveState: pendiente.preserveState,
            onFinish: () => (permitir = false),
        });
        pendiente = null;
    };

    return { abierto, salir };
}
