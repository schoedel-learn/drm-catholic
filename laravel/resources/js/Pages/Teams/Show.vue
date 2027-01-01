<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import DeleteTeamForm from '@/Pages/Teams/Partials/DeleteTeamForm.vue';
import SectionBorder from '@/Components/SectionBorder.vue';
import TeamMemberManager from '@/Pages/Teams/Partials/TeamMemberManager.vue';
import UpdateTeamAiSettingsForm from '@/Pages/Teams/Partials/UpdateTeamAiSettingsForm.vue';
import UpdateTeamLogoForm from '@/Pages/Teams/Partials/UpdateTeamLogoForm.vue';
import UpdateTeamNameForm from '@/Pages/Teams/Partials/UpdateTeamNameForm.vue';

defineProps({
    team: Object,
    availableRoles: Array,
    permissions: Object,
});
</script>

<template>
    <AppLayout title="Team Settings">
        <template #header>
            <h2 class="text-xl leading-tight font-semibold text-slate-800">Team Settings</h2>
        </template>

        <div>
            <div class="mx-auto max-w-7xl py-10 sm:px-6 lg:px-8">
                <UpdateTeamNameForm :team="team" :permissions="permissions" />

                <SectionBorder />

                <UpdateTeamLogoForm class="mt-10 sm:mt-0" :team="team" :permissions="permissions" />

                <SectionBorder />

                <UpdateTeamAiSettingsForm class="mt-10 sm:mt-0" :team="team" :permissions="permissions" />

                <SectionBorder />

                <TeamMemberManager
                    class="mt-10 sm:mt-0"
                    :team="team"
                    :available-roles="availableRoles"
                    :user-permissions="permissions"
                />

                <template v-if="permissions.canDeleteTeam && !team.personal_team">
                    <SectionBorder />

                    <DeleteTeamForm class="mt-10 sm:mt-0" :team="team" />
                </template>
            </div>
        </div>
    </AppLayout>
</template>
