<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import ApplicationMark from '@/Components/ApplicationMark.vue';
import Banner from '@/Components/Banner.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import GlobalSearchModal from '@/Components/GlobalSearchModal.vue';
import NavLink from '@/Components/NavLink.vue';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink.vue';

defineProps({
    title: String,
});

const showingNavigationDropdown = ref(false);
const showingGlobalSearch = ref(false);

const handleGlobalKeydown = (event) => {
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        showingGlobalSearch.value = !showingGlobalSearch.value;
    }
};

onMounted(() => document.addEventListener('keydown', handleGlobalKeydown));
onBeforeUnmount(() => document.removeEventListener('keydown', handleGlobalKeydown));

const switchToTeam = (team) => {
    router.put(
        route('current-team.update'),
        {
            team_id: team.id,
        },
        {
            preserveState: false,
        },
    );
};

const logout = () => {
    router.post(route('logout'));
};
</script>

<template>
    <div>
        <Head :title="title" />

        <Banner />

        <div class="flex min-h-screen flex-col bg-slate-100">
            <!-- Demo mode banner -->
            <div
                v-if="$page.props.demoMode"
                class="bg-indigo-800 px-4 py-1.5 text-center text-xs font-medium text-white"
            >
                Public Demo Environment — Sample data for the fictional Diocese of St. Jude resets automatically on each
                deployment.
            </div>

            <nav class="border-b border-slate-300/80 bg-white shadow-sm">
                <!-- Primary Navigation Menu -->
                <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div class="flex h-16 justify-between">
                        <div class="flex min-w-0">
                            <!-- Logo -->
                            <div class="flex shrink-0 items-center">
                                <Link :href="route('dashboard')" class="flex items-center" aria-label="DRM Catholic">
                                    <ApplicationMark class="block h-8 w-auto" />
                                </Link>
                            </div>

                            <!-- Navigation Links -->
                            <div
                                class="hidden items-center space-x-3 lg:-my-px lg:ms-5 lg:flex lg:space-x-4 xl:ms-7 xl:space-x-5"
                            >
                                <NavLink :href="route('dashboard')" :active="route().current('dashboard')">
                                    Dashboard
                                </NavLink>
                                <NavLink :href="route('contacts.index')" :active="route().current('contacts.*')">
                                    Contacts
                                </NavLink>
                                <NavLink
                                    :href="route('organizations.index')"
                                    :active="route().current('organizations.*')"
                                >
                                    Organizations
                                </NavLink>
                                <NavLink :href="route('clergy.index')" :active="route().current('clergy.*')">
                                    Clergy
                                </NavLink>
                                <NavLink :href="route('calendar')" :active="route().current('calendar')">
                                    Calendar
                                </NavLink>
                                <NavLink
                                    :href="route('form-builder.index')"
                                    :active="route().current('form-builder.*')"
                                >
                                    Forms
                                </NavLink>

                                <!-- Grouped Administration Menu -->
                                <div class="relative flex h-full items-center">
                                    <Dropdown align="left" width="48">
                                        <template #trigger>
                                            <button
                                                type="button"
                                                :class="[
                                                    'inline-flex items-center rounded-md px-2.5 py-1.5 text-sm font-medium whitespace-nowrap transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600',
                                                    route().current('jurisdictions.*') ||
                                                    route().current('holy-see.*') ||
                                                    route().current('roles.*') ||
                                                    route().current('tasks.*') ||
                                                    route().current('groups.*') ||
                                                    route().current('formation.*') ||
                                                    route().current('verifications.*') ||
                                                    route().current('imports.*') ||
                                                    route().current('entity-types.*') ||
                                                    route().current('custom-fields.*') ||
                                                    route().current('billing.*')
                                                        ? 'bg-indigo-50 text-indigo-800'
                                                        : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900',
                                                ]"
                                            >
                                                Admin
                                                <span
                                                    v-if="$page.props.attentionCounts?.total > 0"
                                                    class="ms-1.5 inline-flex min-w-[18px] items-center justify-center rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] leading-none font-bold text-amber-900 tabular-nums"
                                                >
                                                    {{ $page.props.attentionCounts.total }}
                                                </span>
                                                <svg
                                                    class="ms-1 size-4"
                                                    xmlns="http://www.w3.org/2000/svg"
                                                    fill="none"
                                                    viewBox="0 0 24 24"
                                                    stroke-width="1.75"
                                                    stroke="currentColor"
                                                >
                                                    <path
                                                        stroke-linecap="round"
                                                        stroke-linejoin="round"
                                                        d="M19.5 8.25l-7.5 7.5-7.5-7.5"
                                                    />
                                                </svg>
                                            </button>
                                        </template>

                                        <template #content>
                                            <div class="block px-4 py-2 text-xs font-semibold text-slate-500">
                                                Workspace
                                            </div>
                                            <DropdownLink :href="route('tasks.index')">
                                                <span class="flex items-center justify-between gap-2">
                                                    <span>Tasks Inbox</span>
                                                    <span
                                                        v-if="$page.props.attentionCounts?.overdue_tasks > 0"
                                                        class="rounded-full bg-red-100 px-1.5 py-0.5 text-[10px] font-bold text-red-800 tabular-nums"
                                                    >
                                                        {{ $page.props.attentionCounts.overdue_tasks }}
                                                    </span>
                                                </span>
                                            </DropdownLink>
                                            <DropdownLink :href="route('groups.index')"
                                                >Groups &amp; Councils</DropdownLink
                                            >
                                            <DropdownLink :href="route('formation.index')">
                                                <span class="flex items-center justify-between gap-2">
                                                    <span>Formation &amp; Certs</span>
                                                    <span
                                                        v-if="$page.props.attentionCounts?.expiring_certifications > 0"
                                                        class="rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-900 tabular-nums"
                                                    >
                                                        {{ $page.props.attentionCounts.expiring_certifications }}
                                                    </span>
                                                </span>
                                            </DropdownLink>
                                            <div class="border-t border-slate-200" />
                                            <div class="block px-4 py-2 text-xs font-semibold text-slate-500">
                                                Directory &amp; Schema
                                            </div>
                                            <DropdownLink :href="route('jurisdictions.index')">Dioceses</DropdownLink>
                                            <DropdownLink :href="route('holy-see.index')">
                                                Holy See &amp; Curia
                                            </DropdownLink>
                                            <DropdownLink :href="route('roles.index')">Roles</DropdownLink>
                                            <DropdownLink :href="route('verifications.index')">
                                                <span class="flex items-center justify-between gap-2">
                                                    <span>Verification Queue</span>
                                                    <span
                                                        v-if="$page.props.attentionCounts?.pending_verifications > 0"
                                                        class="rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-900 tabular-nums"
                                                    >
                                                        {{ $page.props.attentionCounts.pending_verifications }}
                                                    </span>
                                                </span>
                                            </DropdownLink>
                                            <DropdownLink :href="route('imports.index')"> Import Data </DropdownLink>
                                            <div class="border-t border-slate-200" />
                                            <DropdownLink :href="route('entity-types.index')">
                                                Entity Types
                                            </DropdownLink>
                                            <DropdownLink :href="route('custom-fields.index')">
                                                Custom Fields
                                            </DropdownLink>
                                            <template v-if="$page.props.canManageBilling">
                                                <div class="border-t border-slate-200" />
                                                <DropdownLink :href="route('billing.index')">
                                                    Billing &amp; Subscription
                                                </DropdownLink>
                                            </template>
                                        </template>
                                    </Dropdown>
                                </div>
                            </div>
                        </div>

                        <div class="hidden shrink-0 lg:ms-4 lg:flex lg:items-center lg:gap-2">
                            <button
                                type="button"
                                @click="showingGlobalSearch = true"
                                class="inline-flex shrink-0 items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs font-medium whitespace-nowrap text-slate-600 transition hover:border-slate-300 hover:bg-white hover:text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600"
                                aria-label="Search directory"
                                title="Search directory (⌘K / Ctrl+K)"
                            >
                                <svg
                                    class="h-4 w-4 text-slate-500"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24"
                                    aria-hidden="true"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"
                                    />
                                </svg>
                                <span class="hidden xl:inline">Search…</span>
                                <kbd
                                    class="hidden rounded border border-slate-300 bg-white px-1 py-0.5 text-[10px] font-semibold text-slate-500 xl:inline"
                                    >⌘K</kbd
                                >
                            </button>

                            <div v-if="$page.props.auth.user?.current_team" class="relative">
                                <!-- Teams Dropdown -->
                                <Dropdown v-if="$page.props.jetstream.hasTeamFeatures" align="right" width="60">
                                    <template #trigger>
                                        <span class="inline-flex rounded-md">
                                            <button
                                                type="button"
                                                class="inline-flex items-center rounded-md border border-slate-200 bg-white px-2.5 py-2 text-xs leading-4 font-medium whitespace-nowrap text-slate-700 transition duration-150 ease-in-out hover:border-slate-300 hover:bg-slate-50 hover:text-slate-900 focus:bg-slate-50 focus:outline-none lg:text-sm"
                                            >
                                                <span class="max-w-[140px] truncate">{{
                                                    $page.props.auth.user.current_team.name
                                                }}</span>

                                                <svg
                                                    class="ms-2 -me-0.5 size-4"
                                                    xmlns="http://www.w3.org/2000/svg"
                                                    fill="none"
                                                    viewBox="0 0 24 24"
                                                    stroke-width="1.5"
                                                    stroke="currentColor"
                                                >
                                                    <path
                                                        stroke-linecap="round"
                                                        stroke-linejoin="round"
                                                        d="M8.25 15L12 18.75 15.75 15m-7.5-6L12 5.25 15.75 9"
                                                    />
                                                </svg>
                                            </button>
                                        </span>
                                    </template>

                                    <template #content>
                                        <div class="w-60">
                                            <div class="block px-4 py-2 text-xs text-gray-400">Manage Team</div>

                                            <DropdownLink
                                                :href="route('teams.show', $page.props.auth.user.current_team)"
                                            >
                                                Team Settings
                                            </DropdownLink>

                                            <DropdownLink
                                                v-if="$page.props.jetstream.canCreateTeams"
                                                :href="route('teams.create')"
                                            >
                                                Create New Team
                                            </DropdownLink>

                                            <template v-if="$page.props.auth.user.all_teams.length > 1">
                                                <div class="border-t border-gray-200" />
                                                <div class="block px-4 py-2 text-xs text-gray-400">Switch Teams</div>

                                                <template
                                                    v-for="team in $page.props.auth.user.all_teams"
                                                    :key="team.id"
                                                >
                                                    <form @submit.prevent="switchToTeam(team)">
                                                        <DropdownLink as="button">
                                                            <div class="flex items-center">
                                                                <svg
                                                                    v-if="
                                                                        team.id == $page.props.auth.user.current_team_id
                                                                    "
                                                                    class="me-2 size-5 text-green-400"
                                                                    xmlns="http://www.w3.org/2000/svg"
                                                                    fill="none"
                                                                    viewBox="0 0 24 24"
                                                                    stroke-width="1.5"
                                                                    stroke="currentColor"
                                                                >
                                                                    <path
                                                                        stroke-linecap="round"
                                                                        stroke-linejoin="round"
                                                                        d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                                                                    />
                                                                </svg>

                                                                <div>{{ team.name }}</div>
                                                            </div>
                                                        </DropdownLink>
                                                    </form>
                                                </template>
                                            </template>
                                        </div>
                                    </template>
                                </Dropdown>
                            </div>

                            <!-- Settings Dropdown -->
                            <div class="relative">
                                <Dropdown align="right" width="48">
                                    <template #trigger>
                                        <button
                                            v-if="$page.props.jetstream.managesProfilePhotos"
                                            class="flex rounded-full border-2 border-transparent text-sm transition focus:border-gray-300 focus:outline-none"
                                        >
                                            <img
                                                class="size-8 rounded-full object-cover"
                                                :src="$page.props.auth.user.profile_photo_url"
                                                :alt="$page.props.auth.user.name"
                                            />
                                        </button>

                                        <span v-else class="inline-flex rounded-md">
                                            <button
                                                type="button"
                                                class="inline-flex items-center rounded-md border border-slate-200 bg-white px-2.5 py-2 text-xs leading-4 font-medium whitespace-nowrap text-slate-700 transition duration-150 ease-in-out hover:border-slate-300 hover:bg-slate-50 hover:text-slate-900 focus:bg-slate-50 focus:outline-none lg:text-sm"
                                            >
                                                {{ $page.props.auth.user.name }}

                                                <svg
                                                    class="ms-2 -me-0.5 size-4"
                                                    xmlns="http://www.w3.org/2000/svg"
                                                    fill="none"
                                                    viewBox="0 0 24 24"
                                                    stroke-width="1.5"
                                                    stroke="currentColor"
                                                >
                                                    <path
                                                        stroke-linecap="round"
                                                        stroke-linejoin="round"
                                                        d="M19.5 8.25l-7.5 7.5-7.5-7.5"
                                                    />
                                                </svg>
                                            </button>
                                        </span>
                                    </template>

                                    <template #content>
                                        <div class="block px-4 py-2 text-xs text-gray-400">Manage Account</div>

                                        <DropdownLink :href="route('profile.show')"> Profile </DropdownLink>

                                        <DropdownLink
                                            v-if="$page.props.jetstream.hasApiFeatures"
                                            :href="route('api-tokens.index')"
                                        >
                                            API Tokens
                                        </DropdownLink>

                                        <div class="border-t border-gray-200" />

                                        <form @submit.prevent="logout">
                                            <DropdownLink as="button"> Log Out </DropdownLink>
                                        </form>
                                    </template>
                                </Dropdown>
                            </div>
                        </div>

                        <!-- Mobile Search + Hamburger -->
                        <div class="-me-2 flex items-center gap-1 lg:hidden">
                            <button
                                type="button"
                                @click="showingGlobalSearch = true"
                                aria-label="Search directory"
                                class="inline-flex items-center justify-center rounded-md p-2 text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 focus:outline-none"
                            >
                                <svg
                                    class="size-5"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24"
                                    aria-hidden="true"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"
                                    />
                                </svg>
                            </button>
                            <button
                                class="relative inline-flex items-center justify-center rounded-md p-2 text-gray-400 transition duration-150 ease-in-out hover:bg-gray-100 hover:text-gray-500 focus:bg-gray-100 focus:text-gray-500 focus:outline-none"
                                @click="showingNavigationDropdown = !showingNavigationDropdown"
                            >
                                <span
                                    v-if="$page.props.attentionCounts?.total > 0"
                                    class="absolute top-1 right-1 h-2.5 w-2.5 rounded-full bg-amber-500 ring-2 ring-white"
                                    aria-hidden="true"
                                />
                                <svg class="size-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                                    <path
                                        :class="{
                                            hidden: showingNavigationDropdown,
                                            'inline-flex': !showingNavigationDropdown,
                                        }"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M4 6h16M4 12h16M4 18h16"
                                    />
                                    <path
                                        :class="{
                                            hidden: !showingNavigationDropdown,
                                            'inline-flex': showingNavigationDropdown,
                                        }"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M6 18L18 6M6 6l12 12"
                                    />
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Responsive Navigation Menu -->
                <div
                    :class="{ block: showingNavigationDropdown, hidden: !showingNavigationDropdown }"
                    class="lg:hidden"
                >
                    <div class="space-y-1 pt-2 pb-3">
                        <ResponsiveNavLink :href="route('dashboard')" :active="route().current('dashboard')">
                            Dashboard
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('contacts.index')" :active="route().current('contacts.*')">
                            Contacts
                        </ResponsiveNavLink>
                        <ResponsiveNavLink
                            :href="route('organizations.index')"
                            :active="route().current('organizations.*')"
                        >
                            Organizations
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('clergy.index')" :active="route().current('clergy.*')">
                            Clergy
                        </ResponsiveNavLink>
                        <ResponsiveNavLink :href="route('calendar')" :active="route().current('calendar')">
                            Calendar
                        </ResponsiveNavLink>
                        <ResponsiveNavLink
                            :href="route('form-builder.index')"
                            :active="route().current('form-builder.*')"
                        >
                            Forms
                        </ResponsiveNavLink>
                        <div class="border-t border-slate-200 pt-2 pb-1">
                            <div class="px-4 py-1 text-xs font-semibold tracking-wider text-slate-500 uppercase">
                                Workspace
                            </div>
                            <ResponsiveNavLink :href="route('tasks.index')" :active="route().current('tasks.*')">
                                <span class="flex items-center justify-between">
                                    <span>Tasks Inbox</span>
                                    <span
                                        v-if="$page.props.attentionCounts?.overdue_tasks > 0"
                                        class="rounded-full bg-red-100 px-2 py-0.5 text-[10px] font-bold text-red-800 tabular-nums"
                                    >
                                        {{ $page.props.attentionCounts.overdue_tasks }}
                                    </span>
                                </span>
                            </ResponsiveNavLink>
                            <ResponsiveNavLink :href="route('groups.index')" :active="route().current('groups.*')">
                                Groups &amp; Councils
                            </ResponsiveNavLink>
                            <ResponsiveNavLink
                                :href="route('formation.index')"
                                :active="route().current('formation.*')"
                            >
                                <span class="flex items-center justify-between">
                                    <span>Formation &amp; Certs</span>
                                    <span
                                        v-if="$page.props.attentionCounts?.expiring_certifications > 0"
                                        class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-900 tabular-nums"
                                    >
                                        {{ $page.props.attentionCounts.expiring_certifications }}
                                    </span>
                                </span>
                            </ResponsiveNavLink>
                        </div>
                        <div class="border-t border-slate-200 pt-2 pb-1">
                            <div class="px-4 py-1 text-xs font-semibold tracking-wider text-slate-500 uppercase">
                                Admin
                            </div>
                            <ResponsiveNavLink
                                :href="route('jurisdictions.index')"
                                :active="route().current('jurisdictions.*')"
                            >
                                Dioceses
                            </ResponsiveNavLink>
                            <ResponsiveNavLink :href="route('holy-see.index')" :active="route().current('holy-see.*')">
                                Holy See &amp; Curia
                            </ResponsiveNavLink>
                            <ResponsiveNavLink :href="route('roles.index')" :active="route().current('roles.*')">
                                Roles
                            </ResponsiveNavLink>
                            <ResponsiveNavLink
                                :href="route('verifications.index')"
                                :active="route().current('verifications.*')"
                            >
                                <span class="flex items-center justify-between">
                                    <span>Verification Queue</span>
                                    <span
                                        v-if="$page.props.attentionCounts?.pending_verifications > 0"
                                        class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-900 tabular-nums"
                                    >
                                        {{ $page.props.attentionCounts.pending_verifications }}
                                    </span>
                                </span>
                            </ResponsiveNavLink>
                            <ResponsiveNavLink :href="route('imports.index')" :active="route().current('imports.*')">
                                Import Data
                            </ResponsiveNavLink>
                            <ResponsiveNavLink
                                :href="route('entity-types.index')"
                                :active="route().current('entity-types.*')"
                            >
                                Entity Types
                            </ResponsiveNavLink>
                            <ResponsiveNavLink
                                :href="route('custom-fields.index')"
                                :active="route().current('custom-fields.*')"
                            >
                                Custom Fields
                            </ResponsiveNavLink>
                            <ResponsiveNavLink
                                v-if="$page.props.canManageBilling"
                                :href="route('billing.index')"
                                :active="route().current('billing.*')"
                            >
                                Billing &amp; Subscription
                            </ResponsiveNavLink>
                        </div>
                    </div>

                    <!-- Responsive Settings Options -->
                    <div class="border-t border-gray-200 pt-4 pb-1">
                        <div class="flex items-center px-4">
                            <div v-if="$page.props.jetstream.managesProfilePhotos" class="me-3 shrink-0">
                                <img
                                    class="size-10 rounded-full object-cover"
                                    :src="$page.props.auth.user.profile_photo_url"
                                    :alt="$page.props.auth.user.name"
                                />
                            </div>

                            <div>
                                <div class="text-base font-medium text-gray-800">
                                    {{ $page.props.auth.user.name }}
                                </div>
                                <div class="text-sm font-medium text-gray-500">
                                    {{ $page.props.auth.user.email }}
                                </div>
                            </div>
                        </div>

                        <div class="mt-3 space-y-1">
                            <ResponsiveNavLink :href="route('profile.show')" :active="route().current('profile.show')">
                                Profile
                            </ResponsiveNavLink>

                            <ResponsiveNavLink
                                v-if="$page.props.jetstream.hasApiFeatures"
                                :href="route('api-tokens.index')"
                                :active="route().current('api-tokens.index')"
                            >
                                API Tokens
                            </ResponsiveNavLink>

                            <form method="POST" @submit.prevent="logout">
                                <ResponsiveNavLink as="button"> Log Out </ResponsiveNavLink>
                            </form>

                            <template
                                v-if="$page.props.jetstream.hasTeamFeatures && $page.props.auth.user?.current_team"
                            >
                                <div class="border-t border-gray-200" />
                                <div class="block px-4 py-2 text-xs text-gray-400">Manage Team</div>

                                <ResponsiveNavLink
                                    :href="route('teams.show', $page.props.auth.user.current_team)"
                                    :active="route().current('teams.show')"
                                >
                                    Team Settings
                                </ResponsiveNavLink>

                                <ResponsiveNavLink
                                    v-if="$page.props.jetstream.canCreateTeams"
                                    :href="route('teams.create')"
                                    :active="route().current('teams.create')"
                                >
                                    Create New Team
                                </ResponsiveNavLink>

                                <template v-if="$page.props.auth.user.all_teams.length > 1">
                                    <div class="border-t border-gray-200" />
                                    <div class="block px-4 py-2 text-xs text-gray-400">Switch Teams</div>

                                    <template v-for="team in $page.props.auth.user.all_teams" :key="team.id">
                                        <form @submit.prevent="switchToTeam(team)">
                                            <ResponsiveNavLink as="button">
                                                <div class="flex items-center">
                                                    <svg
                                                        v-if="team.id == $page.props.auth.user.current_team_id"
                                                        class="me-2 size-5 text-green-400"
                                                        xmlns="http://www.w3.org/2000/svg"
                                                        fill="none"
                                                        viewBox="0 0 24 24"
                                                        stroke-width="1.5"
                                                        stroke="currentColor"
                                                    >
                                                        <path
                                                            stroke-linecap="round"
                                                            stroke-linejoin="round"
                                                            d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                                                        />
                                                    </svg>
                                                    <div>{{ team.name }}</div>
                                                </div>
                                            </ResponsiveNavLink>
                                        </form>
                                    </template>
                                </template>
                            </template>
                        </div>
                    </div>
                </div>
            </nav>

            <!-- Page Heading -->
            <header v-if="$slots.header" class="border-b border-slate-300/80 bg-white shadow-sm">
                <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                    <slot name="header" />
                </div>
            </header>

            <!-- Flash Messages -->
            <div
                v-if="$page.props.flash?.success || $page.props.flash?.error"
                class="mx-auto max-w-7xl px-4 pt-4 sm:px-6 lg:px-8"
            >
                <div
                    v-if="$page.props.flash?.success"
                    class="rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800"
                >
                    {{ $page.props.flash.success }}
                </div>
                <div
                    v-if="$page.props.flash?.error"
                    class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800"
                >
                    {{ $page.props.flash.error }}
                </div>
            </div>

            <!-- Page Content -->
            <main class="flex-1">
                <slot />
            </main>

            <footer class="mt-10 border-t border-slate-200 bg-white/80">
                <div
                    class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-2 px-4 py-4 text-xs text-slate-500 sm:flex-row sm:px-6 lg:px-8"
                >
                    <span>Your diocese owns 100% of its data.</span>
                    <div class="flex items-center gap-4">
                        <Link :href="route('policy.show')" class="hover:text-indigo-700 hover:underline">
                            Privacy Policy
                        </Link>
                        <Link :href="route('terms.show')" class="hover:text-indigo-700 hover:underline">
                            Terms of Service
                        </Link>
                    </div>
                </div>
            </footer>

            <GlobalSearchModal :open="showingGlobalSearch" @close="showingGlobalSearch = false" />
            <ConfirmDialog />
        </div>
    </div>
</template>
