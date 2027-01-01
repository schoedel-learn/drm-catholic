<script setup>
import { computed } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';

const props = defineProps({
    customFields: {
        type: Object,
        default: () => ({}),
    },
});

const form = useForm({
    name: '',
    description: '',
    entity_type: 'contact',
    fields: [],
    expires_at: '',
    requires_review: false,
});

const standardFieldOptions = computed(() => {
    if (form.entity_type === 'organization') {
        return [
            { key: 'name', label: 'Organization Name' },
            { key: 'phone', label: 'Phone Number' },
            { key: 'website', label: 'Website URL' },
        ];
    }

    return [
        { key: 'first_name', label: 'First Name' },
        { key: 'last_name', label: 'Last Name' },
        { key: 'phone', label: 'Phone Number' },
        { key: 'organization_id', label: 'Parish / Organization' },
        { key: 'role_definition_id', label: 'Canonical Role / Position' },
    ];
});

const availableCustomFields = computed(() => {
    return props.customFields?.[form.entity_type] || [];
});

const switchEntityType = (type) => {
    form.entity_type = type;
    form.fields = [];
};

const toggleField = (key) => {
    const idx = form.fields.indexOf(key);
    if (idx === -1) {
        form.fields.push(key);
    } else {
        form.fields.splice(idx, 1);
    }
};

const submit = () => {
    form.post(route('form-builder.store'), {
        preserveScroll: true,
    });
};
</script>

