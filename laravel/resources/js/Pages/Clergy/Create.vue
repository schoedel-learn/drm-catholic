<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';

defineProps({
    contacts: Array,
    organizations: Array,
    statusOptions: Array,
    ordinationTypeOptions: Array,
});

const form = useForm({
    mode: 'new',
    contact_id: '',
    first_name: '',
    last_name: '',
    email: '',
    phone: '',
    status: 'active',
    ordination_type: 'priest',
    ordination_date: '',
    ordination_diocese: '',
    incardination_status: 'Incardinated',
    incardination_diocese: '',
    languages_input: 'English',
    faculties: {
        confession: true,
        marriage: true,
        preaching: true,
    },
    bio: '',
    initial_organization_id: '',
    initial_assignment_role: 'Pastor',
});

const submit = () => {
    const languages = form.languages_input
        .split(',')
        .map((s) => s.trim())
        .filter(Boolean);

    form.transform((data) => ({
        ...data,
        contact_id: data.mode === 'existing' ? data.contact_id : null,
        languages,
    })).post(route('clergy.store'));
};
</script>

<template>
    <AppLayout title="Add Clergy">
        <template #header>
            <div>
                <Link :href="route('clergy.index')" class="text-sm text-indigo-700 hover:text-indigo-800">
                    ← Clergy Directory
                </Link>
                <h2 class="mt-1 text-xl leading-tight font-semibold text-slate-800">Add Clergy Record</h2>
            </div>
        </template>

        <div class="py-10">
            <div class="mx-auto max-w-4xl sm:px-6 lg:px-8">
                <form @submit.prevent="submit" class="space-y-6 rounded-xl bg-white p-6 shadow-sm">
                    <!-- New vs Existing Contact -->
                    <div class="flex gap-3">
                        <button
                            type="button"
                            @click="form.mode = 'new'"
                            :class="[
                                'rounded-lg border px-4 py-2 text-sm font-medium',
                                form.mode === 'new'
                                    ? 'border-indigo-600 bg-indigo-50 text-indigo-700'
                                    : 'border-slate-300/80 text-slate-700 hover:bg-slate-100/80',
                            ]"
                        >
                            Create New Contact
                        </button>
                        <button
                            v-if="contacts.length > 0"
                            type="button"
                            @click="form.mode = 'existing'"
                            :class="[
                                'rounded-lg border px-4 py-2 text-sm font-medium',
                                form.mode === 'existing'
                                    ? 'border-indigo-600 bg-indigo-50 text-indigo-700'
                                    : 'border-slate-300/80 text-slate-700 hover:bg-slate-100/80',
                            ]"
                        >
                            Link Existing Contact
                        </button>
                    </div>

                    <div v-if="form.mode === 'existing'">
                        <InputLabel for="contact_id" value="Select Contact *" />
                        <select
                            id="contact_id"
                            v-model="form.contact_id"
                            class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            required
                        >
                            <option value="">Choose a contact...</option>
                            <option v-for="c in contacts" :key="c.id" :value="c.id">
                                {{ c.first_name }} {{ c.last_name }} ({{ c.email || 'no email' }})
                            </option>
                        </select>
                        <InputError :message="form.errors.contact_id" class="mt-2" />
                    </div>

                    <div v-else class="grid grid-cols-1 gap-4 sm:grid-cols-2">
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
                    </div>

                    <!-- Canonical & Ordination Details -->
                    <div class="border-t border-slate-200 pt-6">
                        <h3 class="mb-4 text-base font-semibold text-slate-900">Ordination &amp; Canonical Status</h3>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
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
                                <InputLabel for="languages_input" value="Ministry Languages (comma separated)" />
                                <TextInput
                                    id="languages_input"
                                    v-model="form.languages_input"
                                    type="text"
                                    class="mt-1 block w-full"
                                />
                            </div>
                        </div>

                        <div class="mt-4">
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
                    </div>

                    <!-- Optional Initial Assignment -->
                    <div class="border-t border-slate-200 pt-6">
                        <h3 class="mb-4 text-base font-semibold text-slate-900">Initial Assignment (Optional)</h3>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <InputLabel for="initial_organization_id" value="Parish / Organization" />
                                <select
                                    id="initial_organization_id"
                                    v-model="form.initial_organization_id"
                                    class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">None yet</option>
                                    <option v-for="org in organizations" :key="org.id" :value="org.id">
                                        {{ org.name }}
                                    </option>
                                </select>
                            </div>
                            <div>
                                <InputLabel for="initial_assignment_role" value="Assignment Role" />
                                <TextInput
                                    id="initial_assignment_role"
                                    v-model="form.initial_assignment_role"
                                    type="text"
                                    class="mt-1 block w-full"
                                />
                            </div>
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
                            :href="route('clergy.index')"
                            class="rounded-md border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 uppercase hover:bg-slate-100/80"
                        >
                            Cancel
                        </Link>
                        <PrimaryButton :disabled="form.processing">Save Clergy Record</PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
