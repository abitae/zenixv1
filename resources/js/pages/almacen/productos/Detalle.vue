<script setup lang="ts">
import { puedeActual } from '@/lib/permisos';
import { Head, Link } from '@inertiajs/vue3';
import { History, Package, Pencil, Snowflake } from '@lucide/vue';
import { computed } from 'vue';
import KardexController from '@/actions/App/Http/Controllers/Almacen/KardexController';
import ProductoController from '@/actions/App/Http/Controllers/Maestros/ProductoController';
import {
    ESTADOS_LOTE,
    TIPOS_MOVIMIENTO,
    vencimientoLote,
} from '@/components/almacen/inventario';
import {
    DialogoFormulario,
    EstadoActivo,
    Etiqueta,
} from '@/components/maestros';
import FormularioProducto from '@/components/maestros/productos/FormularioProducto.vue';
import {
    ALMACENAMIENTO,
    CONDICIONES_VENTA,
} from '@/components/maestros/productos/tipos';
import type { Producto, Unidad } from '@/components/maestros/productos/tipos';
import { Button } from '@/components/ui/button';
import { useProductoFormulario } from '@/composables/useProductoFormulario';
import { cant, fecha, fechaHora, num, soles } from '@/lib/formato';
import type { Ref } from '@/types/maestros';

type StockAlmacen = {
    id: number;
    codigo: string;
    nombre: string;
    cantidad: number;
    reservado: number;
    disponible: number;
    valorizado: number;
    nivel: 'bajo_minimo' | 'sobre_maximo' | 'normal';
};
type LoteStock = {
    id: number;
    lote_id: number;
    numero_lote: string;
    fecha_vencimiento: string;
    estado: string;
    almacen: string;
    cantidad: number;
    reservado: number;
    costo_unitario: number;
};
type Movimiento = {
    id: number;
    fecha: string;
    tipo_movimiento: string;
    documento_ref: string | null;
    documento_url: string | null;
    cantidad_entrada: string;
    cantidad_salida: string;
    saldo_cantidad: string;
    costo_unitario: string;
    almacen: { id: number; nombre: string };
    lote: { id: number; numero_lote: string };
};

const props = defineProps<{
    producto: Producto;
    almacenes: StockAlmacen[];
    lotes: LoteStock[];
    movimientos: Movimiento[];
    diasAlerta: number;
    categorias: Ref[];
    laboratorios: Ref[];
    formas: Ref[];
    unidades: Unidad[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Almacén' },
            { title: 'Productos', href: ProductoController.index().url },
            { title: 'Ficha' },
        ],
    },
});

const p = computed(() => props.producto);
const { m, form, catalogos } = useProductoFormulario(props);

const etiqueta = (lista: { value: string; label: string }[], v: string) =>
    lista.find((x) => x.value === v)?.label ?? v;

const total = computed(() =>
    props.almacenes.reduce(
        (t, a) => ({
            cantidad: t.cantidad + a.cantidad,
            disponible: t.disponible + a.disponible,
            valorizado: t.valorizado + a.valorizado,
        }),
        { cantidad: 0, disponible: 0, valorizado: 0 },
    ),
);
const unidad = computed(() => p.value.unidad_minima?.codigo ?? '');

const kardex = KardexController.index({
    query: { producto_id: props.producto.id, desde: '' },
});
</script>

