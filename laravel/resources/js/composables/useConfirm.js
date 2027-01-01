import { reactive } from 'vue';

const state = reactive({
    open: false,
    title: 'Confirm Action',
    message: '',
    confirmText: 'Confirm',
    cancelText: 'Cancel',
    destructive: true,
    resolve: null,
});

export function useConfirmState() {
    return state;
}

export function confirmAction({
    title = 'Confirm Action',
    message = 'Are you sure you want to continue?',
    confirmText = 'Delete',
    cancelText = 'Cancel',
    destructive = true,
} = {}) {
    if (state.resolve) {
        state.resolve(false);
    }

    return new Promise((resolve) => {
        state.title = title;
        state.message = message;
        state.confirmText = confirmText;
        state.cancelText = cancelText;
        state.destructive = destructive;
        state.resolve = resolve;
        state.open = true;
    });
}

export function resolveConfirm(result) {
    const resolver = state.resolve;
    state.open = false;
    state.resolve = null;
    if (resolver) {
        resolver(Boolean(result));
    }
}
