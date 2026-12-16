<script setup lang="ts">
import {
    Check,
    Copy,
    ExternalLink,
    Link2,
    Mail,
    MessageCircle,
} from '@lucide/vue';
import { useClipboard } from '@vueuse/core';
import { computed } from 'vue';
import { toast } from 'vue-sonner';
import { fecha } from '@/lib/formato';
import type { Invitacion, Requerimiento } from './requerimientos';

const props = defineProps<{
    invitacion: Invitacion & { enlace: string };
    requerimiento: Requerimiento;
}>();

const { copy, copied, isSupported } = useClipboard({ copiedDuring: 2000 });

const mensaje = computed(() => {
    const r = props.requerimiento;
    const limite = r.fecha_limite ? ` hasta el ${fecha(r.fecha_limite)}` : '';

    return (
        `Estimados ${props.invitacion.proveedor.razon_social}:\n\n` +
        `Les invitamos a cotizar los productos de nuestra solicitud ${r.numero}${limite}. ` +
        `Pueden registrar sus precios en el siguiente enlace (podrán corregirlos mientras no se adjudique):\n\n` +
        `${props.invitacion.enlace}\n\nGracias.`
    );
});

const telefono = computed(() => {
    const crudo =
        props.invitacion.contacto?.telefono ??
        props.invitacion.proveedor.telefono ??
        '';
    const digitos = crudo.replace(/\D/g, '');

    // Celular peruano de 9 dígitos: se antepone el código de país
    return digitos.length === 9 && digitos.startsWith('9')
        ? `51${digitos}`
        : digitos.length >= 11
          ? digitos
          : '';
});
const whatsapp = computed(
    () =>
        `https://wa.me/${telefono.value}?text=${encodeURIComponent(mensaje.value)}`,
);

const email = computed(
    () => props.invitacion.contacto?.email ?? props.invitacion.proveedor.email,
);
const correo = computed(
    () =>
        `mailto:${email.value ?? ''}?subject=${encodeURIComponent(`Solicitud de cotización ${props.requerimiento.numero}`)}&body=${encodeURIComponent(mensaje.value)}`,
);

const copiar = async () => {
    if (!isSupported.value) {
        window.prompt('Copie el enlace:', props.invitacion.enlace);

        return;
    }

    await copy(props.invitacion.enlace);
    toast.success(
        `Enlace de ${props.invitacion.proveedor.razon_social} copiado.`,
    );
};

const boton =
    'inline-flex h-6 items-center gap-1 rounded px-1.5 font-medium hover:bg-accent hover:text-foreground';
</script>

<template>
    <div
        class="flex flex-wrap items-center gap-0.5 rounded-md border border-dashed bg-muted/30 px-1.5 py-1 text-[11px] text-muted-foreground"
    >
        <Link2 class="mx-0.5 size-3 shrink-0" />
        <span class="mr-auto">Enlace para cotizar</span>
        <button
            type="button"
            :class="boton"
            title="Copiar enlace"
            @click="copiar"
        >
            <Check v-if="copied" class="size-3 text-emerald-600" />
            <Copy v-else class="size-3" />
            Copiar
        </button>
        <a
            :href="whatsapp"
            target="_blank"
            rel="noopener"
            :class="boton"
            :title="
                telefono
                    ? `Enviar por WhatsApp a +${telefono}`
                    : 'Enviar por WhatsApp (elegir contacto)'
            "
        >
            <MessageCircle class="size-3" /> WhatsApp
        </a>
        <a
            :href="correo"
            :class="boton"
            :title="
                email ? `Enviar por correo a ${email}` : 'Enviar por correo'
            "
        >
            <Mail class="size-3" /> Correo
        </a>
        <a
            :href="invitacion.enlace"
            target="_blank"
            rel="noopener"
            :class="boton"
            title="Abrir el formulario del proveedor"
        >
            <ExternalLink class="size-3" />
        </a>
    </div>
</template>
