<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { confirmAction } from '@/composables/useConfirm';

defineProps({
    entityTypes: Array,
    baseEntityOptions: Array,
    userPermissions: {
        type: Object,
        default: () => ({ canCreate: false, canUpdate: false, canDelete: false }),
    },
});

const showCreateModal = ref(false);
const editingType = ref(null);

const form = useForm({
    name: '',
    base_entity: 'organization',
    color: 'indigo',
    description: '',
});

const editForm = useForm({
    name: '',
    color: 'indigo',
    description: '',
    is_active: true,
});

const openCreate = () => {
    form.reset();
    showCreateModal.value = true;
};

const openEdit = (type) => {
    editingType.value = type;
    editForm.name = type.name;
    editForm.color = type.color || 'indigo';
    editForm.description = type.description || '';
    editForm.is_active = type.is_active;
};

const submitCreate = () => {
    form.post(route('entity-types.store'), {
        onSuccess: () => {
            showCreateModal.value = false;
            form.reset();
        },
    });
};

const submitEdit = () => {
    editForm.put(route('entity-types.update', editingType.value.id), {
        onSuccess: () => {
            editingType.value = null;
        },
    });
};

const deleteType = async (type) => {
    const ok = await confirmAction({
        title: 'Delete Entity Type',
        message: `Delete "${type.name}"? This cannot be undone.`,
        confirmText: 'Delete Type',
    });
    if (ok) {
        router.delete(route('entity-types.destroy', type.id));
    }
};

const colors = ['slate', 'blue', 'emerald', 'indigo', 'purple', 'rose', 'amber', 'cyan'];

const getBadgeClass = (color) => {
    const map = {
        slate: 'bg-slate-100 text-slate-700',
        blue: 'bg-blue-100 text-blue-700',
        green: 'bg-green-100 text-green-700',
        emerald: 'bg-emerald-100 text-emerald-700',
        indigo: 'bg-indigo-100 text-indigo-700',
        purple: 'bg-purple-100 text-purple-700',
        rose: 'bg-rose-100 text-rose-700',
        amber: 'bg-amber-100 text-amber-800',
        cyan: 'bg-cyan-100 text-cyan-700',
    };
    return map[color] || map.slate;
};
</script>

