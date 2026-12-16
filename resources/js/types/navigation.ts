import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';

export type BreadcrumbItem = {
    title: string;
    /** Sin href se muestra como texto (p. ej. el nombre del módulo). */
    href?: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    isActive?: boolean;
    /** Contador de pendientes junto al menú (se oculta si es 0). */
    badge?: number | null;
    /** Texto de ayuda del contador. */
    badgeTitulo?: string;
    /** Otras rutas en las que el menú también se considera activo (p. ej. las pestañas de una misma sección). */
    activoEn?: NonNullable<InertiaLinkProps['href']>[];
};
