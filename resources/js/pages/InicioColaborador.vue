<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, LayoutGrid } from '@lucide/vue';
import { PaginaMaestro } from '@/components/maestros';
defineProps<{ accesos: { titulo: string; url: string }[] }>();
</script>
<template>
    <PaginaMaestro
        titulo="Mi espacio"
        descripcion="Accesos asignados a tu cuenta"
        :icono="LayoutGrid"
    >
        <div
            v-if="accesos.length"
            class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
        >
            <Link
                v-for="a in accesos"
                :key="a.url"
                :href="a.url"
                class="flex items-center justify-between rounded-lg border bg-card p-4 text-sm font-medium shadow-xs hover:bg-accent focus-visible:ring-2"
            >
                <div>
                    <p class="mb-1 text-xs text-muted-foreground uppercase">
                        {{ a.url.split('/')[1] }}
                    </p>
                    {{ a.titulo }}
                </div>
                <ArrowRight class="size-4"
            /></Link>
        </div>
        <div v-else class="rounded-lg border bg-card p-8 text-center text-sm">
            <h2 class="font-semibold">
                Tu cuenta aún no tiene permisos operativos
            </h2>
            <p class="mt-2 text-muted-foreground">
                Solicita al administrador las pantallas y acciones que necesitas
                para trabajar.
            </p>
        </div>
    </PaginaMaestro>
</template>
