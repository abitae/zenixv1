<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarSeparator,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

const props = defineProps<{
    items: NavItem[];
    /** Con etiqueta, el grupo arranca plegado y solo se despliega si la página actual es de uno de sus menús. */
    label?: string;
}>();

const { currentUrl } = useCurrentUrl();
const { state } = useSidebar();

const ruta = (href: NavItem['href']) =>
    new URL(toUrl(href), 'http://localhost').pathname.replace(/\/$/, '') || '/';

/** El menú corresponde a la página actual o a una de sus subpáginas (detalle, edición…). */
const coincide = (href: NavItem['href']) => {
    const r = ruta(href);

    return currentUrl.value === r || currentUrl.value.startsWith(`${r}/`);
};

/** Ruta más específica del menú que coincide con la página actual (la propia o una de `activoEn`), o null. */
const coincidencia = (item: NavItem): string | null =>
    [item.href, ...(item.activoEn ?? [])]
        .filter(coincide)
        .map(ruta)
        .sort((a, b) => b.length - a.length)[0] ?? null;

/** Menú activo: el de ruta más específica que coincide (Productos /almacen/productos no compite con otras rutas). */
const activo = computed(
    () =>
        props.items
            .map((item) => ({ item, r: coincidencia(item) }))
            .filter((x) => x.r !== null)
            .sort((a, b) => b.r!.length - a.r!.length)[0]?.item ?? null,
);
const contieneActual = computed(() => activo.value !== null);

// Lo que el usuario despliega o pliega a mano vale hasta la siguiente navegación
const manual = ref<boolean | null>(null);
watch(currentUrl, () => (manual.value = null));

// Con el menú reducido a iconos los grupos siempre se muestran (no hay etiqueta para desplegarlos)
const abierto = computed({
    get: () =>
        !props.label ||
        state.value === 'collapsed' ||
        (manual.value ?? contieneActual.value),
    set: (valor: boolean) => {
        if (!props.label || state.value === 'collapsed') {
            return;
        }

        manual.value = valor;
    },
});
</script>

<template>
    <Collapsible v-model:open="abierto" as-child>
        <SidebarGroup class="px-2 py-0 group-data-[collapsible=icon]:px-1">
            <SidebarSeparator
                v-if="label"
                class="mx-auto my-1 hidden h-px w-4 group-data-[collapsible=icon]:block"
            />
            <SidebarGroupLabel
                v-if="label"
                as-child
                class="group/etiqueta cursor-pointer hover:bg-sidebar-accent hover:text-sidebar-accent-foreground"
            >
                <CollapsibleTrigger>
                    <span class="flex-1 text-left">{{ label }}</span>
                    <span
                        v-if="!abierto && contieneActual"
                        class="mr-1.5 size-1.5 rounded-full bg-primary"
                        aria-hidden="true"
                    />
                    <ChevronRight
                        class="transition-transform duration-200 group-data-[state=open]/etiqueta:rotate-90"
                    />
                </CollapsibleTrigger>
            </SidebarGroupLabel>
            <CollapsibleContent
                class="overflow-hidden data-[state=closed]:animate-collapsible-up data-[state=open]:animate-collapsible-down"
            >
                <SidebarMenu>
                    <SidebarMenuItem v-for="item in items" :key="item.title">
                        <SidebarMenuButton
                            as-child
                            size="sm"
                            :is-active="activo === item"
                            :tooltip="item.title"
                        >
                            <Link :href="item.href">
                                <component :is="item.icon" />
                                <span>{{ item.title }}</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge
                            v-if="item.badge"
                            class="bg-destructive/10 text-destructive"
                            :title="item.badgeTitulo"
                        >
                            {{ item.badge > 99 ? '99+' : item.badge }}
                        </SidebarMenuBadge>
                    </SidebarMenuItem>
                </SidebarMenu>
            </CollapsibleContent>
        </SidebarGroup>
    </Collapsible>
</template>
