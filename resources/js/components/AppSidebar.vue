<script setup lang="ts">
import { visible } from '@/lib/permisos';
import { Link, usePage } from '@inertiajs/vue3';
import {
    TableProperties,
    ArrowRightLeft,
    SlidersHorizontal,
    BadgePercent,
    CalendarClock,
    ClipboardList,
    Building2,
    Coins,
    FileMinus,
    FileText,
    HandCoins,
    CreditCard,
    FileSpreadsheet,
    Hash,
    History,
    LayoutGrid,
    Package,
    PackageCheck,
    Receipt,
    ShoppingCart,
    Truck,
    Users,
    Wallet,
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
    SidebarRail,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import almacen from '@/routes/almacen';
import compras from '@/routes/compras';
import configuracion from '@/routes/configuracion';
import terceros from '@/routes/terceros';
import ventas from '@/routes/ventas';
import { computed } from 'vue';
import type { NavItem } from '@/types';

const page = usePage();
const pendientes = computed(() => page.props.pendientes);

const grupos = computed<{ label?: string; items: NavItem[] }[]>(() => [
    {
        items: [{ title: 'Dashboard', href: dashboard(), icon: LayoutGrid }],
    },
    {
        label: 'Ventas',
        items: [
            {
                title: 'Cotizaciones',
                href: ventas.cotizaciones.index(),
                icon: FileText,
            },
            {
                title: 'Pedidos',
                href: ventas.pedidos.index(),
                icon: ShoppingCart,
                badge: pendientes.value?.pedidos_por_facturar,
                badgeTitulo: 'Pedidos aprobados por facturar',
            },
            {
                title: 'Comprobantes de venta',
                href: ventas.comprobantes.index(),
                icon: Receipt,
            },
            {
                title: 'Notas de crédito',
                href: ventas.notas_credito.index(),
                icon: FileMinus,
            },
            {
                title: 'Cuentas por cobrar',
                href: ventas.cuentas_cobrar.index(),
                icon: HandCoins,
                badge: pendientes.value?.cobros_vencidos,
                badgeTitulo: 'Comprobantes vencidos por cobrar',
            },
            {
                title: 'Comisiones',
                href: ventas.comisiones.index(),
                icon: BadgePercent,
                activoEn: [ventas.reglas_comision.index()],
            },
        ],
    },
    {
        label: 'Compras',
        items: [
            {
                title: 'Requerimientos',
                href: compras.requerimientos.index(),
                icon: ClipboardList,
            },
            {
                title: 'Cotizaciones',
                href: compras.cotizaciones.index(),
                icon: FileSpreadsheet,
            },
            {
                title: 'Órdenes de compra',
                href: compras.ordenes_compra.index(),
                icon: ShoppingCart,
                badge: pendientes.value?.ordenes_entrega_vencida,
                badgeTitulo: 'Órdenes con la fecha de entrega vencida',
            },
            {
                title: 'Comprobantes de compra',
                href: compras.comprobantes.index(),
                icon: Receipt,
            },
            {
                title: 'Cuentas por pagar',
                href: compras.cuentas_pagar.index(),
                icon: Wallet,
                badge: pendientes.value?.cuentas_vencidas,
                badgeTitulo: 'Comprobantes vencidos por pagar',
            },
        ],
    },
    {
        label: 'Almacén',
        items: [
            {
                title: 'Productos',
                href: almacen.productos.index(),
                icon: Package,
                badge: pendientes.value?.bajo_minimo,
                badgeTitulo: 'Productos bajo el stock mínimo en algún almacén',
            },
            {
                title: 'Recepciones',
                href: almacen.recepciones.index(),
                icon: PackageCheck,
            },
            { title: 'Kardex', href: almacen.kardex.index(), icon: History },
            {
                title: 'Lotes y vencimientos',
                href: almacen.lotes.index(),
                icon: CalendarClock,
                badge: pendientes.value?.lotes_vencidos,
                badgeTitulo: 'Lotes vencidos que todavía tienen stock',
            },
            {
                title: 'Transferencias',
                href: almacen.transferencias.index(),
                icon: ArrowRightLeft,
                badge: pendientes.value?.transferencias_en_transito,
                badgeTitulo: 'Transferencias en tránsito por recibir',
            },
            {
                title: 'Ajustes',
                href: almacen.ajustes.index(),
                icon: SlidersHorizontal,
                badge: pendientes.value?.ajustes_por_aprobar,
                badgeTitulo: 'Ajustes de inventario por aprobar',
            },
            {
                title: 'Tablas de productos',
                href: almacen.categorias.index(),
                icon: TableProperties,
                activoEn: [
                    almacen.laboratorios.index(),
                    almacen.formas_farmaceuticas.index(),
                    almacen.unidades_medida.index(),
                    almacen.listas_precio.index(),
                ],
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
                title: 'Usuarios y permisos',
                href: configuracion.accesos.index(),
                icon: Users,
            },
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
]);
const gruposVisibles = computed(() =>
    grupos.value
        .map((grupo) => ({
            ...grupo,
            items: grupo.items.flatMap((item) => {
                const href = [item.href, ...(item.activoEn ?? [])].find(
                    visible,
                );
                return href ? [{ ...item, href }] : [];
            }),
        }))
        .filter((g) => g.items.length),
);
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
                v-for="(grupo, i) in gruposVisibles"
                :key="i"
                :label="grupo.label"
                :items="grupo.items"
            />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
        <SidebarRail />
    </Sidebar>
    <slot />
</template>
