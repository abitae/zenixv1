const numero = (decimales: number) =>
    new Intl.NumberFormat('es-PE', {
        minimumFractionDigits: decimales,
        maximumFractionDigits: decimales,
    });

const formatos = new Map<number, Intl.NumberFormat>();

/** 1234.5 → "1,234.50" */
export function num(
    valor: number | string | null | undefined,
    decimales = 2,
): string {
    if (valor === null || valor === undefined || valor === '') {
        return '—';
    }
    if (!formatos.has(decimales)) {
        formatos.set(decimales, numero(decimales));
    }

    return formatos.get(decimales)!.format(Number(valor));
}

/** Cantidades: sin decimales si es entero. */
export function cant(valor: number | string | null | undefined): string {
    if (valor === null || valor === undefined) {
        return '—';
    }

    return num(valor, Number.isInteger(Number(valor)) ? 0 : 3);
}

export function soles(
    valor: number | string | null | undefined,
    simbolo = 'S/',
): string {
    return valor === null || valor === undefined
        ? '—'
        : `${simbolo} ${num(valor)}`;
}

/** "2026-12-16" → "16/12/2026" */
export function fecha(valor: string | null | undefined): string {
    if (!valor) {
        return '—';
    }
    const [a, m, d] = valor.slice(0, 10).split('-');

    return `${d}/${m}/${a}`;
}

/** Fecha y hora ISO → "16/12/2026 15:30" (hora local). */
export function fechaHora(valor: string | null | undefined): string {
    if (!valor) {
        return '—';
    }
    const f = new Date(valor);
    if (Number.isNaN(f.getTime())) {
        return fecha(valor);
    }
    const dos = (n: number) => String(n).padStart(2, '0');

    return `${dos(f.getDate())}/${dos(f.getMonth() + 1)}/${f.getFullYear()} ${dos(f.getHours())}:${dos(f.getMinutes())}`;
}

/** Convierte "FARMACIA_HOSPITAL" en "Farmacia hospital". */
export function etiqueta(valor: string | null | undefined): string {
    if (!valor) {
        return '—';
    }
    const t = valor.replace(/_/g, ' ').toLowerCase();

    return t.charAt(0).toUpperCase() + t.slice(1);
}
