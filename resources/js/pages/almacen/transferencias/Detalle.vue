<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import CeldaProducto from '@/components/almacen/CeldaProducto.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowRight,
    ArrowRightLeft,
    Ban,
    PackageCheck,
    Pencil,
    Printer,
    Send,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import TransferenciaController from '@/actions/App/Http/Controllers/Almacen/TransferenciaController';
import {
    ESTADOS_LOTE,
    ESTADOS_TRANSFERENCIA,
} from '@/components/almacen/inventario';
import {
    Campo,
    ConfirmarAccion,
    DialogoFormulario,
    Etiqueta,
} from '@/components/maestros';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import VistaPreviaPdf from '@/components/VistaPreviaPdf.vue';
import { cant, fecha, fechaHora } from '@/lib/formato';

type Almacen = { id: number; codigo: string; nombre: string };
type Transferencia = {
    id: number;
    numero: string;
    fecha: string;
    estado: string;
    observacion: string | null;
    recibido_at: string | null;
    almacen_origen: Almacen;
    almacen_destino: Almacen;
    usuario: { id: number; name: string } | null;
    receptor: { id: number; name: string } | null;
    detalles: {
        id: number;
        cantidad: string;
        cantidad_recibida: string | null;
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

const props = defineProps<{ transferencia: Transferencia }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Almacén' },
            {
                title: 'Transferencias',
                href: TransferenciaController.index().url,
            },
            { title: 'Detalle' },
        ],
    },
});

const t = computed(() => props.transferencia);
const estado = computed(
    () =>
        ESTADOS_TRANSFERENCIA[t.value.estado] ?? {
            label: t.value.estado,
            tono: 'gris' as const,
        },
);
const enviado = computed(() =>
    t.value.detalles.reduce((s, d) => s + Number(d.cantidad), 0),
);
const recibido = computed(() =>
    t.value.detalles.reduce((s, d) => s + Number(d.cantidad_recibida ?? 0), 0),
);
const faltante = (d: Transferencia['detalles'][number]) =>
    t.value.estado === 'RECIBIDA'
        ? Number(d.cantidad) - Number(d.cantidad_recibida ?? 0)
        : 0;

const pdfAbierto = ref(false);

/* Despachar */
const despachando = ref(false);
const procesando = ref(false);
const despachar = () =>
    router.post(
        TransferenciaController.despachar(t.value.id).url,
        {},
        {
            preserveScroll: true,
            onStart: () => (procesando.value = true),
            onFinish: () => {
                procesando.value = false;
                despachando.value = false;
            },
        },
    );

/* Recibir: por defecto llegó todo lo enviado */
const recibiendo = ref(false);
const formRecibir = useForm({
    recibido: {} as Record<number, number | string>,
    observacion: '',
});
const abrirRecibir = () => {
    formRecibir.recibido = Object.fromEntries(
        t.value.detalles.map((d) => [d.id, Number(d.cantidad)]),
    );
    formRecibir.observacion = '';
    formRecibir.clearErrors();
    recibiendo.value = true;
};
const faltanteRecibir = computed(() =>
    t.value.detalles.reduce(
        (s, d) =>
            s +
            Math.max(
                0,
                Number(d.cantidad) - Number(formRecibir.recibido[d.id] || 0),
            ),
        0,
    ),
);
const errorRecibir = (id: number) =>
    (formRecibir.errors as Record<string, string | undefined>)[
        `recibido.${id}`
    ];
const recibir = () =>
    formRecibir.submit(TransferenciaController.recibir(t.value.id), {
        preserveScroll: true,
        onSuccess: () => (recibiendo.value = false),
    });

/* Anular */
const anulando = ref(false);
const formAnular = useForm({ motivo: '' });
const anular = () =>
    formAnular.submit(TransferenciaController.anular(t.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            anulando.value = false;
            formAnular.reset();
        },
    });
</script>

