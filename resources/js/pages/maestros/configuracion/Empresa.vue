<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { useTecladoDocumento } from '@/composables/useTecladoDocumento';
import { useCambiosSinGuardar } from '@/composables/useCambiosSinGuardar';
import { ConfirmarAccion } from '@/components/maestros';
import { Head, useForm } from '@inertiajs/vue3';
import { Building2, Save } from '@lucide/vue';
import EmpresaController from '@/actions/App/Http/Controllers/Maestros/EmpresaController';
import EmpresaFiscal from '@/components/empresa/EmpresaFiscal.vue';
import EmpresaIdentidad from '@/components/empresa/EmpresaIdentidad.vue';
import EmpresaParametros from '@/components/empresa/EmpresaParametros.vue';
import type { Cuenta, DatosEmpresa } from '@/components/empresa/tipos';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

type Empresa = Partial<{
    [K in keyof DatosEmpresa]: DatosEmpresa[K] | null;
}> & {
    cuentas_bancarias?: Cuenta[] | null;
    logo_url: string | null;
    logo_ticket_url: string | null;
    isotipo_url: string | null;
};

const props = defineProps<{
    empresa: Empresa;
    monedas: { id: number; codigo: string; nombre: string; es_base: boolean }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Configuración' },
            { title: 'Empresa', href: EmpresaController.edit().url },
        ],
    },
});

const e = props.empresa;
const form = useForm<DatosEmpresa>({
    ruc: e.ruc ?? '',
    razon_social: e.razon_social ?? '',
    nombre_comercial: e.nombre_comercial ?? '',
    direccion_fiscal: e.direccion_fiscal ?? '',
    ubigeo: e.ubigeo ?? '',
    departamento: e.departamento ?? '',
    provincia: e.provincia ?? '',
    distrito: e.distrito ?? '',
    telefono: e.telefono ?? '',
    celular: e.celular ?? '',
    email: e.email ?? '',
    web: e.web ?? '',
    color_primario: e.color_primario ?? '#0E7490',
    representante_legal: e.representante_legal ?? '',
    dni_representante: e.dni_representante ?? '',
    autorizacion_digemid: e.autorizacion_digemid ?? '',
    director_tecnico: e.director_tecnico ?? '',
    colegiatura_director: e.colegiatura_director ?? '',
    moneda_id: props.monedas.find((m) => m.es_base)?.id ?? null,
    igv_porcentaje: e.igv_porcentaje ?? 18,
    metodo_costeo: e.metodo_costeo ?? 'PROMEDIO_PONDERADO',
    dias_alerta_vencimiento: e.dias_alerta_vencimiento ?? 90,
    decimales_precio: e.decimales_precio ?? 2,
    permitir_stock_negativo: e.permitir_stock_negativo ?? false,
    permitir_vender_bajo_costo: e.permitir_vender_bajo_costo ?? false,
    pie_comprobante: e.pie_comprobante ?? '',
    cuentas_bancarias: (e.cuentas_bancarias ?? []).map((c) => ({
        ...c,
        cci: c.cci ?? '',
    })),
    zona_horaria: e.zona_horaria ?? 'America/Lima',
    logo: null,
    logo_ticket: null,
    isotipo: null,
    quitar: [],
});

const tecla = useTecladoDocumento(() => form.errors);
const salida = useCambiosSinGuardar(() => form.isDirty && !form.processing);
const guardar = () => {
    if (!puedeActual('editar') || form.processing) return;
    if (
        !window.confirm(
            '¿Guardar los cambios de empresa y sus parámetros de operación?',
        )
    )
        return;
    form.transform((d) => ({ ...d, reemplazar_cuentas: true })).submit(
        EmpresaController.update(),
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.logo = form.logo_ticket = form.isotipo = null;
                form.quitar = [];
                form.defaults();
            },
        },
    );
};
</script>

<template>
    <Head title="Empresa" />
    <form
        ref="documento"
        @keydown.capture="tecla"
        class="compacto flex flex-1 flex-col gap-3 p-3 md:p-4"
        novalidate
        @submit.prevent="guardar"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
                <div
                    class="flex size-8 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                >
                    <Building2 class="size-4" />
                </div>
                <div>
                    <h1
                        class="text-base leading-tight font-semibold tracking-tight"
                    >
                        Datos de la empresa
                    </h1>
                    <p class="text-xs text-muted-foreground">
                        Información fiscal, identidad visual y parámetros
                        generales del sistema
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <span
                    v-if="form.isDirty"
                    class="text-xs text-amber-600 dark:text-amber-400"
                    >Cambios sin guardar</span
                >
                <Button
                    v-if="puedeActual('editar')"
                    type="submit"
                    size="sm"
                    :disabled="form.processing"
                >
                    <Spinner v-if="form.processing" />
                    <Save v-else />
                    Guardar cambios
                </Button>
            </div>
        </div>

        <div
            v-if="Object.keys(form.errors).length"
            role="alert"
            data-resumen-error
            tabindex="-1"
            class="text-sm text-destructive"
        >
            {{ Object.values(form.errors).join(' ') }}
        </div>
        <fieldset
            :disabled="!puedeActual('editar')"
            class="grid min-w-0 items-start gap-3 xl:grid-cols-[1fr_320px]"
        >
            <div class="grid content-start gap-3">
                <EmpresaFiscal :form="form" />
                <EmpresaParametros :form="form" :monedas="monedas" />
            </div>
            <aside class="grid content-start gap-3 xl:sticky xl:top-3">
                <EmpresaIdentidad
                    :form="form"
                    :urls="{
                        logo: empresa.logo_url,
                        logo_ticket: empresa.logo_ticket_url,
                        isotipo: empresa.isotipo_url,
                    }"
                />
            </aside>
        </fieldset>
    </form>
    <ConfirmarAccion
        v-model:abierto="salida.abierto.value"
        titulo="¿Salir sin guardar?"
        texto-confirmar="Descartar"
        destructivo
        @confirmar="salida.salir"
        >Se perderán los cambios de empresa.</ConfirmarAccion
    >
</template>
