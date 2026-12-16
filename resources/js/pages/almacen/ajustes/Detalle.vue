<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import CeldaProducto from '@/components/almacen/CeldaProducto.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Ban, CheckCircle2, SlidersHorizontal, Printer } from '@lucide/vue';
import { computed, ref } from 'vue';
import AjusteController from '@/actions/App/Http/Controllers/Almacen/AjusteController';
import {
    ESTADOS_AJUSTE,
    ESTADOS_LOTE,
    MOTIVOS_AJUSTE,
} from '@/components/almacen/inventario';
import { Campo, ConfirmarAccion, Etiqueta } from '@/components/maestros';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import VistaPreviaPdf from '@/components/VistaPreviaPdf.vue';
import { cant, fecha, fechaHora, soles } from '@/lib/formato';

type Ajuste = {
    id: number;
    numero: string;
    fecha: string;
    motivo: string;
    estado: string;
    observacion: string | null;
    user_id: number | null;
    updated_at: string;
    almacen: { id: number; codigo: string; nombre: string };
    usuario: { id: number; name: string } | null;
    aprobador: { id: number; name: string } | null;
    detalles: {
        id: number;
        cantidad_sistema: string;
        cantidad_fisica: string;
        diferencia: string;
        costo_unitario: string;
        producto: {
            id: number;
            codigo: string;
            nombre: string;
            concentracion: string | null;
            laboratorio: { id: number; nombre: string } | null;
        };
        lote: {
            id: number;
            numero_lote: string;
            fecha_vencimiento: string;
            estado: string;
        };
    }[];
};

const props = defineProps<{ ajuste: Ajuste }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Almacén' },
            { title: 'Ajustes', href: AjusteController.index().url },
            { title: 'Detalle' },
        ],
    },
});

const page = usePage();
const a = computed(() => props.ajuste);
const estado = computed(
    () =>
        ESTADOS_AJUSTE[a.value.estado] ?? {
            label: a.value.estado,
            tono: 'gris' as const,
        },
);
const motivo = computed(() => MOTIVOS_AJUSTE[a.value.motivo]);
const pendiente = computed(() => a.value.estado === 'BORRADOR');
const esCreador = computed(
    () => a.value.user_id === (page.props.auth?.user?.id ?? null),
);

const dif = (d: Ajuste['detalles'][number]) => Number(d.diferencia);
const resumen = computed(() =>
    a.value.detalles.reduce(
        (r, d) => {
            const x = dif(d);
            r.entran += Math.max(0, x);
            r.salen += Math.max(0, -x);
            r.valor += x * Number(d.costo_unitario);

            return r;
        },
        { entran: 0, salen: 0, valor: 0 },
    ),
);
const esFisico = computed(() => a.value.motivo === 'INVENTARIO_FISICO');

const pdfAbierto = ref(false);

const aprobando = ref(false);
const procesando = ref(false);
const aprobar = () =>
    router.post(
        AjusteController.aprobar(a.value.id).url,
        {},
        {
            preserveScroll: true,
            onStart: () => (procesando.value = true),
            onFinish: () => {
                procesando.value = false;
                aprobando.value = false;
            },
        },
    );

const anulando = ref(false);
const formAnular = useForm({ motivo: '' });
const anular = () =>
    formAnular.submit(AjusteController.anular(a.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            anulando.value = false;
            formAnular.reset();
        },
    });
</script>

