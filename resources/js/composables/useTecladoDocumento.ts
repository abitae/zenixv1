import { onMounted, onBeforeUnmount, useTemplateRef, watch } from 'vue';

export function useTecladoDocumento(errores: () => Record<string, unknown>) {
    const formulario = useTemplateRef<HTMLFormElement>('documento');
    watch(
        errores,
        (valores) => {
            const raiz = formulario.value;
            if (!raiz || !Object.keys(valores).length) return;
            const destino = raiz.querySelector<HTMLElement>(
                '[aria-invalid="true"]:not(:disabled), [data-error-campo] :is(input,button,select,textarea):not(:disabled)',
            );
            const aviso = raiz.querySelector<HTMLElement>(
                '[data-resumen-error]',
            );
            (destino ?? aviso)?.focus();
        },
        { flush: 'post', deep: true },
    );
    const teclado = (evento: KeyboardEvent) => {
        const raiz = formulario.value;
        if (
            !raiz ||
            evento.isComposing ||
            (evento.target instanceof HTMLElement &&
                evento.target.closest('[role="dialog"]'))
        )
            return;
        if (evento.ctrlKey && evento.key === 'Enter') {
            evento.preventDefault();
            evento.stopPropagation();
            const boton = raiz.querySelector<HTMLButtonElement>(
                'button[type="submit"]',
            );
            if (!evento.repeat && boton && !boton.disabled)
                raiz.requestSubmit(boton);
            return;
        }
        const producto =
            evento.key === 'F2' ||
            (evento.altKey && evento.key.toLowerCase() === 'n');
        if (producto || evento.key === 'F4') {
            const campo = producto
                ? raiz.querySelector<HTMLInputElement>(
                      '[data-buscar-producto]:enabled',
                  )
                : (raiz.querySelector<HTMLInputElement>(
                      '[data-proveedor]:enabled',
                  ) ??
                  raiz.querySelector<HTMLInputElement>(
                      '[data-selector-documento]:enabled',
                  ));
            if (campo) {
                evento.preventDefault();
                campo.focus();
                campo.click();
                campo.select();
            }
        }
    };
    const sinFoco = (evento: KeyboardEvent) => {
        if (
            evento.target === document.body &&
            !document.querySelector('[role="dialog"]') &&
            !evento.ctrlKey
        )
            teclado(evento);
    };
    onMounted(() => document.addEventListener('keydown', sinFoco));
    onBeforeUnmount(() => document.removeEventListener('keydown', sinFoco));
    return teclado;
}

export function avanzarLinea(evento: KeyboardEvent) {
    const actual = evento.target;
    if (
        evento.defaultPrevented ||
        evento.isComposing ||
        !(actual instanceof HTMLInputElement) ||
        actual.getAttribute('role') === 'combobox'
    )
        return;
    evento.preventDefault();
    const campos = Array.from(
        (
            evento.currentTarget as HTMLElement
        ).querySelectorAll<HTMLInputElement>(
            'input:enabled:not([readonly]):not([type="hidden"])',
        ),
    ).filter((c) => c.getClientRects().length);
    campos[campos.indexOf(actual) + (evento.shiftKey ? -1 : 1)]?.focus();
}
