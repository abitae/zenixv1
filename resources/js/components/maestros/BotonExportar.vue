<script setup lang="ts">
import { Download } from '@lucide/vue';
import { Button } from '@/components/ui/button';

/**
 * Descarga el listado actual en CSV (abre en Excel). El servidor aplica los mismos filtros
 * guardados en la sesión que se ven en pantalla (ver RecordarFiltros y el trait ExportaCsv).
 */
const url = () => `${window.location.pathname}?exportar=csv`;
</script>

<template>
    <Button variant="outline" size="sm" as-child>
        <a :href="url()" download title="Descargar el listado filtrado en CSV">
            <Download /> Exportar
        </a>
    </Button>
</template>
