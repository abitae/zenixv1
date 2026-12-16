<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    BadgePercent,
    ClipboardList,
    Building2,
    Coins,
    CreditCard,
    FlaskConical,
    FolderTree,
    Hash,
    LayoutGrid,
    Package,
    Pill,
    Ruler,
    Tags,
    Truck,
    Users,
    Warehouse,
} from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import compras from '@/routes/compras';
import configuracion from '@/routes/configuracion';
import productos from '@/routes/productos';
import terceros from '@/routes/terceros';
import type { NavItem } from '@/types';

const grupos: { label?: string; items: NavItem[] }[] = [
    {
        items: [{ title: 'Dashboard', href: dashboard(), icon: LayoutGrid }],
    },
    {
        label: 'Compras',
        items: [
            {
                title: 'Requerimientos y cotizaciones',
                href: compras.requerimientos.index(),
                icon: ClipboardList,
            },
        ],
    },
    {
        label: 'Productos',
        items: [
            { title: 'Catálogo', href: productos.index(), icon: Package },
            {
                title: 'Categorías',
                href: productos.categorias.index(),
                icon: FolderTree,
            },
            {
                title: 'Laboratorios',
                href: productos.laboratorios.index(),
                icon: FlaskConical,
            },
            {
                title: 'Formas farmacéuticas',
                href: productos.formas_farmaceuticas.index(),
                icon: Pill,
            },
            {
                title: 'Unidades de medida',
                href: productos.unidades_medida.index(),
                icon: Ruler,
            },
            {
                title: 'Listas de precio',
                href: productos.listas_precio.index(),
                icon: Tags,
            },
        ],
    },
    {
        label: 'Terceros',
        items: [
            { title: 'Clientes', href: terceros.clientes.index(), icon: Users },
            {
                title: 'Proveedores',
                href: terceros.proveedores.index(),
                icon: Truck,
            },
            {
                title: 'Vendedores',
                href: terceros.vendedores.index(),
                icon: BadgePercent,
            },
        ],
    },
    {
        label: 'Configuración',
        items: [
            {
                title: 'Empresa',
                href: configuracion.empresa.edit(),
                icon: Building2,
            },
            {
                title: 'Sucursales',
                href: configuracion.sucursales.index(),
                icon: Warehouse,
            },
            { title: 'Series', href: configuracion.series.index(), icon: Hash },
            {
                title: 'Monedas',
                href: configuracion.monedas.index(),
                icon: Coins,
            },
            {
                title: 'Métodos de pago',
                href: configuracion.metodos_pago.index(),
                icon: CreditCard,
            },
        ],
    },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent class="gap-1">
            <NavMain
                v-for="(grupo, i) in grupos"
                :key="i"
                :label="grupo.label"
                :items="grupo.items"
            />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