<template>
    <Head :title="p.nombre" />
    <div class="flex flex-1 flex-col gap-3 p-3 md:p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
                <div
                    class="flex size-8 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                >
                    <Package class="size-4" />
                </div>
                <div>
                    <h1
                        class="flex flex-wrap items-center gap-2 text-base leading-tight font-semibold tracking-tight"
                    >
                        {{ p.nombre }}
                        <span
                            v-if="p.concentracion"
                            class="font-normal text-muted-foreground"
                            >{{ p.concentracion }}</span
                        >
                        <EstadoActivo :activo="p.activo" />
                        <Etiqueta
                            v-if="p.condicion_venta !== 'LIBRE'"
                            tono="violeta"
                            >{{
                                etiqueta(CONDICIONES_VENTA, p.condicion_venta)
                            }}</Etiqueta
                        >
                        <Etiqueta v-if="p.controlado" tono="rojo"
                            >Controlado</Etiqueta
                        >
                        <Etiqueta
                            v-if="p.condicion_almacenamiento !== 'AMBIENTE'"
                            tono="cian"
                            ><Snowflake />
                            {{
                                etiqueta(
                                    ALMACENAMIENTO,
                                    p.condicion_almacenamiento,
                                )
                            }}</Etiqueta
                        >
                    </h1>
                    <p class="text-xs text-muted-foreground">
                        <span class="font-mono">{{ p.codigo }}</span>
                        <template v-if="p.principio_activo">
                            · {{ p.principio_activo }}</template
                        >
                        <template v-if="p.laboratorio">
                            · {{ p.laboratorio.nombre }}</template
                        >
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="kardex"><History /> Ver kardex</Link>
                </Button>
                <Button
                    v-if="puedeActual('editar')"
                    size="sm"
                    @click="m.editar(p)"
                >
                    <Pencil /> Editar
                </Button>
            </div>
        </div>

        <!-- Datos generales -->
        <section
            class="grid gap-x-6 gap-y-3 rounded-lg border bg-card p-4 text-sm shadow-xs sm:grid-cols-2 lg:grid-cols-4"
        >
            <div>
                <p class="text-xs text-muted-foreground">Categoría</p>
                <p>{{ p.categoria?.nombre ?? '—' }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Forma farmacéutica</p>
                <p>{{ p.forma_farmaceutica?.nombre ?? '—' }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Registro sanitario</p>
                <p>
                    <span class="font-mono">{{
                        p.registro_sanitario ?? '—'
                    }}</span>
                    <span
                        v-if="p.vencimiento_registro"
                        class="ml-1 text-xs"
                        :class="
                            vencimientoLote(p.vencimiento_registro, diasAlerta)
                                .clase
                        "
                        >vence {{ fecha(p.vencimiento_registro) }}</span
                    >
                </p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Código DIGEMID</p>
                <p class="font-mono">{{ p.codigo_digemid ?? '—' }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Almacenamiento</p>
                <p>
                    {{ etiqueta(ALMACENAMIENTO, p.condicion_almacenamiento) }}
                    <span
                        v-if="p.temperatura_min || p.temperatura_max"
                        class="text-xs text-muted-foreground"
                        >({{ p.temperatura_min ?? '?' }} a
                        {{ p.temperatura_max ?? '?' }} °C)</span
                    >
                </p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Afectación IGV</p>
                <p>
                    {{
                        {
                            '10': 'Gravado',
                            '20': 'Exonerado',
                            '30': 'Inafecto',
                        }[p.tipo_afectacion_igv] ?? p.tipo_afectacion_igv
                    }}
                </p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">
                    Mínimo / máximo por almacén
                </p>
                <p class="tabular-nums">
                    {{ cant(p.stock_minimo) }} /
                    {{ p.stock_maximo ? cant(p.stock_maximo) : '—' }}
                    {{ unidad }}
                </p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">Stock total</p>
                <p class="font-semibold tabular-nums">
                    {{ cant(total.cantidad) }} {{ unidad }}
                    <span class="font-normal text-muted-foreground"
                        >· S/ {{ num(total.valorizado) }}</span
                    >
                </p>
            </div>
        </section>

        <div class="grid gap-3 xl:grid-cols-2">
            <!-- Presentaciones -->
            <section
                class="overflow-x-auto rounded-lg border bg-card shadow-xs"
            >
                <header class="border-b px-4 py-2.5">
                    <h2 class="text-sm font-semibold">
                        Presentaciones y precios
                    </h2>
                </header>
                <table class="w-full text-sm">
                    <thead
                        class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-3 py-2 text-left">Presentación</th>
                            <th class="px-3 py-2 text-right">Factor</th>
                            <th class="px-3 py-2 text-left">Cód. barras</th>
                            <th class="px-3 py-2 text-right">Precio</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="x in p.presentaciones"
                            :key="x.id"
                            class="border-t"
                            :class="{ 'opacity-50': !x.activo }"
                        >
                            <td class="px-3 py-2">
                                {{ x.nombre }}
                                <Etiqueta v-if="x.es_compra" tono="azul"
                                    >Compra</Etiqueta
                                >
                                <Etiqueta v-if="x.es_venta" tono="verde"
                                    >Venta</Etiqueta
                                >
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                ×{{ cant(x.factor) }}
                            </td>
                            <td class="px-3 py-2 font-mono text-xs">
                                {{ x.codigo_barras ?? '—' }}
                            </td>
                            <td
                                class="px-3 py-2 text-right font-medium tabular-nums"
                            >
                                {{ soles(x.precio_venta) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <!-- Stock por almacén -->
            <section
                class="overflow-x-auto rounded-lg border bg-card shadow-xs"
            >
                <header class="border-b px-4 py-2.5">
                    <h2 class="text-sm font-semibold">Stock por almacén</h2>
                    <p class="text-xs text-muted-foreground">
                        Disponible incluye solo lotes liberados y vigentes,
                        descontando reservas.
                    </p>
                </header>
                <table class="w-full text-sm">
                    <thead
                        class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-3 py-2 text-left">Almacén</th>
                            <th class="px-3 py-2 text-right">Stock</th>
                            <th class="px-3 py-2 text-right">Disponible</th>
                            <th class="px-3 py-2 text-right">Valorizado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="a in almacenes" :key="a.id" class="border-t">
                            <td class="px-3 py-2">
                                {{ a.nombre }}
                                <Etiqueta
                                    v-if="a.nivel === 'bajo_minimo'"
                                    tono="rojo"
                                    >Bajo mínimo</Etiqueta
                                >
                                <Etiqueta
                                    v-else-if="a.nivel === 'sobre_maximo'"
                                    tono="violeta"
                                    >Sobre máx.</Etiqueta
                                >
                            </td>
                            <td
                                class="px-3 py-2 text-right font-medium tabular-nums"
                                :class="{
                                    'text-muted-foreground': a.cantidad <= 0,
                                }"
                            >
                                {{ cant(a.cantidad) }}
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                {{ cant(a.disponible) }}
                            </td>
                            <td
                                class="px-3 py-2 text-right text-muted-foreground tabular-nums"
                            >
                                S/ {{ num(a.valorizado) }}
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="border-t bg-muted/30 font-medium">
                            <td class="px-3 py-2">Total</td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                {{ cant(total.cantidad) }}
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                {{ cant(total.disponible) }}
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                S/ {{ num(total.valorizado) }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </section>
        </div>

        <!-- Lotes -->
        <section class="overflow-x-auto rounded-lg border bg-card shadow-xs">
            <header class="border-b px-4 py-2.5">
                <h2 class="text-sm font-semibold">
                    Lotes con stock
                    <span class="font-normal text-muted-foreground"
                        >(del primero en vencer al último)</span
                    >
                </h2>
            </header>
            <table v-if="lotes.length" class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                >
                    <tr>
                        <th class="px-3 py-2 text-left">Lote</th>
                        <th class="px-3 py-2 text-left">Almacén</th>
                        <th class="px-3 py-2 text-left">Vence</th>
                        <th class="px-3 py-2 text-right">Stock</th>
                        <th class="px-3 py-2 text-right">Costo unit.</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="l in lotes" :key="l.id" class="border-t">
                        <td class="px-3 py-2">
                            <span class="font-mono text-xs">{{
                                l.numero_lote
                            }}</span>
                            <Etiqueta
                                v-if="l.estado !== 'LIBERADO'"
                                :tono="ESTADOS_LOTE[l.estado]?.tono ?? 'gris'"
                                class="ml-1"
                                >{{
                                    ESTADOS_LOTE[l.estado]?.label ?? l.estado
                                }}</Etiqueta
                            >
                        </td>
                        <td class="px-3 py-2">{{ l.almacen }}</td>
                        <td class="px-3 py-2">
                            {{ fecha(l.fecha_vencimiento) }}
                            <span
                                class="ml-1 text-[11px]"
                                :class="
                                    vencimientoLote(
                                        l.fecha_vencimiento,
                                        diasAlerta,
                                    ).clase
                                "
                                >{{
                                    vencimientoLote(
                                        l.fecha_vencimiento,
                                        diasAlerta,
                                    ).texto
                                }}</span
                            >
                        </td>
                        <td
                            class="px-3 py-2 text-right font-medium tabular-nums"
                        >
                            {{ cant(l.cantidad) }}
                            <p
                                v-if="l.reservado"
                                class="text-[11px] font-normal text-muted-foreground"
                            >
                                {{ cant(l.reservado) }} reservado
                            </p>
                        </td>
                        <td
                            class="px-3 py-2 text-right text-muted-foreground tabular-nums"
                        >
                            {{ num(l.costo_unitario, 4) }}
                        </td>
                    </tr>
                </tbody>
            </table>
            <p
                v-else
                class="px-4 py-6 text-center text-sm text-muted-foreground"
            >
                No hay lotes con stock.
            </p>
        </section>

        <!-- Últimos movimientos -->
        <section class="overflow-x-auto rounded-lg border bg-card shadow-xs">
            <header
                class="flex items-center justify-between border-b px-4 py-2.5"
            >
                <h2 class="text-sm font-semibold">Últimos movimientos</h2>
                <Link
                    :href="kardex"
                    class="text-xs text-primary hover:underline"
                    >Ver kardex completo</Link
                >
            </header>
            <table v-if="movimientos.length" class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-[11px] font-semibold text-muted-foreground uppercase"
                >
                    <tr>
                        <th class="px-3 py-2 text-left">Fecha</th>
                        <th class="px-3 py-2 text-left">Movimiento</th>
                        <th class="px-3 py-2 text-left">Documento</th>
                        <th class="px-3 py-2 text-left">Almacén · lote</th>
                        <th class="px-3 py-2 text-right">Entrada</th>
                        <th class="px-3 py-2 text-right">Salida</th>
                        <th class="px-3 py-2 text-right">Saldo</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="k in movimientos" :key="k.id" class="border-t">
                        <td class="px-3 py-2 whitespace-nowrap">
                            {{ fechaHora(k.fecha) }}
                        </td>
                        <td class="px-3 py-2">
                            <Etiqueta
                                :tono="
                                    TIPOS_MOVIMIENTO[k.tipo_movimiento]?.tono ??
                                    'gris'
                                "
                                >{{
                                    TIPOS_MOVIMIENTO[k.tipo_movimiento]
                                        ?.label ?? k.tipo_movimiento
                                }}</Etiqueta
                            >
                        </td>
                        <td class="px-3 py-2 font-mono text-xs">
                            <Link
                                v-if="k.documento_url"
                                :href="k.documento_url"
                                class="text-primary hover:underline"
                                >{{ k.documento_ref }}</Link
                            >
                            <template v-else>{{
                                k.documento_ref ?? '—'
                            }}</template>
                        </td>
                        <td class="px-3 py-2 text-xs">
                            {{ k.almacen.nombre }} ·
                            <span class="font-mono">{{
                                k.lote.numero_lote
                            }}</span>
                        </td>
                        <td
                            class="px-3 py-2 text-right text-emerald-600 tabular-nums dark:text-emerald-400"
                        >
                            {{
                                Number(k.cantidad_entrada)
                                    ? cant(k.cantidad_entrada)
                                    : ''
                            }}
                        </td>
                        <td
                            class="px-3 py-2 text-right text-destructive tabular-nums"
                        >
                            {{
                                Number(k.cantidad_salida)
                                    ? cant(k.cantidad_salida)
                                    : ''
                            }}
                        </td>
                        <td class="px-3 py-2 text-right tabular-nums">
                            {{ cant(k.saldo_cantidad) }}
                        </td>
                    </tr>
                </tbody>
            </table>
            <p
                v-else
                class="px-4 py-6 text-center text-sm text-muted-foreground"
            >
                Todavía no hay movimientos.
            </p>
        </section>
    </div>

    <DialogoFormulario
        v-model:abierto="m.abierto.value"
        :titulo="`Editar producto ${p.codigo}`"
        descripcion="El stock se controla en la presentación de factor 1 (unidad mínima)."
        :procesando="form.processing"
        ancho="xl"
        @guardar="m.guardar"
    >
        <FormularioProducto :form="form" :catalogos="catalogos" />
    </DialogoFormulario>
</template>
