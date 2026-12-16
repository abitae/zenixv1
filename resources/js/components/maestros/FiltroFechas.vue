<script setup lang="ts">
import { CalendarRange, ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';

/** Rango de fechas de un listado con atajos de periodo. Vacío = sin límite. */
const desde = defineModel<string>('desde', { required: true });
const hasta = defineModel<string>('hasta', { required: true });

const iso = (d: Date) =>
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const haceDias = (n: number) => {
    const d = new Date();
    d.setDate(d.getDate() - n);

    return iso(d);
};

const presets = computed(() => {
    const hoy = new Date();
    const inicioMes = new Date(hoy.getFullYear(), hoy.getMonth(), 1);
    const inicioMesAnterior = new Date(
        hoy.getFullYear(),
        hoy.getMonth() - 1,
        1,
    );
    const finMesAnterior = new Date(hoy.getFullYear(), hoy.getMonth(), 0);

    return [
        { label: 'Hoy', desde: iso(hoy), hasta: iso(hoy) },
        { label: 'Últimos 7 días', desde: haceDias(7), hasta: iso(hoy) },
        { label: 'Últimos 30 días', desde: haceDias(30), hasta: iso(hoy) },
        { label: 'Este mes', desde: iso(inicioMes), hasta: iso(hoy) },
        {
            label: 'Mes anterior',
            desde: iso(inicioMesAnterior),
            hasta: iso(finMesAnterior),
        },
        { label: 'Todo el historial', desde: '', hasta: '' },
    ];
});

const actual = computed(
    () =>
        presets.value.find(
            (p) => p.desde === desde.value && p.hasta === hasta.value,
        )?.label ?? 'Personalizado',
);

const aplicar = (p: { desde: string; hasta: string }) => {
    desde.value = p.desde;
    hasta.value = p.hasta;
};
</script>

<template>
    <div class="flex items-center gap-1 text-xs text-muted-foreground">
        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <button
                    type="button"
                    class="inline-flex h-8 items-center gap-1.5 rounded-md border border-input bg-background px-2 text-xs font-medium whitespace-nowrap text-foreground shadow-xs hover:bg-accent"
                    aria-label="Periodo"
                >
                    <CalendarRange class="size-3.5 text-muted-foreground" />
                    {{ actual }}
                    <ChevronDown class="size-3 text-muted-foreground" />
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" class="w-44">
                <DropdownMenuItem
                    v-for="p in presets"
                    :key="p.label"
                    class="text-xs"
                    @select="aplicar(p)"
                >
                    {{ p.label }}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
        <Input
            v-model="desde"
            type="date"
            class="w-36 bg-background"
            aria-label="Desde"
        />
        <span>—</span>
        <Input
            v-model="hasta"
            type="date"
            class="w-36 bg-background"
            aria-label="Hasta"
        />
    </div>
</template>
