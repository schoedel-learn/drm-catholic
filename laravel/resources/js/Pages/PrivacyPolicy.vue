<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AuthenticationCardLogo from '@/Components/AuthenticationCardLogo.vue';

defineProps({
    policy: String,
});
</script>

<template>
    <Head title="Privacy Policy" />

    <div class="min-h-screen bg-slate-50 font-sans text-slate-900 antialiased">
        <div class="mx-auto max-w-3xl px-4 py-10 sm:px-6 lg:px-8">
            <div class="mb-6 flex items-center justify-between gap-4">
                <Link
                    href="/"
                    class="inline-flex items-center gap-2.5 text-sm font-semibold text-slate-700 hover:text-indigo-700"
                >
                    <AuthenticationCardLogo />
                    <span class="hidden sm:inline">← Back to DRM Catholic</span>
                </Link>
                <Link
                    :href="route('terms.show')"
                    class="text-sm font-medium text-indigo-700 underline hover:text-indigo-900"
                >
                    Terms of Service
                </Link>
            </div>

            <div
                class="prose max-w-none overflow-x-auto rounded-xl border border-slate-200 bg-white p-6 shadow-sm prose-slate sm:p-10 prose-headings:text-slate-900 prose-a:text-indigo-700 hover:prose-a:text-indigo-900 prose-strong:text-slate-900"
                v-html="policy"
            />
        </div>
    </div>
</template>
