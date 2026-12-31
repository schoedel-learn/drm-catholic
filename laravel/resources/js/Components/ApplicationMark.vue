<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

const page = usePage();
const logoSrc = computed(() => page.props.tenantLogoUrl || '/images/drm-catholic-logo.png');
</script>

<template>
    <img
        :src="logoSrc"
        alt="DRM Catholic logo"
        class="rounded-lg border border-slate-200 bg-white object-contain p-0.5 shadow-sm"
    />
</template>
