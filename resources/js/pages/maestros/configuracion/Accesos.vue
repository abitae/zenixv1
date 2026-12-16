<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { Users, Save } from '@lucide/vue';
import { computed, ref } from 'vue';
import AccesoController from '@/actions/App/Http/Controllers/AccesoController';
import { PaginaMaestro, ConfirmarAccion } from '@/components/maestros';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { useCambiosSinGuardar } from '@/composables/useCambiosSinGuardar';
type Usuario = {
    id: number;
    name: string;
    email: string;
    activo: boolean;
    rol: 'administrador' | 'colaborador';
    permisos: string[] | null;
    version: string;
    email_verified_at: string | null;
};
const props = defineProps<{
    usuarios: Usuario[];
    catalogo: Record<string, [string, string[]]>;
}>();
const yo = usePage().props.auth.user.id;
const q = ref('');
const grupos: Record<string, string> = {
    compras: 'Compras',
    ventas: 'Ventas',
    almacen: 'Almacén',
    terceros: 'Terceros',
    configuracion: 'Configuración',
};
const etiquetas: Record<string, string> = {
    ver: 'Ver',
    crear: 'Crear',
    editar: 'Editar',
    eliminar: 'Eliminar',
    exportar: 'Exportar CSV / PDF',
    enviar: 'Enviar',
    adjudicar: 'Adjudicar',
    reabrir: 'Reabrir',
    anular: 'Anular',
    generar: 'Generar',
    pagar: 'Pagar',
    pagar_varios: 'Pago múltiple',
    aprobar: 'Aprobar',
    estado: 'Cambiar estado',
    despachar: 'Despachar',
    recibir: 'Recibir',
    responder: 'Registrar respuesta',
    convertir: 'Convertir en pedido',
    cobrar: 'Cobrar',
    cobrar_varios: 'Cobro múltiple',
    liquidar: 'Liquidar',
};
const lista = computed(() =>
    props.usuarios.filter((u) =>
        (u.name + ' ' + u.email)
            .toLowerCase()
            .includes(q.value.trim().toLowerCase()),
    ),
);
const seleccionado = ref<number | null>(null);
const actual = computed(() =>
    props.usuarios.find((u) => u.id === seleccionado.value),
);
const form = useForm<{
    rol: Usuario['rol'];
    permisos: string[];
    version: string;
}>({ rol: 'colaborador', permisos: [], version: '' });
const salida = useCambiosSinGuardar(() => form.isDirty && !form.processing);
function elegir(u: Usuario) {
    if (
        form.processing ||
        (form.isDirty &&
            !window.confirm('¿Descartar los cambios de permisos sin guardar?'))
    )
        return;
    seleccionado.value = u.id;
    form.defaults({
        rol: u.rol,
        permisos: [...(u.permisos ?? [])],
        version: u.version,
    });
    form.reset();
    form.clearErrors();
}
function marcar(area: string, accion: string, valor: boolean) {
    const permisos = new Set(form.permisos);
    const clave = area + '.' + accion;
    if (valor) {
        permisos.add(area + '.ver');
        permisos.add(clave);
    } else if (accion === 'ver') {
        for (const p of permisos)
            if (p.startsWith(area + '.')) permisos.delete(p);
    } else permisos.delete(clave);
    form.permisos = [...permisos].sort();
}
function guardar() {
    const u = actual.value;
    if (!u || u.id === yo || form.processing || !form.isDirty) return;
    if (
        !window.confirm(
            '¿Guardar los permisos de ' +
                u.name +
                '? ' +
                (form.rol === 'administrador'
                    ? 'Tendrá acceso completo, incluida la gestión de permisos.'
                    : 'Los permisos anteriores se reemplazarán.'),
        )
    )
        return;
    form.submit(AccesoController.update(u.id), {
        preserveScroll: true,
        onSuccess: () => {
            const nuevo = actual.value;
            if (nuevo) {
                form.defaults({
                    rol: nuevo.rol,
                    permisos: [...(nuevo.permisos ?? [])],
                    version: nuevo.version,
                });
                form.reset();
            }
        },
    });
}
</script>
<template>
    <PaginaMaestro
        titulo="Usuarios y permisos"
        descripcion="Selecciona una cuenta para revisar su rol y las acciones autorizadas"
        :icono="Users"
    >
        <div class="grid items-start gap-4 lg:grid-cols-[285px_1fr]">
            <aside class="rounded-lg border bg-card p-2 lg:sticky lg:top-3">
                <Input
                    v-model="q"
                    aria-label="Buscar usuario"
                    placeholder="Nombre o correo…"
                />
                <div class="mt-2 max-h-[63vh] overflow-auto">
                    <button
                        v-for="u in lista"
                        :key="u.id"
                        type="button"
                        :aria-pressed="seleccionado === u.id"
                        class="block w-full truncate rounded-md px-3 py-2 text-left text-sm hover:bg-muted"
                        :class="{ 'bg-accent': u.id === seleccionado }"
                        @click="elegir(u)"
                    >
                        <strong>{{ u.name }}</strong
                        ><span v-if="u.id === yo"> · Tú</span
                        ><span
                            class="block truncate text-xs text-muted-foreground"
                            >{{ u.email }}</span
                        >
                        <span class="text-xs capitalize">{{ u.rol }}</span
                        ><span
                            v-if="!u.activo"
                            class="text-xs text-destructive"
                        >
                            · Inactivo</span
                        >
                    </button>
                    <p v-if="!lista.length" class="p-4 text-sm">
                        Sin coincidencias
                    </p>
                </div>
            </aside>
            <form
                v-if="actual"
                class="grid min-w-0 gap-3"
                @submit.prevent="guardar"
                @keydown.ctrl.enter.prevent="guardar"
            >
                <header
                    class="sticky top-0 z-10 flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-card p-4 shadow-sm"
                >
                    <div>
                        <h2 class="text-sm font-semibold">{{ actual.name }}</h2>
                        <span class="text-xs text-muted-foreground">{{
                            actual.email
                        }}</span>
                    </div>
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="
                            actual.id === yo || form.processing || !form.isDirty
                        "
                        ><Save />Guardar permisos</Button
                    >
                </header>
                <p
                    v-if="actual.id === yo"
                    class="text-sm text-muted-foreground"
                >
                    Otro administrador debe gestionar tu cuenta.
                </p>
                <p
                    v-for="e in form.errors"
                    :key="e"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ e }}
                </p>
                <fieldset
                    :disabled="actual.id === yo || form.processing"
                    class="grid min-w-0 gap-3"
                >
                    <div
                        class="flex flex-wrap gap-5 rounded-lg border p-4 text-sm"
                    >
                        <label
                            ><input
                                type="radio"
                                v-model="form.rol"
                                value="colaborador"
                            />
                            Colaborador</label
                        ><label
                            ><input
                                type="radio"
                                v-model="form.rol"
                                value="administrador"
                                :disabled="
                                    !actual.activo || !actual.email_verified_at
                                "
                            />
                            Administrador</label
                        >
                    </div>
                    <p
                        v-if="form.rol === 'administrador'"
                        class="rounded-lg bg-muted p-4 text-sm"
                    >
                        Acceso completo a todas las pantallas, operaciones y
                        gestión de usuarios.
                    </p>
                    <template v-else>
                        <div
                            class="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground"
                        >
                            <p>
                                Asignar una acción incluye Ver. Quitar Ver
                                revoca toda la fila.
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="form.permisos = []"
                                >Quitar todos</Button
                            >
                        </div>
                        <section
                            v-for="(titulo, grupo) in grupos"
                            :key="grupo"
                            class="overflow-hidden rounded-lg border bg-card"
                        >
                            <h3
                                class="bg-muted px-4 py-2 text-sm font-semibold"
                            >
                                {{ titulo }}
                            </h3>
                            <template
                                v-for="([nombre, acciones], area) in catalogo"
                                :key="area"
                            >
                                <div
                                    v-if="area.startsWith(grupo + '.')"
                                    class="grid gap-2 border-t px-4 py-3 text-sm xl:grid-cols-[160px_1fr]"
                                >
                                    <strong class="font-medium">{{
                                        nombre
                                    }}</strong>
                                    <div class="flex flex-wrap gap-x-4 gap-y-2">
                                        <label
                                            v-for="a in acciones"
                                            :key="a"
                                            class="inline-flex cursor-pointer items-center gap-1.5 text-xs"
                                        >
                                            <input
                                                type="checkbox"
                                                class="size-4 accent-primary"
                                                :aria-label="
                                                    nombre +
                                                    ' · ' +
                                                    etiquetas[a]
                                                "
                                                :checked="
                                                    form.permisos.includes(
                                                        area + '.' + a,
                                                    )
                                                "
                                                @change="
                                                    marcar(
                                                        area,
                                                        a,
                                                        (
                                                            $event.target as HTMLInputElement
                                                        ).checked,
                                                    )
                                                "
                                            />{{ etiquetas[a] }}</label
                                        >
                                    </div>
                                </div>
                            </template>
                        </section></template
                    >
                </fieldset>
            </form>
            <p
                v-else
                class="rounded-lg border border-dashed p-10 text-center text-sm text-muted-foreground"
            >
                Elige un usuario de la lista.
            </p>
        </div>
        <ConfirmarAccion
            v-model:abierto="salida.abierto.value"
            titulo="¿Descartar los permisos sin guardar?"
            texto-confirmar="Descartar"
            destructivo
            @confirmar="salida.salir"
        />
    </PaginaMaestro>
</template>
