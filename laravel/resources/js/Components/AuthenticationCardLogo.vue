<script setup>
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <Link
        :href="'/'"
        class="inline-flex size-16 items-center justify-center rounded-xl border border-slate-200 bg-white p-2 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2"
    >
        <img src="/images/drm-catholic-logo.png" alt="DRM Catholic" class="h-full w-full object-contain" />
    </Link>
</template>
