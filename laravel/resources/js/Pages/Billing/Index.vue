<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { confirmAction } from '@/composables/useConfirm';
import { copyToClipboard } from '@/utils/clipboard';
import { formatUsDate } from '@/utils/dates';

const props = defineProps({
    team: {
        type: Object,
        required: true,
    },
    subscription: {
        type: Object,
        default: null,
    },
    plans: {
        type: Array,
        default: () => [],
    },
    invoices: {
        type: Array,
        default: () => [],
    },
    stripeConfigured: {
        type: Boolean,
        default: false,
    },
    demoMode: {
        type: Boolean,
        default: false,
    },
    trialDays: {
        type: Number,
        default: 14,
    },
    checkoutStatus: {
        type: String,
        default: null,
    },
    webhookUrl: {
        type: String,
        required: true,
    },
});

const billingInterval = ref('annual');
const processingPriceId = ref(null);
const openingPortal = ref(false);
const copiedWebhook = ref(false);

const statusBadge = computed(() => {
    if (!props.subscription) {
        return { label: 'No Active Plan', classes: 'border-slate-300 bg-slate-100 text-slate-700' };
    }
    if (props.subscription.past_due) {
        return { label: 'Past Due', classes: 'border-red-200 bg-red-100 text-red-800' };
    }
    if (props.subscription.on_grace_period) {
        return { label: 'Canceling at Period End', classes: 'border-amber-200 bg-amber-100 text-amber-900' };
    }
    if (props.subscription.on_trial) {
        return { label: 'Free Trial', classes: 'border-indigo-200 bg-indigo-100 text-indigo-800' };
    }
    if (props.subscription.active) {
        return { label: 'Active', classes: 'border-emerald-200 bg-emerald-100 text-emerald-800' };
    }
    return {
        label: props.subscription.status || 'Inactive',
        classes: 'border-slate-300 bg-slate-100 text-slate-700',
    };
});

const selectedPriceId = (plan) => (billingInterval.value === 'annual' ? plan.annual_price_id : plan.monthly_price_id);

const isProcessingPlan = (plan) => {
    const priceId = selectedPriceId(plan);
    return Boolean(priceId && processingPriceId.value === priceId);
};

const startCheckout = (priceId) => {
    if (!priceId || !props.stripeConfigured || props.demoMode) return;
    processingPriceId.value = priceId;
    router.post(
        route('billing.checkout'),
        { price_id: priceId },
        {
            onFinish: () => {
                processingPriceId.value = null;
            },
        },
    );
};

const openPortal = () => {
    if (!props.stripeConfigured || props.demoMode) return;
    openingPortal.value = true;
    router.post(
        route('billing.portal'),
        {},
        {
            onFinish: () => {
                openingPortal.value = false;
            },
        },
    );
};

const cancelSubscription = async () => {
    const ok = await confirmAction({
        title: 'Cancel Subscription',
        message:
            'Your diocese will keep full access until the end of the current billing period. You can resume anytime before it expires.',
        confirmText: 'Cancel at Period End',
    });
    if (ok) {
        router.post(route('billing.cancel'), {}, { preserveScroll: true });
    }
};

const resumeSubscription = () => {
    router.post(route('billing.resume'), {}, { preserveScroll: true });
};

const copyWebhookUrl = async () => {
    try {
        await copyToClipboard(props.webhookUrl);
        copiedWebhook.value = true;
        setTimeout(() => {
            copiedWebhook.value = false;
        }, 2000);
    } catch (error) {
        console.error('Failed to copy webhook URL:', error);
    }
};

const invoiceStatusClasses = (status) => {
    if (status === 'paid') return 'bg-emerald-100 text-emerald-800';
    if (status === 'open') return 'bg-amber-100 text-amber-900';
    return 'bg-slate-100 text-slate-700';
};
</script>

