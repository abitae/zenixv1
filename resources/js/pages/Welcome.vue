<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    Boxes,
    HandCoins,
    ShoppingCart,
    Users,
    FileText,
    ShieldCheck,
} from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { dashboard, login } from '@/routes';

const modulos = [
    {
        icono: FileText,
        titulo: 'Ventas',
        texto: 'Cotizaciones, pedidos con reserva de stock, comprobantes, notas de crédito y comisiones.',
    },
    {
        icono: HandCoins,
        titulo: 'Cobros y pagos',
        texto: 'Cuentas por cobrar y por pagar con saldos vencidos, cobros múltiples y trazabilidad.',
    },
    {
        icono: ShoppingCart,
        titulo: 'Compras',
        texto: 'Requerimientos, cuadro comparativo de ofertas, órdenes de compra y facturación.',
    },
    {
        icono: Boxes,
        titulo: 'Almacén',
        texto: 'Recepciones por lote, salida FEFO, transferencias, ajustes y kardex valorizado.',
    },
    {
        icono: Users,
        titulo: 'Terceros',
        texto: 'Clientes, proveedores y vendedores con crédito, listas de precios y metas.',
    },
    {
        icono: ShieldCheck,
        titulo: 'Accesos',
        texto: 'Permisos por pantalla y acción para cada colaborador, con series y parámetros.',
    },
];
</script>

<template>
    <Head title="Bienvenido" />

    <div class="flex min-h-screen flex-col bg-background text-foreground">
        <header class="border-b">
            <div
                class="mx-auto flex h-16 w-full max-w-6xl items-center justify-between px-6"
            >
                <div class="flex items-center gap-2">
                    <div
                        class="flex size-8 items-center justify-center rounded-md bg-primary text-primary-foreground"
                    >
                        <AppLogoIcon class="size-5 fill-current" />
                    </div>
                    <span class="text-lg font-semibold tracking-tight">
                        Zenix
                    </span>
                </div>

                <nav>
                    <Link
                        v-if="$page.props.auth.user"
                        :href="dashboard()"
                        class="inline-flex h-9 items-center rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground hover:bg-primary/90"
                    >
                        Ir al panel
                    </Link>
                    <Link
                        v-else
                        :href="login()"
                        class="inline-flex h-9 items-center rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground hover:bg-primary/90"
                    >
                        Iniciar sesión
                    </Link>
                </nav>
            </div>
        </header>

        <main class="flex-1">
            <section class="mx-auto w-full max-w-6xl px-6 py-16 lg:py-24">
                <p class="text-sm font-medium text-muted-foreground">
                    Gestión comercial y de inventarios
                </p>
                <h1
                    class="mt-3 max-w-3xl text-3xl font-semibold tracking-tight sm:text-4xl lg:text-5xl"
                >
                    Ventas, compras y almacén en un solo sistema
                </h1>
                <p class="mt-4 max-w-2xl text-base text-muted-foreground">
                    Desde la cotización al cliente hasta el cobro, con stock por
                    lote y vencimiento, kardex valorizado y permisos por
                    colaborador.
                </p>
                <div class="mt-8">
                    <Link
                        :href="$page.props.auth.user ? dashboard() : login()"
                        class="inline-flex h-10 items-center rounded-md bg-primary px-6 text-sm font-medium text-primary-foreground hover:bg-primary/90"
                    >
                        {{
                            $page.props.auth.user
                                ? 'Ir al panel'
                                : 'Ingresar al sistema'
                        }}
                    </Link>
                </div>
            </section>

            <section class="border-t bg-muted/40">
                <div
                    class="mx-auto grid w-full max-w-6xl gap-4 px-6 py-12 sm:grid-cols-2 lg:grid-cols-3"
                >
                    <div
                        v-for="m in modulos"
                        :key="m.titulo"
                        class="rounded-lg border bg-card p-5 text-card-foreground"
                    >
                        <component
                            :is="m.icono"
                            class="size-5 text-muted-foreground"
                        />
                        <h2 class="mt-3 font-medium">{{ m.titulo }}</h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ m.texto }}
                        </p>
                    </div>
                </div>
            </section>
        </main>

        <footer class="border-t">
            <div
                class="mx-auto w-full max-w-6xl px-6 py-6 text-sm text-muted-foreground"
            >
                © {{ new Date().getFullYear() }} Zenix
            </div>
        </footer>
    </div>
</template>
