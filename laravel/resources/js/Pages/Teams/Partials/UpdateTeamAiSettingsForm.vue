<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import ActionMessage from '@/Components/ActionMessage.vue';
import FormSection from '@/Components/FormSection.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';

const props = defineProps({
    team: Object,
    permissions: Object,
});

const form = useForm({
    ai_enabled: Boolean(props.team.ai_enabled),
});

const saveSettings = () => {
    form.put(route('teams.ai-settings.update', props.team), {
        preserveScroll: true,
    });
};
</script>

<template>
    <FormSection @submitted="saveSettings">
        <template #title>Privacy &amp; Optional AI Assistance</template>

        <template #description>
            <p>
                Every core DRM Catholic feature works 100% locally with AI turned off. Optional AI is off by default,
                never runs in the background, never trains on diocesan records, and never modifies live records without
                human review.
            </p>
            <p class="mt-3">
                <Link :href="route('policy.show')" class="font-medium text-indigo-700 underline hover:text-indigo-900">
                    Read our Privacy Policy →
                </Link>
            </p>
        </template>

        <template #form>
            <div class="col-span-6 space-y-4">
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        :class="[
                            'inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold',
                            form.ai_enabled
                                ? 'border-indigo-200 bg-indigo-50 text-indigo-800'
                                : 'border-emerald-200 bg-emerald-50 text-emerald-800',
                        ]"
                    >
                        <span
                            :class="['h-2 w-2 rounded-full', form.ai_enabled ? 'bg-indigo-600' : 'bg-emerald-600']"
                            aria-hidden="true"
                        />
                        {{ form.ai_enabled ? 'Opt-In AI Enabled' : 'Local Mode — No AI (Default)' }}
                    </span>
                </div>

                <label
                    for="ai_enabled"
                    class="flex items-start gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4"
                    :class="permissions.canUpdateTeam ? 'cursor-pointer hover:bg-slate-100/70' : 'opacity-75'"
                >
                    <input
                        id="ai_enabled"
                        v-model="form.ai_enabled"
                        type="checkbox"
                        :disabled="!permissions.canUpdateTeam"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-indigo-700 focus:ring-indigo-600"
                    />
                    <span class="text-sm leading-relaxed font-medium text-slate-800">
                        Allow optional AI assistance for this diocese (unstructured directory text parsing and optional
                        header-only CSV matching)
                    </span>
                </label>

                <ul class="space-y-1.5 text-xs text-slate-600">
                    <li class="flex items-start gap-2">
                        <span class="font-bold text-emerald-700" aria-hidden="true">✓</span>
                        <span>
                            Core directory, clergy, formation, forms, calendar, and spreadsheet imports work 100%
                            locally.
                        </span>
                    </li>
                    <li class="flex items-start gap-2">
                        <span class="font-bold text-emerald-700" aria-hidden="true">✓</span>
                        <span>AI never scans contacts, clergy files, or activity notes in the background.</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <span class="font-bold text-emerald-700" aria-hidden="true">✓</span>
                        <span>Spreadsheet uploads never send names, emails, or rows to AI.</span>
                    </li>
                </ul>

                <InputError :message="form.errors.ai_enabled" class="mt-2" />
            </div>
        </template>

        <template v-if="permissions.canUpdateTeam" #actions>
            <ActionMessage :on="form.recentlySuccessful" class="me-3">Saved.</ActionMessage>

            <PrimaryButton :class="{ 'opacity-25': form.processing }" :disabled="form.processing">
                Save Preference
            </PrimaryButton>
        </template>
    </FormSection>
</template>
