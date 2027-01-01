<script setup>
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import ActionMessage from '@/Components/ActionMessage.vue';
import FormSection from '@/Components/FormSection.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';

const props = defineProps({
    team: Object,
    permissions: Object,
});

const DEFAULT_LOGO = '/images/drm-catholic-logo.png';

const previewUrl = ref(null);
const fileInput = ref(null);

const form = useForm({
    logo: null,
});

const currentLogo = computed(() => previewUrl.value || props.team.logo_url || DEFAULT_LOGO);
const hasCustomLogo = computed(() => Boolean(props.team.logo_url));

const selectNewLogo = () => {
    fileInput.value?.click();
};

const onFileChange = (event) => {
    const file = event.target.files?.[0];
    if (!file) return;

    form.logo = file;
    const reader = new FileReader();
    reader.onload = (e) => {
        previewUrl.value = e.target.result;
    };
    reader.readAsDataURL(file);
};

const uploadLogo = () => {
    if (!form.logo) return;

    form.post(route('teams.logo.update', props.team), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            previewUrl.value = null;
            form.reset();
            if (fileInput.value) fileInput.value.value = '';
        },
    });
};

const revertToDefault = () => {
    router.delete(route('teams.logo.destroy', props.team), {
        preserveScroll: true,
        onSuccess: () => {
            previewUrl.value = null;
            form.reset();
            if (fileInput.value) fileInput.value.value = '';
        },
    });
};
</script>

<template>
    <FormSection @submitted="uploadLogo">
        <template #title>Diocesan Logo</template>

        <template #description>
            Upload your diocese's emblem or seal to replace the default DRM Catholic logo in the navigation bar for this
            tenant.
        </template>

        <template #form>
            <div class="col-span-6 sm:col-span-4">
                <input
                    ref="fileInput"
                    type="file"
                    accept="image/png,image/jpeg,image/webp"
                    class="hidden"
                    @change="onFileChange"
                />

                <div class="flex items-center gap-5">
                    <div
                        class="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-slate-300 bg-white p-2 shadow-sm"
                    >
                        <img :src="currentLogo" :alt="`${team.name} logo`" class="h-full w-full object-contain" />
                    </div>

                    <div class="space-y-2">
                        <p class="text-sm font-medium text-slate-800">
                            {{ hasCustomLogo ? 'Custom diocesan logo active' : 'Using default DRM Catholic logo' }}
                        </p>
                        <p class="text-xs text-slate-600">PNG, JPG, or WebP up to 2 MB. Square images work best.</p>

                        <div v-if="permissions.canUpdateTeam" class="flex flex-wrap items-center gap-2 pt-1">
                            <SecondaryButton type="button" @click="selectNewLogo">
                                {{ hasCustomLogo ? 'Change Logo' : 'Upload Logo' }}
                            </SecondaryButton>

                            <SecondaryButton v-if="hasCustomLogo" type="button" @click="revertToDefault">
                                Use Default
                            </SecondaryButton>
                        </div>
                    </div>
                </div>

                <InputError :message="form.errors.logo" class="mt-2" />
            </div>
        </template>

        <template v-if="permissions.canUpdateTeam" #actions>
            <ActionMessage :on="form.recentlySuccessful" class="me-3">Saved.</ActionMessage>

            <PrimaryButton :class="{ 'opacity-25': form.processing }" :disabled="form.processing || !form.logo">
                Save Logo
            </PrimaryButton>
        </template>
    </FormSection>
</template>