<template>
    <Head :title="`Transferencia ${t.numero}`" />
    <div class="flex flex-1 flex-col gap-3 p-3 md:p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
                <div
                    class="flex size-8 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                >
                    <ArrowRightLeft class="size-4" />
                </div>
                <div>
                    <h1
                        class="flex items-center gap-2 text-base leading-tight font-semibold tracking-tight"
                    >
                        Transferencia
                        <span class="font-mono">{{ t.numero }}</span>
                        <Etiqueta :tono="estado.tono">{{
                            estado.label
                        }}</Etiqueta>
                    </h1>
                    <p
                        class="flex items-center gap-1 text-xs text-muted-foreground"
                    >
                        {{ t.almacen_origen.nombre }}
                        <ArrowRight class="size-3" />
                        {{ t.almacen_destino.nombre }}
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
                    <Printer /> Imprimir guía
                </Button>
                <Button
                    v-if="
                        puedeActual('anular') &&
                        (t.estado === 'BORRADOR' || t.estado === 'EN_TRANSITO')
                    "
                    variant="outline"
                    size="sm"
                    class="text-destructive hover:text-destructive"
                    @click="anulando = true"
                >
                    <Ban /> Anular
                </Button>
                <template v-if="t.estado === 'BORRADOR'">
                    <Button
                        v-if="puedeActual('editar')"
                        variant="outline"
                        size="sm"
                        as-child
                    >
                        <Link :href="TransferenciaController.edit(t.id)">
                            <Pencil /> Editar
                        </Link>
                    </Button>
                    <Button
                        v-if="puedeActual('despachar')"
                        size="sm"
                        @click="despachando = true"
                    >
                        <Send /> Despachar
                    </Button>
                </template>
                <Button
                    v-if="puedeActual('recibir') && t.estado === 'EN_TRANSITO'"
                    size="sm"
                    @click="abrirRecibir"
                >
                    <PackageCheck /> Recibir en destino
                </Button>
            </div>
        </div>

        <section
            class="grid gap-x-6 gap-y-3 rounded-lg border bg-card p-4 text-sm shadow-xs sm:grid-cols-2 lg:grid-cols-4"
        >
            <div>
                <p class="text-xs text-muted-foreground">
                    {{
                        t.estado === 'BORRADOR'
                            ? 'Registrada'
                            : 'Fecha de despacho'
                    }}
                </p>
                <p>{{ fechaHora(t.fecha) }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Origen</p>
                <p>
                    {{ t.almacen_origen.codigo }} —
                    {{ t.almacen_origen.nombre }}
                </p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Destino</p>
                <p>
                    {{ t.almacen_destino.codigo }} —
                    {{ t.almacen_destino.nombre }}
                </p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Registrada por</p>
                <p>{{ t.usuario?.name ?? '—' }}</p>
            </div>
            <div v-if="t.estado === 'RECIBIDA'">
                <p class="text-xs text-muted-foreground">Recibida</p>
                <p>
                    {{ t.recibido_at ? fechaHora(t.recibido_at) : '—' }}
                    <span class="text-muted-foreground"
                        >· {{ t.receptor?.name }}</span
                    >
                </p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Unidades</p>
                <p class="tabular-nums">
                    {{ cant(enviado) }}
                    <template v-if="t.estado === 'RECIBIDA'">
                        enviadas · {{ cant(recibido) }} recibidas
                    </template>
                </p>
            </div>
            <div v-if="t.observacion" class="sm:col-span-2">
                <p class="text-xs text-muted-foreground">Observación</p>
                <p>{{ t.observacion }}</p>
            </div>
        </section>

        <p
            v-if="t.estado === 'RECIBIDA' && enviado - recibido > 0.0005"
            class="flex items-center gap-1.5 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300"
        >
            <AlertTriangle class="size-4" />
            Faltaron {{ cant(enviado - recibido) }} unidades: salieron del
            origen pero no llegaron al destino.
        </p>

        <section class="overflow-x-auto rounded-lg border bg-card shadow-xs">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                >
                    <tr>
                        <th class="px-3 py-2 text-left">Producto</th>
                        <th class="px-3 py-2 text-left">Lote</th>
                        <th class="px-3 py-2 text-left">Vence</th>
                        <th class="px-3 py-2 text-right">Enviado</th>
                        <th
                            v-if="t.estado === 'RECIBIDA'"
                            class="px-3 py-2 text-right"
                        >
                            Recibido
                        </th>
                        <th
                            v-if="t.estado === 'RECIBIDA'"
                            class="px-3 py-2 text-right"
                        >
                            Faltante
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="d in t.detalles"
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
                        <td class="px-3 py-2 text-right tabular-nums">
                            {{ cant(d.cantidad) }}
                        </td>
                        <td
                            v-if="t.estado === 'RECIBIDA'"
                            class="px-3 py-2 text-right tabular-nums"
                            :class="
                                faltante(d) > 0
                                    ? 'font-medium text-amber-600 dark:text-amber-400'
                                    : ''
                            "
                        >
                            {{ cant(d.cantidad_recibida ?? 0) }}
                        </td>
                        <td
                            v-if="t.estado === 'RECIBIDA'"
                            class="px-3 py-2 text-right tabular-nums"
                            :class="{
                                'font-semibold text-destructive':
                                    faltante(d) > 0.0005,
                            }"
                        >
                            {{ cant(faltante(d)) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>

    <VistaPreviaPdf
        v-model:abierto="pdfAbierto"
        :titulo="`Transferencia ${t.numero}`"
        :url="TransferenciaController.pdf(t.id).url"
    />

    <ConfirmarAccion
        v-model:abierto="despachando"
        titulo="¿Despachar la transferencia?"
        texto-confirmar="Despachar"
        :procesando="procesando"
        @confirmar="despachar"
    >
        Saldrán {{ cant(enviado) }} unidades de
        <strong>{{ t.almacen_origen.nombre }}</strong> y quedarán en tránsito
        hasta que <strong>{{ t.almacen_destino.nombre }}</strong> las reciba.
    </ConfirmarAccion>

    <DialogoFormulario
        v-model:abierto="recibiendo"
        titulo="Recibir transferencia"
        :descripcion="`Indique lo que llegó a ${t.almacen_destino.nombre}. Si llegó menos, la diferencia queda como faltante.`"
        ancho="lg"
        texto-guardar="Confirmar recepción"
        :procesando="formRecibir.processing"
        @guardar="recibir"
    >
        <table class="w-full text-sm">
            <thead class="text-[11px] text-muted-foreground uppercase">
                <tr>
                    <th class="py-1.5 text-left">Producto / lote</th>
                    <th class="w-20 py-1.5 text-right">Enviado</th>
                    <th class="w-28 py-1.5 pl-2 text-right">Recibido</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="d in t.detalles" :key="d.id" class="border-t">
                    <td class="py-1.5">
                        <div class="font-medium">{{ d.producto.nombre }}</div>
                        <p class="font-mono text-[11px] text-muted-foreground">
                            {{ d.lote.numero_lote }}
                        </p>
                    </td>
                    <td class="py-1.5 text-right tabular-nums">
                        {{ cant(d.cantidad) }}
                    </td>
                    <td class="py-1.5 pl-2">
                        <Input
                            v-model="formRecibir.recibido[d.id]"
                            type="number"
                            min="0"
                            :max="Number(d.cantidad)"
                            step="any"
                            class="text-right"
                            :aria-invalid="!!errorRecibir(d.id)"
                        />
                        <p
                            v-if="errorRecibir(d.id)"
                            class="text-xs text-destructive"
                        >
                            {{ errorRecibir(d.id) }}
                        </p>
                    </td>
                </tr>
            </tbody>
        </table>
        <p
            v-if="faltanteRecibir > 0"
            class="mt-2 flex items-center gap-1 text-xs text-amber-600 dark:text-amber-400"
        >
            <AlertTriangle class="size-3.5" /> Faltante de
            {{ cant(faltanteRecibir) }} unidades
        </p>
        <Campo
            label="Observación"
            :error="formRecibir.errors.observacion"
            class="mt-3"
        >
            <Input
                v-model="formRecibir.observacion"
                maxlength="150"
                placeholder="Opcional. Ej.: dos cajas llegaron dañadas"
            />
        </Campo>
    </DialogoFormulario>

    <ConfirmarAccion
        v-model:abierto="anulando"
        titulo="Anular transferencia"
        texto-confirmar="Anular transferencia"
        destructivo
        :procesando="formAnular.processing"
        @confirmar="anular"
    >
        <template v-if="t.estado === 'EN_TRANSITO'">
            La mercadería en tránsito ({{ cant(enviado) }} unidades) volverá a
            {{ t.almacen_origen.nombre }}.
        </template>
        <template v-else>El borrador {{ t.numero }} quedará anulado.</template>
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
