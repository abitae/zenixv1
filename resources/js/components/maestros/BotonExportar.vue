<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { Download } from '@lucide/vue';
import { Button } from '@/components/ui/button';

/**
 * Descarga el listado actual en CSV (abre en Excel). El servidor aplica los mismos filtros
 * guardados en la sesión que se ven en pantalla (ver RecordarFiltros y el trait ExportaCsv).
 */
defineProps<{ href?: string }>();
const url = () => `${window.location.pathname}?exportar=csv`;
</script>

<template>
    <Button v-if="puedeActual('exportar')" variant="outline" size="sm" as-child>
        <a
            :href="href ?? url()"
            download
            title="Descargar el listado filtrado en CSV"
        >
            <Download /> Exportar
        </a>
    </Button>
</template>
