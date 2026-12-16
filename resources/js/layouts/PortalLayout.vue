<script setup lang="ts">
import { Toaster } from '@/components/ui/sonner';
</script>

<template>
    <div class="min-h-svh bg-muted/40">
        <main class="mx-auto w-full max-w-6xl px-3 py-5 sm:px-6 sm:py-8">
            <slot />
        </main>
        <Toaster rich-colors position="top-center" />
    </div>
</template>
