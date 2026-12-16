<script setup lang="ts">
import { Lock, Plus, Sparkles, Trash2 } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import RequerimientoController from '@/actions/App/Http/Controllers/Compras/RequerimientoController';
import CampoSelect from '@/components/maestros/CampoSelect.vue';
import type { FormRequerimiento, ProveedorCatalogo } from './requerimientos';

const props = defineProps<{
    form: FormRequerimiento;
    proveedores: ProveedorCatalogo[];
}>();

const porId = computed(() => new Map(props.proveedores.map((p) => [p.id, p])));
const invitados = computed(() =>
    props.form.proveedores.map((p) => p.proveedor_id),
);
const seleccion = ref<number | null>(null);

const opciones = computed(() =>
    props.proveedores
        .filter((p) => !invitados.value.includes(p.id))
        .map((p) => ({
            value: p.id,
            label: `${p.razon_social} — ${p.numero_documento}`,
        })),
);

const invitar = (id: number | null) => {
    const proveedor = id ? porId.value.get(id) : undefined;
    if (!proveedor || invitados.value.includes(proveedor.id)) {
        return;
    }
    props.form.proveedores.push({
        proveedor_id: proveedor.id,
        proveedor_contacto_id:
            (
                proveedor.contactos.find((c) => c.principal) ??
                proveedor.contactos[0]
            )?.id ?? null,
    });
};

watch(seleccion, (id) => {
    if (id) {
        invitar(id);
        seleccion.value = null;
    }
});

/* Sugerencias: proveedores que ya venden los productos del requerimiento */
const sugeridos = ref<
    { id: number; razon_social: string; coincidencias: number }[]
>([]);
const cargarSugeridos = useDebounceFn(async () => {
    const productos = props.form.items.map((i) => i.producto_id);
    if (!productos.length) {
        sugeridos.value = [];

        return;
    }
    const url = RequerimientoController.proveedoresSugeridos.url({
        query: { productos },
    });
    const respuesta = await fetch(url, {
        headers: { Accept: 'application/json' },
    });
    sugeridos.value = respuesta.ok ? await respuesta.json() : [];
}, 400);

watch(
    () => props.form.items.map((i) => i.producto_id).join(','),
    () => void cargarSugeridos(),
    { immediate: true },
);

const pendientesSugeridos = computed(() =>
    sugeridos.value.filter((s) => !invitados.value.includes(s.id)),
);
const totalItems = computed(() => props.form.items.length);

const contactos = (id: number) =>
    (porId.value.get(id)?.contactos ?? []).map((c) => ({
        value: c.id,
        label: c.email ? `${c.nombre} · ${c.email}` : c.nombre,
    }));

const errores = computed(
    () => props.form.errors as Record<string, string | undefined>,
);
</script>

<template>
    <section class="rounded-lg border bg-card shadow-xs">
        <header class="border-b px-4 py-2.5">
            <h2 class="text-sm font-semibold">Proveedores invitados</h2>
            <p class="text-xs text-muted-foreground">
                Recibirán la solicitud; también puedes registrar cotizaciones de
                proveedores no invitados.
            </p>
        </header>
        <div class="grid gap-3 p-4">
            <CampoSelect
                v-model="seleccion"
                :opciones="opciones"
                vacio="+ Invitar proveedor…"
            />

            <div v-if="pendientesSugeridos.length" class="grid gap-1.5">
                <p
                    class="flex items-center gap-1 text-[11px] font-medium text-muted-foreground"
                >
                    <Sparkles class="size-3" /> Sugeridos: ya venden productos
                    de este requerimiento
                </p>
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="s in pendientesSugeridos"
                        :key="s.id"
                        type="button"
                        class="inline-flex items-center gap-1 rounded-full border bg-background px-2 py-0.5 text-xs hover:border-primary hover:text-primary"
                        @click="invitar(s.id)"
                    >
                        <Plus class="size-3" />
                        {{ s.razon_social }}
                        <span
                            class="text-[10px] text-muted-foreground tabular-nums"
                            >{{ s.coincidencias }}/{{ totalItems }}</span
                        >
                    </button>
                </div>
            </div>

            <p v-if="form.errors.proveedores" class="text-xs text-destructive">
                {{ form.errors.proveedores }}
            </p>

            <ul
                v-if="form.proveedores.length"
                class="divide-y rounded-md border"
            >
                <li
                    v-for="(inv, i) in form.proveedores"
                    :key="inv.proveedor_id"
                    class="grid gap-1.5 px-3 py-2"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p
                                class="flex items-center gap-1.5 truncate text-sm font-medium"
                            >
                                {{
                                    porId.get(inv.proveedor_id)?.razon_social ??
                                    'Proveedor'
                                }}
                                <Lock
                                    v-if="inv.cotizo"
                                    class="size-3 shrink-0 text-muted-foreground"
                                />
                            </p>
                            <p
                                class="font-mono text-[11px] text-muted-foreground"
                            >
                                {{
                                    porId.get(inv.proveedor_id)
                                        ?.numero_documento
                                }}
                            </p>
                        </div>
                        <button
                            type="button"
                            class="inline-flex size-7 shrink-0 items-center justify-center rounded-md text-muted-foreground hover:bg-destructive/10 hover:text-destructive disabled:pointer-events-none disabled:opacity-30"
                            :disabled="inv.cotizo"
                            :title="
                                inv.cotizo ? 'Ya envió su cotización' : 'Quitar'
                            "
                            aria-label="Quitar proveedor"
                            @click="form.proveedores.splice(i, 1)"
                        >
                            <Trash2 class="size-3.5" />
                        </button>
                    </div>
                    <CampoSelect
                        v-if="contactos(inv.proveedor_id).length"
                        v-model="inv.proveedor_contacto_id"
                        :opciones="contactos(inv.proveedor_id)"
                        vacio="— Sin contacto —"
                        class="[&_select]:h-7 [&_select]:text-xs"
                    />
                    <p
                        v-if="errores[`proveedores.${i}.proveedor_id`]"
                        class="text-xs text-destructive"
                    >
                        {{ errores[`proveedores.${i}.proveedor_id`] }}
                    </p>
                </li>
            </ul>
            <p
                v-else
                class="rounded-md border border-dashed px-3 py-6 text-center text-xs text-muted-foreground"
            >
                Aún no hay proveedores invitados.
            </p>
        </div>
    </section>
</template>
