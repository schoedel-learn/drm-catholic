<script setup>
import { ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import debounce from 'lodash/debounce';

const props = defineProps({
    clergy: Object,
    filters: Object,
    statusOptions: Array,
    ordinationTypeOptions: Array,
    userPermissions: {
        type: Object,
        default: () => ({ canCreate: false, canUpdate: false, canDelete: false }),
    },
});

const search = ref(props.filters.search || '');
const status = ref(props.filters.status || '');
const ordinationType = ref(props.filters.ordination_type || '');

watch(
    [search, status, ordinationType],
    debounce(([searchVal, statusVal, typeVal]) => {
        router.get(
            route('clergy.index'),
            {
                search: searchVal || undefined,
                status: statusVal || undefined,
                ordination_type: typeVal || undefined,
            },
            { preserveState: true, replace: true },
        );
    }, 300),
);

const deleteClergy = (id) => {
    if (confirm('Remove this clergy profile? The underlying contact record will remain.')) {
        router.delete(route('clergy.destroy', id));
    }
};

const formatOrdinationType = (type) => {
    const found = props.ordinationTypeOptions?.find((o) => o.value === type);
    return found ? found.label : type || 'Unspecified';
};

const statusBadgeClass = (s) => {
    const map = {
        active: 'bg-emerald-100 text-emerald-800',
        retired: 'bg-blue-100 text-blue-800',
        leave: 'bg-amber-100 text-amber-800',
        suspended: 'bg-red-100 text-red-800',
        deceased: 'bg-gray-200 text-gray-700',
    };
    return map[s] || 'bg-gray-100 text-gray-700';
};
</script>

<template>
    <AppLayout title="Clergy">
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl leading-tight font-semibold text-gray-800">Clergy Directory</h2>
                <Link
                    v-if="userPermissions.canCreate"
                    :href="route('clergy.create')"
                    class="inline-flex items-center rounded-md bg-gray-800 px-4 py-2 text-xs font-semibold tracking-widest text-white uppercase hover:bg-gray-700"
                >
                    Add Clergy
                </Link>
            </div>
        </template>

        <div class="py-10">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div class="overflow-hidden bg-white p-6 shadow-sm sm:rounded-lg">
                    <div class="mb-6 flex flex-wrap gap-3">
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Search clergy by name or email..."
                            class="w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:w-64"
                        />
                        <select
                            v-model="ordinationType"
                            class="rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        >
                            <option value="">All Ordination Types</option>
                            <option v-for="opt in ordinationTypeOptions" :key="opt.value" :value="opt.value">
                                {{ opt.label }}
                            </option>
                        </select>
                        <select
                            v-model="status"
                            class="rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        >
                            <option value="">All Statuses</option>
                            <option v-for="opt in statusOptions" :key="opt.value" :value="opt.value">
                                {{ opt.label }}
                            </option>
                        </select>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase"
                                    >
                                        Name
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase"
                                    >
                                        Order
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase"
                                    >
                                        Current Assignment
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase"
                                    >
                                        Status
                                    </th>
                                    <th class="relative px-6 py-3">
                                        <span class="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white">
                                <tr v-for="member in clergy.data" :key="member.id" class="hover:bg-gray-50">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <Link
                                            :href="route('clergy.show', member.id)"
                                            class="text-sm font-medium text-indigo-600 hover:text-indigo-900"
                                        >
                                            {{ member.contact?.title ? `${member.contact.title} ` : '' }}
                                            {{ member.contact?.first_name }} {{ member.contact?.last_name }}
                                        </Link>
                                        <div class="text-xs text-gray-500">{{ member.contact?.email || '—' }}</div>
                                    </td>
                                    <td class="px-6 py-4 text-sm whitespace-nowrap text-gray-600">
                                        {{ formatOrdinationType(member.ordination_type) }}
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-600">
                                        <div v-if="member.current_assignments?.length">
                                            <div v-for="assignment in member.current_assignments" :key="assignment.id">
                                                <span class="font-medium text-gray-900">{{ assignment.role }}</span>
                                                <span v-if="assignment.organization">
                                                    · {{ assignment.organization.name }}
                                                </span>
                                            </div>
                                        </div>
                                        <span v-else class="text-gray-400">No active assignment</span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span
                                            :class="[
                                                'inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium capitalize',
                                                statusBadgeClass(member.status),
                                            ]"
                                        >
                                            {{ member.status }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-right text-sm font-medium whitespace-nowrap">
                                        <Link
                                            :href="route('clergy.show', member.id)"
                                            class="mr-4 text-gray-600 hover:text-gray-900"
                                        >
                                            View
                                        </Link>
                                        <Link
                                            v-if="userPermissions.canUpdate"
                                            :href="route('clergy.edit', member.id)"
                                            class="mr-4 text-indigo-600 hover:text-indigo-900"
                                        >
                                            Edit
                                        </Link>
                                        <button
                                            v-if="userPermissions.canDelete"
                                            @click="deleteClergy(member.id)"
                                            class="text-red-600 hover:text-red-900"
                                        >
                                            Delete
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="clergy.data.length === 0">
                                    <td colspan="5" class="px-6 py-8 text-center text-sm text-gray-500">
                                        No clergy records found.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
