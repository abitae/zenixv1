import type { InertiaForm } from '@inertiajs/vue3';
import { router, useForm } from '@inertiajs/vue3';
import { puedeActual } from '@/lib/permisos';
import { onBeforeUnmount, ref } from 'vue';

type Accion = {
    url: string;
    method: 'get' | 'post' | 'put' | 'patch' | 'delete';
};

type Opciones<T, F> = {
    store: () => Accion;
    update: (id: number) => Accion;
    destroy: (id: number) => Accion;
    /** Valores de un registro nuevo. */
    ficha?: (id: number) => string;
    vacio: () => F;
    /** Valores del formulario a partir de un registro existente. */
    desde: (registro: T) => F;
};

/**
 * Alta, edición y eliminación con un diálogo: mantiene el formulario, el registro en edición
 * y el registro a eliminar.
 */
export function useMantenimiento<T extends { id: number }, F extends object>(
    opciones: Opciones<T, F>,
) {
    const abierto = ref(false);
    const editando = ref<T | null>(null);
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    const form = useForm(opciones.vacio() as any) as InertiaForm<F>;

    const cargar = (valores: F) => {
        form.defaults(structuredClone(valores) as never);
        form.reset();
        form.clearErrors();
    };

    let consulta: AbortController | undefined;
    let version: string | undefined;
    const cargando = ref(false);
    const fallo = ref('');
    onBeforeUnmount(() => consulta?.abort());
    const nuevo = () => {
        if (!puedeActual('crear')) return;
        consulta?.abort();
        version = undefined;
        cargando.value = false;
        fallo.value = '';
        editando.value = null;
        cargar(opciones.vacio());
        abierto.value = true;
    };

    const editar = async (registro: T) => {
        if (!puedeActual('editar')) return;
        if (opciones.ficha) {
            consulta?.abort();
            const control = new AbortController();
            consulta = control;
            cargando.value = true;
            fallo.value = '';
            try {
                const respuesta = await fetch(
                    opciones.ficha(registro.id) + '?editar=1',
                    {
                        signal: control.signal,
                        headers: { Accept: 'application/json' },
                    },
                );
                if (!respuesta.ok) throw new Error();
                const ficha = await respuesta.json();
                if (control.signal.aborted) return;
                registro = { ...registro, ...ficha.registro };
                version = ficha.version;
            } catch {
                if (!control.signal.aborted)
                    fallo.value =
                        'No se pudo cargar la ficha. Vuelva a intentar la edición.';
                return;
            } finally {
                if (!control.signal.aborted) cargando.value = false;
            }
        }
        editando.value = registro;
        cargar(opciones.desde(registro));
        abierto.value = true;
    };

    const guardar = () => {
        const accion = editando.value
            ? opciones.update(editando.value.id)
            : opciones.store();

        if (form.processing) return;
        if (opciones.ficha) form.transform((datos) => ({ ...datos, version }));
        form.submit(accion, {
            preserveScroll: true,
            onSuccess: () => {
                abierto.value = false;
            },
        });
    };

    const aEliminar = ref<T | null>(null);
    const eliminando = ref(false);

    const confirmarEliminar = (registro: T) => {
        aEliminar.value = registro;
    };

    const eliminar = () => {
        if (!aEliminar.value) {
            return;
        }

        router.visit(opciones.destroy(aEliminar.value.id), {
            preserveScroll: true,
            onStart: () => (eliminando.value = true),
            onFinish: () => {
                eliminando.value = false;
                aEliminar.value = null;
            },
        });
    };

    return {
        abierto,
        cargando,
        fallo,
        editando,
        form,
        nuevo,
        editar,
        guardar,
        aEliminar,
        eliminando,
        confirmarEliminar,
        eliminar,
    };
}
