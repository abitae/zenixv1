<script setup lang="ts">
import { visible } from '@/lib/permisos';
import { Link } from '@inertiajs/vue3';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import almacen from '@/routes/almacen';

/** Navegación entre las tablas auxiliares del catálogo de productos (un solo menú, una pestaña por tabla). */
const TABLAS_PRODUCTOS = [
    { label: 'Categorías', href: almacen.categorias.index() },
    { label: 'Laboratorios', href: almacen.laboratorios.index() },
    {
        label: 'Formas farmacéuticas',
        href: almacen.formas_farmaceuticas.index(),
    },
    { label: 'Unidades de medida', href: almacen.unidades_medida.index() },
    { label: 'Listas de precio', href: almacen.listas_precio.index() },
];

const { isCurrentUrl } = useCurrentUrl();
</script>

<template>
    <nav
        class="flex gap-1 overflow-x-auto border-b bg-muted/30 px-2 pt-1.5"
        aria-label="Tablas de productos"
    >
        <Link
            v-for="t in TABLAS_PRODUCTOS.filter((t) => visible(t.href))"
            :key="t.label"
            :href="t.href"
            class="-mb-px inline-flex items-center border-b-2 px-2.5 py-1.5 text-xs font-medium whitespace-nowrap transition-colors"
            :class="
                isCurrentUrl(t.href)
                    ? 'border-primary text-foreground'
                    : 'border-transparent text-muted-foreground hover:text-foreground'
            "
            :aria-current="isCurrentUrl(t.href) ? 'page' : undefined"
            >{{ t.label }}</Link
        >
    </nav>
</template>
