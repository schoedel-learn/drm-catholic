<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';

const props = defineProps({
    clergy: Object,
    statusOptions: Array,
    ordinationTypeOptions: Array,
});

const form = useForm({
    first_name: props.clergy.contact?.first_name || '',
    last_name: props.clergy.contact?.last_name || '',
    email: props.clergy.contact?.email || '',
    phone: props.clergy.contact?.phone || '',
    status: props.clergy.status || 'active',
    ordination_type: props.clergy.ordination_type || 'priest',
    ordination_date: props.clergy.ordination_date ? props.clergy.ordination_date.substring(0, 10) : '',
    ordination_diocese: props.clergy.ordination_diocese || '',
    incardination_status: props.clergy.incardination_status || '',
    incardination_diocese: props.clergy.incardination_diocese || '',
    languages_input: (props.clergy.languages || []).join(', '),
    faculties: {
        confession: Boolean(props.clergy.faculties?.confession),
        marriage: Boolean(props.clergy.faculties?.marriage),
        preaching: Boolean(props.clergy.faculties?.preaching),
    },
    bio: props.clergy.bio || '',
});

const submit = () => {
    const languages = form.languages_input
        .split(',')
        .map((s) => s.trim())
        .filter(Boolean);

    form.transform((data) => ({
        ...data,
        languages,
    })).put(route('clergy.update', props.clergy.id));
};
</script>

<template>
    <AppLayout title="Edit Clergy">
        <template #header>
            <div>
                <Link :href="route('clergy.show', clergy.id)" class="text-sm text-indigo-700 hover:text-indigo-800">
                    ← Back to Profile
                </Link>
                <h2 class="mt-1 text-xl leading-tight font-semibold text-slate-800">
                    Edit {{ clergy.contact?.first_name }} {{ clergy.contact?.last_name }}
                </h2>
            </div>
        </template>

        <div class="py-10">
            <div class="mx-auto max-w-4xl sm:px-6 lg:px-8">
                <form @submit.prevent="submit" class="space-y-6 rounded-xl bg-white p-6 shadow-sm">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <InputLabel for="first_name" value="First Name *" />
                            <TextInput
                                id="first_name"
                                v-model="form.first_name"
                                type="text"
                                class="mt-1 block w-full"
                                required
                            />
                            <InputError :message="form.errors.first_name" class="mt-1" />
                        </div>
                        <div>
                            <InputLabel for="last_name" value="Last Name *" />
                            <TextInput
                                id="last_name"
                                v-model="form.last_name"
                                type="text"
                                class="mt-1 block w-full"
                                required
                            />
                            <InputError :message="form.errors.last_name" class="mt-1" />
                        </div>
                        <div>
                            <InputLabel for="email" value="Email" />
                            <TextInput id="email" v-model="form.email" type="email" class="mt-1 block w-full" />
                            <InputError :message="form.errors.email" class="mt-1" />
                        </div>
                        <div>
                            <InputLabel for="phone" value="Phone" />
                            <TextInput id="phone" v-model="form.phone" type="tel" class="mt-1 block w-full" />
                            <InputError :message="form.errors.phone" class="mt-1" />
                        </div>
                        <div>
                            <InputLabel for="ordination_type" value="Ordination Type *" />
                            <select
                                id="ordination_type"
                                v-model="form.ordination_type"
                                class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            >
                                <option v-for="opt in ordinationTypeOptions" :key="opt.value" :value="opt.value">
                                    {{ opt.label }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <InputLabel for="status" value="Ministry Status *" />
                            <select
                                id="status"
                                v-model="form.status"
                                class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            >
                                <option v-for="opt in statusOptions" :key="opt.value" :value="opt.value">
                                    {{ opt.label }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <InputLabel for="ordination_date" value="Ordination Date" />
                            <TextInput
                                id="ordination_date"
                                v-model="form.ordination_date"
                                type="date"
                                class="mt-1 block w-full"
                            />
                        </div>
                        <div>
                            <InputLabel for="ordination_diocese" value="Ordination Diocese" />
                            <TextInput
                                id="ordination_diocese"
                                v-model="form.ordination_diocese"
                                type="text"
                                class="mt-1 block w-full"
                            />
                        </div>
                        <div>
                            <InputLabel for="incardination_status" value="Incardination Status" />
                            <TextInput
                                id="incardination_status"
                                v-model="form.incardination_status"
                                type="text"
                                class="mt-1 block w-full"
                            />
                        </div>
                        <div>
                            <InputLabel for="languages_input" value="Languages (comma separated)" />
                            <TextInput
                                id="languages_input"
                                v-model="form.languages_input"
                                type="text"
                                class="mt-1 block w-full"
                            />
                        </div>
                    </div>

                    <div>
                        <InputLabel value="Faculties" />
                        <div class="mt-2 flex flex-wrap gap-6">
                            <label class="flex items-center gap-2 text-sm text-slate-700">
                                <input
                                    v-model="form.faculties.confession"
                                    type="checkbox"
                                    class="rounded border-slate-300 text-indigo-700"
                                />
                                Confession
                            </label>
                            <label class="flex items-center gap-2 text-sm text-slate-700">
                                <input
                                    v-model="form.faculties.marriage"
                                    type="checkbox"
                                    class="rounded border-slate-300 text-indigo-700"
                                />
                                Marriage
                            </label>
                            <label class="flex items-center gap-2 text-sm text-slate-700">
                                <input
                                    v-model="form.faculties.preaching"
                                    type="checkbox"
                                    class="rounded border-slate-300 text-indigo-700"
                                />
                                Preaching
                            </label>
                        </div>
                    </div>

                    <div>
                        <InputLabel for="bio" value="Biographical Notes" />
                        <textarea
                            id="bio"
                            v-model="form.bio"
                            rows="3"
                            class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>

                    <div class="flex justify-end gap-3 border-t border-slate-200 pt-4">
                        <Link
                            :href="route('clergy.show', clergy.id)"
                            class="rounded-md border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 uppercase hover:bg-slate-100/80"
                        >
                            Cancel
                        </Link>
                        <PrimaryButton :disabled="form.processing">Update Clergy</PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