<template>
    <AppLayout title="Create Form">
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <Link :href="route('form-builder.index')" class="text-sm text-indigo-700 hover:text-indigo-800">
                        ← Form Builder
                    </Link>
                    <h2 class="mt-1 text-xl leading-tight font-semibold text-slate-800">Create Public Form</h2>
                </div>
            </div>
        </template>

        <div class="py-10">
            <div class="mx-auto max-w-3xl sm:px-6 lg:px-8">
                <form @submit.prevent="submit" class="space-y-6 rounded-xl bg-white p-6 shadow-sm">
                    <div>
                        <InputLabel for="name" value="Form Name *" />
                        <TextInput
                            id="name"
                            v-model="form.name"
                            type="text"
                            class="mt-1 block w-full"
                            placeholder="e.g. Annual Parish Census Update"
                            required
                        />
                        <InputError :message="form.errors.name" class="mt-2" />
                    </div>

                    <div>
                        <InputLabel for="description" value="Description" />
                        <textarea
                            id="description"
                            v-model="form.description"
                            rows="3"
                            class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            placeholder="Instructions displayed at the top of the public form..."
                        />
                        <InputError :message="form.errors.description" class="mt-2" />
                    </div>

                    <div>
                        <InputLabel value="Target Record Type *" />
                        <div class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <button
                                type="button"
                                @click="switchEntityType('contact')"
                                :class="[
                                    'rounded-lg border p-4 text-left transition',
                                    form.entity_type === 'contact'
                                        ? 'border-indigo-600 bg-indigo-50 ring-1 ring-indigo-600'
                                        : 'border-slate-300/80 hover:border-gray-300',
                                ]"
                            >
                                <div class="font-semibold text-slate-900">Contact</div>
                                <div class="mt-0.5 text-xs text-slate-600">
                                    Clergy, staff, ministry leaders, or parishioners
                                </div>
                            </button>
                            <button
                                type="button"
                                @click="switchEntityType('organization')"
                                :class="[
                                    'rounded-lg border p-4 text-left transition',
                                    form.entity_type === 'organization'
                                        ? 'border-indigo-600 bg-indigo-50 ring-1 ring-indigo-600'
                                        : 'border-slate-300/80 hover:border-gray-300',
                                ]"
                            >
                                <div class="font-semibold text-slate-900">Organization</div>
                                <div class="mt-0.5 text-xs text-slate-600">Parishes, schools, and diocesan offices</div>
                            </button>
                        </div>
                    </div>

                    <div>
                        <InputLabel value="Fields to Collect *" />
                        <p class="mt-1 text-xs text-slate-600">
                            Respondents always provide their name and email. Select additional fields to include:
                        </p>

                        <div class="mt-3 space-y-4">
                            <div>
                                <div class="mb-2 text-xs font-semibold tracking-wider text-slate-600 uppercase">
                                    Standard Fields
                                </div>
                                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                    <label
                                        v-for="field in standardFieldOptions"
                                        :key="field.key"
                                        class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-300/80 p-3 hover:bg-slate-100/80"
                                    >
                                        <input
                                            type="checkbox"
                                            :checked="form.fields.includes(field.key)"
                                            @change="toggleField(field.key)"
                                            class="rounded border-slate-300 text-indigo-700 focus:ring-indigo-600"
                                        />
                                        <span class="text-sm font-medium text-slate-800">{{ field.label }}</span>
                                    </label>
                                </div>
                            </div>

                            <div v-if="availableCustomFields.length > 0">
                                <div class="mb-2 text-xs font-semibold tracking-wider text-slate-600 uppercase">
                                    Custom Fields
                                </div>
                                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                    <label
                                        v-for="field in availableCustomFields"
                                        :key="field.key"
                                        class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-300/80 p-3 hover:bg-slate-100/80"
                                    >
                                        <input
                                            type="checkbox"
                                            :checked="form.fields.includes(field.key)"
                                            @change="toggleField(field.key)"
                                            class="rounded border-slate-300 text-indigo-700 focus:ring-indigo-600"
                                        />
                                        <div class="min-w-0">
                                            <div class="truncate text-sm font-medium text-slate-800">
                                                {{ field.label }}
                                            </div>
                                            <div class="text-xs text-slate-600 capitalize">{{ field.type }}</div>
                                        </div>
                                    </label>
                                </div>
                            </div>

                            <p v-else class="text-xs text-slate-600">
                                No custom fields defined for {{ form.entity_type }}s yet. You can add them under
                                <Link :href="route('custom-fields.index')" class="text-indigo-700 hover:underline">
                                    Custom Fields</Link
                                >.
                            </p>
                        </div>

                        <InputError :message="form.errors.fields" class="mt-2" />
                    </div>

                    <div class="rounded-lg border border-slate-300/80 bg-slate-50/70 p-4">
                        <label class="flex cursor-pointer items-start gap-3">
                            <input
                                type="checkbox"
                                v-model="form.requires_review"
                                class="mt-0.5 rounded border-slate-300 text-indigo-700 focus:ring-indigo-600"
                            />
                            <div>
                                <div class="text-sm font-semibold text-slate-900">Review before applying</div>
                                <p class="mt-0.5 text-xs text-slate-600">
                                    When enabled, submissions route to
                                    <span class="font-medium text-slate-800">Admin → Verifications</span>
                                    for staff approval before creating or updating directory records.
                                </p>
                            </div>
                        </label>
                    </div>

                    <div>
                        <InputLabel for="expires_at" value="Expiration Date (Optional)" />
                        <TextInput
                            id="expires_at"
                            v-model="form.expires_at"
                            type="datetime-local"
                            class="mt-1 block w-full"
                        />
                        <InputError :message="form.errors.expires_at" class="mt-2" />
                    </div>

                    <div class="flex items-center justify-end gap-3 border-t border-slate-200 pt-4">
                        <Link
                            :href="route('form-builder.index')"
                            class="rounded-md border border-slate-300 px-4 py-2 text-xs font-semibold tracking-wider text-slate-700 uppercase hover:bg-slate-100/80"
                        >
                            Cancel
                        </Link>
                        <PrimaryButton
                            :class="{ 'opacity-25': form.processing || form.fields.length === 0 }"
                            :disabled="form.processing || form.fields.length === 0"
                        >
                            Create Form
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
