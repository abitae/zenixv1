<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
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
import type { NavItem } from '@/types';

const props = defineProps<{
    items: NavItem[];
    /** Con etiqueta, el grupo se puede plegar durante la sesión. Arranca siempre abierto. */
    label?: string;
}>();

const { isCurrentUrl } = useCurrentUrl();
const { state } = useSidebar();

const plegado = ref(false);

const contieneActual = computed(() =>
    props.items.some((item) => isCurrentUrl(item.href)),
);

// Con el menú reducido a iconos los grupos siempre se muestran (no hay etiqueta para desplegarlos)
const abierto = computed({
    get: () => !props.label || state.value === 'collapsed' || !plegado.value,
    set: (valor: boolean) => {
        if (!props.label || state.value === 'collapsed') {
            return;
        }

        plegado.value = !valor;
    },
});
</script>

<template>
    <Collapsible v-model:open="abierto" default-open as-child>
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
                            :is-active="isCurrentUrl(item.href)"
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