<template>
    <AppLayout title="Entity Types">
        <template #header>
            <div class="flex flex-col justify-between gap-4 py-1 sm:flex-row sm:items-center">
                <div class="min-w-0">
                    <h2 class="text-2xl leading-tight font-bold tracking-tight text-slate-900">Entity Types</h2>
                    <p class="mt-1 text-sm font-medium text-slate-600">
                        Configure parish, school, office, and custom classifications for your diocese.
                    </p>
                </div>
                <div class="flex shrink-0 items-center sm:ml-auto sm:justify-end">
                    <PrimaryButton
                        v-if="userPermissions.canCreate"
                        type="button"
                        @click="openCreate"
                        class="min-h-[42px] whitespace-nowrap"
                    >
                        + New Entity Type
                    </PrimaryButton>
                </div>
            </div>
        </template>

        <div class="py-10 sm:py-12">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    <div
                        v-for="type in entityTypes"
                        :key="type.id"
                        class="flex flex-col justify-between rounded-xl border border-slate-300/80 bg-white p-5 shadow-sm"
                    >
                        <div class="flex items-start gap-4">
                            <div
                                :class="[
                                    'flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-sm font-bold uppercase',
                                    getBadgeClass(type.color),
                                ]"
                            >
                                {{ type.name.slice(0, 2) }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2">
                                    <h3 class="truncate font-semibold text-slate-900">{{ type.name }}</h3>
                                    <span
                                        v-if="type.is_system"
                                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                                    >
                                        System
                                    </span>
                                </div>
                                <p class="text-xs text-slate-600 capitalize">{{ type.base_entity }} type</p>
                                <p v-if="type.description" class="mt-2 text-sm text-slate-700">
                                    {{ type.description }}
                                </p>
                            </div>
                        </div>

                        <div
                            v-if="!type.is_system && (userPermissions.canUpdate || userPermissions.canDelete)"
                            class="mt-4 flex justify-end gap-3 border-t border-slate-200 pt-3 text-sm"
                        >
                            <button
                                v-if="userPermissions.canUpdate"
                                @click="openEdit(type)"
                                class="font-medium text-indigo-700 hover:text-indigo-800"
                            >
                                Edit
                            </button>
                            <button
                                v-if="userPermissions.canDelete"
                                @click="deleteType(type)"
                                class="font-medium text-red-600 hover:text-red-800"
                            >
                                Delete
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Create Modal -->
        <div v-if="showCreateModal" class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 p-4">
            <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
                <h3 class="mb-4 text-lg font-semibold text-slate-900">Create Entity Type</h3>
                <form @submit.prevent="submitCreate" class="space-y-4">
                    <div>
                        <InputLabel for="et-name" value="Name *" />
                        <TextInput
                            id="et-name"
                            v-model="form.name"
                            type="text"
                            class="mt-1 block w-full"
                            placeholder="e.g. Religious House"
                            required
                        />
                        <InputError :message="form.errors.name" class="mt-1" />
                    </div>

                    <div>
                        <InputLabel for="et-base" value="Base Entity" />
                        <select
                            id="et-base"
                            v-model="form.base_entity"
                            class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option v-for="opt in baseEntityOptions" :key="opt.value" :value="opt.value">
                                {{ opt.label }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <InputLabel value="Badge Color" />
                        <div class="mt-1 flex flex-wrap gap-2">
                            <button
                                v-for="c in colors"
                                :key="c"
                                type="button"
                                @click="form.color = c"
                                :class="[
                                    'h-7 w-7 rounded-md text-xs font-bold capitalize',
                                    getBadgeClass(c),
                                    form.color === c ? 'ring-2 ring-indigo-600 ring-offset-1' : '',
                                ]"
                            >
                                {{ c.slice(0, 1) }}
                            </button>
                        </div>
                    </div>

                    <div>
                        <InputLabel for="et-desc" value="Description" />
                        <textarea
                            id="et-desc"
                            v-model="form.description"
                            rows="2"
                            class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button
                            type="button"
                            @click="showCreateModal = false"
                            class="rounded-md border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 uppercase hover:bg-slate-100/80"
                        >
                            Cancel
                        </button>
                        <PrimaryButton :disabled="form.processing">Create</PrimaryButton>
                    </div>
                </form>
            </div>
        </div>

        <!-- Edit Modal -->
        <div v-if="editingType" class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 p-4">
            <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
                <h3 class="mb-4 text-lg font-semibold text-slate-900">Edit {{ editingType.name }}</h3>
                <form @submit.prevent="submitEdit" class="space-y-4">
                    <div>
                        <InputLabel for="et-edit-name" value="Name *" />
                        <TextInput
                            id="et-edit-name"
                            v-model="editForm.name"
                            type="text"
                            class="mt-1 block w-full"
                            required
                        />
                        <InputError :message="editForm.errors.name" class="mt-1" />
                    </div>

                    <div>
                        <InputLabel value="Badge Color" />
                        <div class="mt-1 flex flex-wrap gap-2">
                            <button
                                v-for="c in colors"
                                :key="c"
                                type="button"
                                @click="editForm.color = c"
                                :class="[
                                    'h-7 w-7 rounded-md text-xs font-bold capitalize',
                                    getBadgeClass(c),
                                    editForm.color === c ? 'ring-2 ring-indigo-600 ring-offset-1' : '',
                                ]"
                            >
                                {{ c.slice(0, 1) }}
                            </button>
                        </div>
                    </div>

                    <div>
                        <InputLabel for="et-edit-desc" value="Description" />
                        <textarea
                            id="et-edit-desc"
                            v-model="editForm.description"
                            rows="2"
                            class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button
                            type="button"
                            @click="editingType = null"
                            class="rounded-md border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 uppercase hover:bg-slate-100/80"
                        >
                            Cancel
                        </button>
                        <PrimaryButton :disabled="editForm.processing">Save</PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
