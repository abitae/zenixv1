import { usePage } from '@inertiajs/vue3';
export function puede(permiso: string) {
    const user = usePage().props.auth?.user;
    return (
        user?.rol === 'administrador' ||
        (user?.permisos ?? []).includes(permiso)
    );
}
export function pantalla(url: string) {
    const [modulo, area] = url.split('?')[0].split('/').filter(Boolean);
    return (
        modulo +
        '.' +
        (area === 'cuentas-por-pagar'
            ? 'cuentas_pagar'
            : area === 'cuentas-por-cobrar'
              ? 'cuentas_cobrar'
              : area === 'liquidaciones'
                ? 'comisiones'
                : area?.replaceAll('-', '_'))
    );
}
export function puedeActual(accion: string) {
    return puede(pantalla(usePage().url) + '.' + accion);
}
export function visible(href: string | { url: string }) {
    const ruta = typeof href === 'string' ? href : href.url;
    return ruta === '/dashboard' || puede(pantalla(ruta) + '.ver');
}