<template>
    <Head :title="`Ajuste ${a.numero}`" />
    <div class="flex flex-1 flex-col gap-3 p-3 md:p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
                <div
                    class="flex size-8 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                >
                    <SlidersHorizontal class="size-4" />
                </div>
                <div>
                    <h1
                        class="flex items-center gap-2 text-base leading-tight font-semibold tracking-tight"
                    >
                        Ajuste
                        <span class="font-mono">{{ a.numero }}</span>
                        <Etiqueta :tono="estado.tono">{{
                            estado.label
                        }}</Etiqueta>
                    </h1>
                    <p class="text-xs text-muted-foreground">
                        {{ motivo?.label ?? a.motivo }} ·
                        {{ a.almacen.nombre }}
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Button
                    v-if="puedeActual('exportar')"
                    variant="outline"
                    size="sm"
                    @click="pdfAbierto = true"
                >
                    <Printer /> Imprimir acta
                </Button>
                <template v-if="pendiente">
                    <Button
                        v-if="puedeActual('anular')"
                        variant="outline"
                        size="sm"
                        class="text-destructive hover:text-destructive"
                        @click="anulando = true"
                    >
                        <Ban /> Anular
                    </Button>
                    <Button
                        v-if="puedeActual('aprobar')"
                        size="sm"
                        :disabled="esCreador"
                        :title="
                            esCreador
                                ? 'Debe aprobarlo una persona distinta de quien lo registró'
                                : 'Aprobar y aplicar al stock'
                        "
                        @click="aprobando = true"
                    >
                        <CheckCircle2 /> Aprobar
                    </Button>
                </template>
            </div>
        </div>

        <p
            v-if="pendiente && esCreador"
            class="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300"
        >
            Registraste este ajuste: debe aprobarlo otra persona para que mueva
            el stock.
        </p>

        <section
            class="grid gap-x-6 gap-y-3 rounded-lg border bg-card p-4 text-sm shadow-xs sm:grid-cols-2 lg:grid-cols-4"
        >
            <div>
                <p class="text-xs text-muted-foreground">Fecha</p>
                <p>{{ fechaHora(a.fecha) }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Almacén</p>
                <p>{{ a.almacen.codigo }} — {{ a.almacen.nombre }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Registrado por</p>
                <p>{{ a.usuario?.name ?? '—' }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Aprobado por</p>
                <p>
                    {{ a.aprobador?.name ?? '—' }}
                    <span
                        v-if="a.aprobador"
                        class="text-xs text-muted-foreground"
                        >· {{ fechaHora(a.updated_at) }}</span
                    >
                </p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Unidades</p>
                <p class="tabular-nums">
                    <span
                        v-if="resumen.entran"
                        class="text-emerald-600 dark:text-emerald-400"
                        >+{{ cant(resumen.entran) }}</span
                    >
                    <span v-if="resumen.entran && resumen.salen"> · </span>
                    <span v-if="resumen.salen" class="text-destructive"
                        >−{{ cant(resumen.salen) }}</span
                    >
                    <span
                        v-if="!resumen.entran && !resumen.salen"
                        class="text-muted-foreground"
                        >Sin diferencias</span
                    >
                </p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Valor neto</p>
                <p
                    class="font-medium tabular-nums"
                    :class="resumen.valor < 0 ? 'text-destructive' : ''"
                >
                    {{ soles(resumen.valor) }}
                </p>
            </div>
            <div v-if="a.observacion" class="sm:col-span-2">
                <p class="text-xs text-muted-foreground">Observación</p>
                <p>{{ a.observacion }}</p>
            </div>
        </section>

        <section class="overflow-x-auto rounded-lg border bg-card shadow-xs">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                >
                    <tr>
                        <th class="px-3 py-2 text-left">Producto</th>
                        <th class="px-3 py-2 text-left">Lote</th>
                        <th class="px-3 py-2 text-left">Vence</th>
                        <th class="px-3 py-2 text-right">Sistema</th>
                        <th v-if="esFisico" class="px-3 py-2 text-right">
                            Contado
                        </th>
                        <th class="px-3 py-2 text-right">Diferencia</th>
                        <th class="px-3 py-2 text-right">Costo unit.</th>
                        <th class="px-3 py-2 text-right">Valor</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="d in a.detalles"
                        :key="d.id"
                        class="border-t hover:bg-muted/30"
                    >
                        <td class="px-3 py-2">
                            <CeldaProducto :producto="d.producto" />
                        </td>
                        <td class="px-3 py-2">
                            <span class="font-mono text-xs">{{
                                d.lote.numero_lote
                            }}</span>
                            <Etiqueta
                                v-if="d.lote.estado !== 'LIBERADO'"
                                :tono="
                                    ESTADOS_LOTE[d.lote.estado]?.tono ?? 'gris'
                                "
                                class="ml-1"
                                >{{
                                    ESTADOS_LOTE[d.lote.estado]?.label ??
                                    d.lote.estado
                                }}</Etiqueta
                            >
                        </td>
                        <td class="px-3 py-2">
                            {{ fecha(d.lote.fecha_vencimiento) }}
                        </td>
                        <td
                            class="px-3 py-2 text-right text-muted-foreground tabular-nums"
                        >
                            {{ cant(d.cantidad_sistema) }}
                        </td>
                        <td
                            v-if="esFisico"
                            class="px-3 py-2 text-right tabular-nums"
                        >
                            {{ cant(d.cantidad_fisica) }}
                        </td>
                        <td
                            class="px-3 py-2 text-right font-medium tabular-nums"
                            :class="
                                dif(d) > 0
                                    ? 'text-emerald-600 dark:text-emerald-400'
                                    : dif(d) < 0
                                      ? 'text-destructive'
                                      : 'text-muted-foreground'
                            "
                        >
                            {{ dif(d) > 0 ? '+' : '' }}{{ cant(d.diferencia) }}
                        </td>
                        <td
                            class="px-3 py-2 text-right text-muted-foreground tabular-nums"
                        >
                            {{ soles(Number(d.costo_unitario).toFixed(4)) }}
                        </td>
                        <td class="px-3 py-2 text-right tabular-nums">
                            {{ soles(dif(d) * Number(d.costo_unitario)) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>

    <VistaPreviaPdf
        v-model:abierto="pdfAbierto"
        :titulo="`Acta de ajuste ${a.numero}`"
        :url="AjusteController.pdf(a.id).url"
    />

    <ConfirmarAccion
        v-model:abierto="aprobando"
        titulo="¿Aprobar el ajuste?"
        texto-confirmar="Aprobar y aplicar"
        :procesando="procesando"
        @confirmar="aprobar"
    >
        Se aplicará al stock de {{ a.almacen.nombre }}:
        <template v-if="resumen.entran"
            >ingresan {{ cant(resumen.entran) }} unidades</template
        ><template v-if="resumen.entran && resumen.salen"> y </template
        ><template v-if="resumen.salen"
            >salen {{ cant(resumen.salen) }} unidades</template
        ><template v-if="!resumen.entran && !resumen.salen"
            >no hay diferencias que mover</template
        >
        (valor {{ soles(resumen.valor) }}). Un ajuste aprobado no se puede
        anular; se corrige con otro ajuste.
    </ConfirmarAccion>

    <ConfirmarAccion
        v-model:abierto="anulando"
        titulo="Anular ajuste"
        texto-confirmar="Anular ajuste"
        destructivo
        :procesando="formAnular.processing"
        @confirmar="anular"
    >
        El ajuste {{ a.numero }} quedará anulado sin mover el stock.
        <template #extra>
            <Campo label="Motivo" :error="formAnular.errors.motivo">
                <Input
                    v-model="formAnular.motivo"
                    maxlength="150"
                    placeholder="Opcional"
                />
            </Campo>
        </template>
    </ConfirmarAccion>
</template>
