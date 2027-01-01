<script setup>
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import DangerButton from '@/Components/DangerButton.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { resolveConfirm, useConfirmState } from '@/composables/useConfirm';

const state = useConfirmState();

const cancel = () => resolveConfirm(false);
const confirm = () => resolveConfirm(true);
</script>

<template>
    <ConfirmationModal :show="state.open" max-width="md" @close="cancel">
        <template #title>
            {{ state.title }}
        </template>

        <template #content>
            <p class="text-sm leading-relaxed text-slate-600">
                {{ state.message }}
            </p>
        </template>

        <template #footer>
            <SecondaryButton @click="cancel">
                {{ state.cancelText }}
            </SecondaryButton>

            <DangerButton v-if="state.destructive" class="ms-3" @click="confirm">
                {{ state.confirmText }}
            </DangerButton>
            <PrimaryButton v-else class="ms-3" @click="confirm">
                {{ state.confirmText }}
            </PrimaryButton>
        </template>
    </ConfirmationModal>
</template>
