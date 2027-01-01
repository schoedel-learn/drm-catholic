<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    modelValue: {
        type: Array,
        default: () => [],
    },
    roles: {
        type: Array,
        default: () => [],
    },
    groups: {
        type: Array,
        default: () => [],
    },
    placeholder: {
        type: String,
        default: 'Search roles (e.g., Catechist, Lector, LEM)...',
    },
});

const emit = defineEmits(['update:modelValue']);

const open = ref(false);
const search = ref('');
const wrapper = ref(null);

const categoryLabels = {
    governance: 'Governance',
    clergy_tribunal: 'Clergy & Tribunal',
    consultative: 'Consultative Bodies',
    administration: 'Administration',
    pastoral: 'Pastoral & Ministry',
    dual_org: 'Dual-Organization Leadership',
    national_usccb: 'National (USCCB)',
    parish: 'Parish',
    school: 'Catholic School',
    religious_order: 'Religious Order',
    seminary: 'Seminary & Formation',
    catholic_charities: 'Catholic Charities',
    sacred_site: 'Shrines & Missions',
    university: 'Catholic University',
    healthcare: 'Catholic Healthcare',
};

const normalizedGroups = computed(() => {
    if (props.groups?.length) {
        return props.groups;
    }

    const grouped = new Map();
    for (const role of props.roles || []) {
        const catKey = role.category || 'other';
        const label = categoryLabels[catKey] || catKey.replace(/_/g, ' ').replace(/\b\w/g, (m) => m.toUpperCase());
        if (!grouped.has(label)) {
            grouped.set(label, []);
        }
        grouped.get(label).push({
            value: role.id,
            label: role.common_name,
            aliases: role.aliases || [],
        });
    }

    return Array.from(grouped.entries()).map(([label, options]) => ({ label, options }));
});

const optionMap = computed(() => {
    const map = new Map();
    for (const group of normalizedGroups.value) {
        for (const opt of group.options || []) {
            map.set(opt.value, { ...opt, groupLabel: group.label });
        }
    }
    return map;
});

const selectedItems = computed(() =>
    (props.modelValue || []).map((id) => ({
        id,
        label: optionMap.value.get(id)?.label || id,
        groupLabel: optionMap.value.get(id)?.groupLabel || '',
    })),
);

const filteredGroups = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return normalizedGroups.value;

    return normalizedGroups.value
        .map((group) => ({
            label: group.label,
            options: (group.options || []).filter((opt) => {
                const haystack = [opt.label, group.label, ...(opt.aliases || [])].join(' ').toLowerCase();
                return haystack.includes(q);
            }),
        }))
        .filter((group) => group.options.length > 0);
});

const isSelected = (id) => (props.modelValue || []).includes(id);

const toggle = (id) => {
    const current = Array.isArray(props.modelValue) ? [...props.modelValue] : [];
    const idx = current.indexOf(id);
    if (idx === -1) {
        current.push(id);
    } else {
        current.splice(idx, 1);
    }
    emit('update:modelValue', current);
};

const remove = (id) => {
    const current = (props.modelValue || []).filter((v) => v !== id);
    emit('update:modelValue', current);
};

const onClickOutside = (event) => {
    if (wrapper.value && !wrapper.value.contains(event.target)) {
        open.value = false;
    }
};

onMounted(() => document.addEventListener('click', onClickOutside));
onBeforeUnmount(() => document.removeEventListener('click', onClickOutside));
</script>

<template>
    <div ref="wrapper" class="relative">
        <!-- Selected Pills -->
        <div v-if="selectedItems.length" class="mb-2 flex flex-wrap gap-1.5">
            <span
                v-for="item in selectedItems"
                :key="item.id"
                class="inline-flex items-center gap-1 rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-xs font-semibold text-indigo-800"
            >
                <span>{{ item.label }}</span>
                <span v-if="item.groupLabel" class="text-[10px] font-normal text-indigo-500">
                    ({{ item.groupLabel }})
                </span>
                <button
                    type="button"
                    @click.stop="remove(item.id)"
                    :aria-label="`Remove ${item.label}`"
                    class="ml-0.5 rounded-full px-1 leading-none text-indigo-600 hover:bg-indigo-200 hover:text-indigo-900"
                >
                    ×
                </button>
            </span>
        </div>

        <!-- Search Input Trigger -->
        <div class="relative">
            <input
                v-model="search"
                type="search"
                :placeholder="placeholder"
                @focus="open = true"
                @keydown.esc="open = false"
                class="block w-full rounded-lg border-slate-300 bg-white pr-9 text-sm text-slate-900 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
            />
            <button
                type="button"
                @click="open = !open"
                aria-label="Toggle role options"
                class="absolute top-1/2 right-2 -translate-y-1/2 rounded p-1 text-slate-500 hover:bg-slate-100 hover:text-slate-800"
            >
                <svg
                    class="h-4 w-4 transition-transform"
                    :class="{ 'rotate-180': open }"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                >
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                </svg>
            </button>
        </div>

        <!-- Searchable Checkbox Panel -->
        <div
            v-if="open"
            class="absolute z-40 mt-1.5 max-h-64 w-full overflow-y-auto rounded-lg border border-slate-300 bg-white shadow-lg"
        >
            <div v-if="!filteredGroups.length" class="px-4 py-4 text-center text-xs text-slate-500">
                No matching roles for “{{ search }}”
            </div>
            <div v-else class="divide-y divide-slate-100">
                <div v-for="group in filteredGroups" :key="group.label" class="py-1">
                    <div
                        class="sticky top-0 bg-slate-50 px-3 py-1 text-[10px] font-bold tracking-wider text-slate-500 uppercase"
                    >
                        {{ group.label }}
                    </div>
                    <label
                        v-for="opt in group.options"
                        :key="opt.value"
                        class="flex cursor-pointer items-center gap-2.5 px-3 py-2 text-sm text-slate-800 hover:bg-indigo-50/70"
                    >
                        <input
                            type="checkbox"
                            :checked="isSelected(opt.value)"
                            @change="toggle(opt.value)"
                            class="h-4 w-4 rounded border-slate-300 text-indigo-700 focus:ring-indigo-600"
                        />
                        <span class="min-w-0 flex-1 truncate">{{ opt.label }}</span>
                    </label>
                </div>
            </div>
            <div
                class="sticky bottom-0 flex items-center justify-between border-t border-slate-200 bg-slate-50 px-3 py-1.5 text-[11px] text-slate-600"
            >
                <span>{{ selectedItems.length }} selected</span>
                <button type="button" @click="open = false" class="font-semibold text-indigo-700 hover:underline">
                    Done
                </button>
            </div>
        </div>
    </div>
</template>
