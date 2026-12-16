import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import type { FlashToast } from '@/types/ui';

/** Mensajes de estado de Fortify (props.status) que no vienen traducidos. */
const ESTADOS: Record<string, string> = {
    'verification-link-sent':
        'Se envió un nuevo enlace de verificación a su correo electrónico.',
    'two-factor-authentication-enabled': 'Autenticación en dos pasos activada.',
    'two-factor-authentication-disabled':
        'Autenticación en dos pasos desactivada.',
    'two-factor-authentication-confirmed':
        'Autenticación en dos pasos confirmada.',
    'recovery-codes-generated': 'Se generaron nuevos códigos de recuperación.',
    'password-updated': 'Contraseña actualizada.',
    'profile-information-updated': 'Perfil actualizado.',
};

const ERRORES_HTTP: Record<number, string> = {
    403: 'No tiene permiso para realizar esta acción.',
    404: 'El recurso solicitado no existe.',
    413: 'El archivo enviado es demasiado grande.',
    419: 'Su sesión expiró. Recargue la página e inténtelo de nuevo.',
    429: 'Demasiadas solicitudes. Espere un momento e inténtelo de nuevo.',
    503: 'El sistema está en mantenimiento. Inténtelo más tarde.',
};

/** Tras un envío con errores, lleva la vista y el foco al primer campo marcado. */
function irAlPrimerError(): void {
    // Espera a que la página pinte los errores recibidos
    window.setTimeout(() => {
        const campo = document.querySelector<HTMLElement>(
            '[aria-invalid="true"]',
        );
        const destino =
            campo ??
            document.querySelector<HTMLElement>('main .text-destructive');
        destino?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        campo?.focus({ preventScroll: true });
    }, 60);
}

/**
 * Todas las notificaciones del sistema se muestran como toast:
 * - mensajes flash del servidor (Inertia::flash('toast', ...)),
 * - errores de validación y de reglas de negocio (además del mensaje junto a cada campo),
 * - mensajes de estado de autenticación (props.status),
 * - errores HTTP y de conexión.
 */
export function initializeFlashToast(): void {
    router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;
        const data = flash?.toast as FlashToast | undefined;

        if (data) {
            toast[data.type](data.message);
        }
    });

    router.on('error', (event) => {
        const errores = Object.values(
            ((event as CustomEvent).detail?.errors ?? {}) as Record<
                string,
                string
            >,
        ).filter(Boolean);

        if (!errores.length) {
            return;
        }

        irAlPrimerError();

        toast.error(errores[0], {
            id: 'errores-validacion',
            description:
                errores.length > 1
                    ? `Y ${errores.length - 1} ${errores.length === 2 ? 'error más' : 'errores más'}: revise los campos marcados en rojo.`
                    : undefined,
        });
    });

    // Mensajes de estado: se muestran una vez por cada mensaje nuevo
    let ultimoEstado: string | null = null;
    router.on('navigate', (event) => {
        const estado = (event as CustomEvent).detail?.page?.props?.status as
            | string
            | null
            | undefined;

        if (estado && estado !== ultimoEstado) {
            toast.success(ESTADOS[estado] ?? estado);
        }
        ultimoEstado = estado ?? null;
    });

    router.on('httpException', (event) => {
        const status = (event as CustomEvent).detail?.response?.status as
            | number
            | undefined;

        toast.error(
            (status ? ERRORES_HTTP[status] : undefined) ??
                'Ocurrió un error en el servidor. Inténtelo de nuevo.',
        );

        // En desarrollo se mantiene la ventana con el detalle del error
        if (import.meta.env.PROD) {
            event.preventDefault();
        }
    });

    router.on('networkError', () => {
        toast.error(
            'No hay conexión con el servidor. Revise su conexión a internet.',
        );
    });
}