<template>
    <AppLayout title="Billing & Subscription">
        <template #header>
            <div class="flex flex-col justify-between gap-4 py-1 sm:flex-row sm:items-center">
                <div class="min-w-0">
                    <h2 class="text-2xl leading-tight font-bold tracking-tight text-slate-900">
                        Billing &amp; Subscription
                    </h2>
                    <p class="mt-1 text-sm font-medium text-slate-600">
                        Manage Stripe subscription plans, payment methods, and invoices for {{ team.name }}.
                    </p>
                </div>
                <span
                    :class="[
                        'inline-flex shrink-0 items-center self-start rounded-full border px-3 py-1 text-xs font-semibold sm:self-auto',
                        statusBadge.classes,
                    ]"
                >
                    {{ statusBadge.label }}
                </span>
            </div>
        </template>

        <div class="py-10 sm:py-12">
            <div class="mx-auto max-w-6xl space-y-8 px-4 sm:px-6 lg:px-8">
                <!-- Checkout return banners -->
                <div
                    v-if="checkoutStatus === 'success'"
                    class="rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-medium text-emerald-900"
                >
                    Thank you! Your Stripe checkout is complete. Your subscription status will update momentarily once
                    Stripe confirms the payment.
                </div>
                <div
                    v-if="checkoutStatus === 'canceled'"
                    class="rounded-xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm font-medium text-amber-900"
                >
                    Checkout was canceled. No charges were made.
                </div>

                <!-- Demo / Unconfigured Stripe notice -->
                <div
                    v-if="demoMode"
                    class="rounded-xl border border-indigo-200 bg-indigo-50 p-5 text-sm text-indigo-900"
                >
                    <p class="font-semibold">Demo Mode — Stripe Checkout Disabled</p>
                    <p class="mt-1 text-xs text-indigo-800">
                        Live payment actions are turned off in the public demo workspace. In production, diocesan
                        administrators subscribe securely via Stripe Checkout and manage cards, ACH bank transfers, and
                        invoices in the Stripe Billing Portal.
                    </p>
                </div>
                <div
                    v-else-if="!stripeConfigured"
                    class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-950"
                >
                    <p class="font-semibold">Stripe setup required to accept live payments</p>
                    <p class="mt-1 text-xs leading-relaxed text-amber-900">
                        Add <code>STRIPE_KEY</code>, <code>STRIPE_SECRET</code>, <code>STRIPE_WEBHOOK_SECRET</code>, and
                        your recurring <code>STRIPE_PRICE_*</code> IDs to your environment (or Google Cloud Secret
                        Manager in production).
                    </p>
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <code
                            class="min-w-0 flex-1 rounded-md border border-amber-200 bg-white px-3 py-1.5 text-xs break-all text-slate-800"
                        >
                            {{ webhookUrl }}
                        </code>
                        <button
                            type="button"
                            @click="copyWebhookUrl"
                            class="inline-flex min-h-[34px] shrink-0 items-center rounded-md border border-amber-300 bg-white px-3 text-xs font-semibold text-amber-900 hover:bg-amber-100"
                        >
                            {{ copiedWebhook ? 'Copied!' : 'Copy Webhook URL' }}
                        </button>
                    </div>
                </div>

                <!-- Current Subscription Card -->
                <section class="overflow-hidden rounded-xl border border-slate-300/80 bg-white p-6 shadow-sm sm:p-8">
                    <div class="flex flex-col justify-between gap-6 md:flex-row md:items-start">
                        <div class="space-y-2">
                            <h3 class="text-base font-bold text-slate-900">Current Subscription</h3>
                            <p v-if="subscription" class="text-2xl font-bold tracking-tight text-slate-900">
                                {{ subscription.plan_name }}
                                <span v-if="subscription.interval" class="ml-1 text-sm font-medium text-slate-500">
                                    ({{ subscription.interval }})
                                </span>
                            </p>
                            <p v-else class="text-sm text-slate-600">
                                {{ team.name }} does not have an active Stripe subscription yet. Choose a plan below to
                                get started.
                            </p>

                            <dl class="mt-3 flex flex-wrap gap-x-8 gap-y-2 text-xs text-slate-600">
                                <div v-if="team.pm_last_four">
                                    <dt class="font-semibold text-slate-500 uppercase">Payment Method</dt>
                                    <dd class="mt-0.5 text-sm font-medium text-slate-900 capitalize">
                                        {{ team.pm_type || 'Card' }} •••• {{ team.pm_last_four }}
                                    </dd>
                                </div>
                                <div v-if="subscription?.on_trial && subscription?.trial_ends_at">
                                    <dt class="font-semibold text-slate-500 uppercase">Trial Ends</dt>
                                    <dd class="mt-0.5 text-sm font-medium text-slate-900">
                                        {{ formatUsDate(subscription.trial_ends_at) }}
                                    </dd>
                                </div>
                                <div v-if="subscription?.on_grace_period && subscription?.ends_at">
                                    <dt class="font-semibold text-slate-500 uppercase">Access Ends</dt>
                                    <dd class="mt-0.5 text-sm font-medium text-amber-800">
                                        {{ formatUsDate(subscription.ends_at) }}
                                    </dd>
                                </div>
                            </dl>
                        </div>

                        <div class="flex flex-wrap items-center gap-2.5">
                            <PrimaryButton
                                v-if="team.has_stripe_id || (stripeConfigured && !demoMode)"
                                type="button"
                                :disabled="!stripeConfigured || demoMode || openingPortal"
                                @click="openPortal"
                                class="min-h-[40px]"
                            >
                                {{ openingPortal ? 'Opening Portal...' : 'Manage Billing Portal ↗' }}
                            </PrimaryButton>

                            <SecondaryButton
                                v-if="subscription?.on_grace_period && !demoMode"
                                type="button"
                                @click="resumeSubscription"
                                class="min-h-[40px]"
                            >
                                Resume Subscription
                            </SecondaryButton>

                            <button
                                v-else-if="subscription?.active && !demoMode"
                                type="button"
                                @click="cancelSubscription"
                                class="inline-flex min-h-[40px] items-center rounded-md border border-red-200 bg-red-50 px-4 text-xs font-semibold tracking-wider text-red-700 uppercase hover:bg-red-100"
                            >
                                Cancel at Period End
                            </button>
                        </div>
                    </div>
                </section>

                <!-- Plans Grid -->
                <section class="space-y-5">
                    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                        <div>
                            <h3 class="text-lg font-bold text-slate-900">Diocesan Plans</h3>
                            <p class="mt-0.5 text-xs text-slate-600">
                                Payments are processed directly by Stripe (cards and ACH bank transfers when enabled).
                                <span v-if="trialDays > 0 && !team.has_stripe_id">
                                    New subscriptions include a {{ trialDays }}-day free trial.
                                </span>
                            </p>
                        </div>
                        <div class="inline-flex self-start rounded-lg border border-slate-300 bg-white p-1 shadow-sm">
                            <button
                                type="button"
                                @click="billingInterval = 'monthly'"
                                :class="[
                                    'rounded-md px-3.5 py-1.5 text-xs font-semibold transition',
                                    billingInterval === 'monthly'
                                        ? 'bg-indigo-700 text-white'
                                        : 'text-slate-700 hover:bg-slate-100',
                                ]"
                            >
                                Monthly
                            </button>
                            <button
                                type="button"
                                @click="billingInterval = 'annual'"
                                :class="[
                                    'rounded-md px-3.5 py-1.5 text-xs font-semibold transition',
                                    billingInterval === 'annual'
                                        ? 'bg-indigo-700 text-white'
                                        : 'text-slate-700 hover:bg-slate-100',
                                ]"
                            >
                                Annual <span class="ml-1 opacity-80">(Save ~17%)</span>
                            </button>
                        </div>
                    </div>

                    <div class="grid gap-6 md:grid-cols-2">
                        <div
                            v-for="plan in plans"
                            :key="plan.key"
                            :class="[
                                'flex flex-col justify-between rounded-xl border bg-white p-6 shadow-sm sm:p-7',
                                plan.key === 'standard'
                                    ? 'border-indigo-300 ring-1 ring-indigo-100'
                                    : 'border-slate-300/80',
                            ]"
                        >
                            <div>
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <h4 class="text-lg font-bold text-slate-900">{{ plan.name }}</h4>
                                        <p class="mt-1 text-xs font-medium text-slate-600">{{ plan.tagline }}</p>
                                    </div>
                                    <span
                                        v-if="
                                            (billingInterval === 'monthly' && plan.is_current_monthly) ||
                                            (billingInterval === 'annual' && plan.is_current_annual)
                                        "
                                        class="inline-flex shrink-0 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-800"
                                    >
                                        Current Plan
                                    </span>
                                </div>

                                <div class="mt-5">
                                    <p class="text-3xl font-extrabold tracking-tight text-slate-900">
                                        {{
                                            billingInterval === 'annual'
                                                ? plan.annual_price_label
                                                : plan.monthly_price_label
                                        }}
                                    </p>
                                    <p class="mt-2 text-sm leading-relaxed text-slate-600">
                                        {{ plan.description }}
                                    </p>
                                </div>

                                <ul class="mt-5 space-y-2 text-sm text-slate-700">
                                    <li
                                        v-for="feature in plan.features"
                                        :key="feature"
                                        class="flex items-start gap-2.5"
                                    >
                                        <span class="font-bold text-emerald-700" aria-hidden="true">✓</span>
                                        <span>{{ feature }}</span>
                                    </li>
                                </ul>
                            </div>

                            <div class="mt-6 pt-4">
                                <PrimaryButton
                                    v-if="
                                        !(billingInterval === 'monthly' && plan.is_current_monthly) &&
                                        !(billingInterval === 'annual' && plan.is_current_annual)
                                    "
                                    type="button"
                                    class="min-h-[42px] w-full justify-center"
                                    :disabled="
                                        demoMode ||
                                        !stripeConfigured ||
                                        Boolean(subscription?.active) ||
                                        !selectedPriceId(plan) ||
                                        isProcessingPlan(plan)
                                    "
                                    @click="startCheckout(selectedPriceId(plan))"
                                >
                                    {{
                                        isProcessingPlan(plan)
                                            ? 'Redirecting to Stripe...'
                                            : subscription?.active
                                              ? 'Switch via Billing Portal'
                                              : 'Subscribe with Stripe →'
                                    }}
                                </PrimaryButton>
                                <p
                                    v-if="
                                        !demoMode &&
                                        stripeConfigured &&
                                        !(billingInterval === 'annual' ? plan.annual_price_id : plan.monthly_price_id)
                                    "
                                    class="mt-2 text-center text-xs text-amber-800"
                                >
                                    Configure this plan's Stripe Price ID to enable checkout.
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Invoices History -->
                <section class="overflow-hidden rounded-xl border border-slate-300/80 bg-white shadow-sm">
                    <div class="border-b border-slate-200 px-6 py-4">
                        <h3 class="text-base font-bold text-slate-900">Invoices &amp; Payment History</h3>
                    </div>

                    <div v-if="!invoices.length" class="px-6 py-8 text-center text-sm text-slate-600">
                        No invoices yet. Completed Stripe billing statements will appear here automatically.
                    </div>

                    <template v-else>
                        <!-- Mobile cards -->
                        <div class="divide-y divide-slate-200 md:hidden">
                            <div v-for="invoice in invoices" :key="`mobile-${invoice.id}`" class="space-y-2.5 p-4">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="font-semibold text-slate-900">{{ invoice.number }}</p>
                                        <p class="text-xs text-slate-600">{{ formatUsDate(invoice.date) }}</p>
                                    </div>
                                    <div class="text-right">
                                        <p class="font-bold text-slate-900">{{ invoice.total }}</p>
                                        <span
                                            :class="[
                                                'mt-0.5 inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold capitalize',
                                                invoiceStatusClasses(invoice.status),
                                            ]"
                                        >
                                            {{ invoice.status }}
                                        </span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-3 pt-1 text-xs font-semibold">
                                    <a
                                        v-if="invoice.invoice_pdf"
                                        :href="invoice.invoice_pdf"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="text-indigo-700 hover:underline"
                                    >
                                        Download PDF
                                    </a>
                                    <a
                                        v-if="invoice.hosted_invoice_url"
                                        :href="invoice.hosted_invoice_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="text-slate-700 hover:underline"
                                    >
                                        View Invoice ↗
                                    </a>
                                </div>
                            </div>
                        </div>

                        <!-- Desktop table -->
                        <div class="hidden overflow-x-auto md:block">
                            <table class="min-w-full divide-y divide-slate-200">
                                <thead class="bg-slate-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-slate-600 uppercase">
                                            Date
                                        </th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-slate-600 uppercase">
                                            Invoice
                                        </th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-slate-600 uppercase">
                                            Amount
                                        </th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-slate-600 uppercase">
                                            Status
                                        </th>
                                        <th class="px-6 py-3 text-right text-xs font-semibold text-slate-600 uppercase">
                                            Receipt
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200 bg-white">
                                    <tr v-for="invoice in invoices" :key="invoice.id">
                                        <td class="px-6 py-4 text-sm whitespace-nowrap text-slate-700">
                                            {{ formatUsDate(invoice.date) }}
                                        </td>
                                        <td class="px-6 py-4 text-sm font-medium whitespace-nowrap text-slate-900">
                                            {{ invoice.number }}
                                        </td>
                                        <td class="px-6 py-4 text-sm whitespace-nowrap text-slate-900">
                                            {{ invoice.total }}
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span
                                                :class="[
                                                    'inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize',
                                                    invoiceStatusClasses(invoice.status),
                                                ]"
                                            >
                                                {{ invoice.status }}
                                            </span>
                                        </td>
                                        <td
                                            class="space-x-3 px-6 py-4 text-right text-xs font-semibold whitespace-nowrap"
                                        >
                                            <a
                                                v-if="invoice.invoice_pdf"
                                                :href="invoice.invoice_pdf"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="text-indigo-700 hover:underline"
                                            >
                                                PDF
                                            </a>
                                            <a
                                                v-if="invoice.hosted_invoice_url"
                                                :href="invoice.hosted_invoice_url"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="text-slate-700 hover:underline"
                                            >
                                                View ↗
                                            </a>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </template>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
