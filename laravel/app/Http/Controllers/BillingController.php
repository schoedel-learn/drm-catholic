<?php

namespace App\Http\Controllers;

use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class BillingController extends Controller
{
    public function index(Request $request): Response
    {
        $team = $this->resolveAuthorizedTeam($request);
        $stripeConfigured = $this->isStripeConfigured();
        $demoMode = (bool) config('demo.enabled');
        $subscription = $team->subscription('default');

        $plansConfig = config('billing.plans', []);
        $planMetaByPrice = [];
        $plans = [];

        foreach ($plansConfig as $key => $plan) {
            $monthlyId = $plan['monthly_price_id'] ?: null;
            $annualId = $plan['annual_price_id'] ?: null;

            if ($monthlyId) {
                $planMetaByPrice[$monthlyId] = ['name' => $plan['name'], 'interval' => 'Monthly'];
            }
            if ($annualId) {
                $planMetaByPrice[$annualId] = ['name' => $plan['name'], 'interval' => 'Annual'];
            }

            $plans[] = [
                'key' => $key,
                'name' => $plan['name'],
                'tagline' => $plan['tagline'] ?? '',
                'description' => $plan['description'] ?? '',
                'monthly_price_label' => $plan['monthly_price_label'] ?? '',
                'annual_price_label' => $plan['annual_price_label'] ?? '',
                'monthly_price_id' => $monthlyId,
                'annual_price_id' => $annualId,
                'features' => $plan['features'] ?? [],
                'is_current_monthly' => $subscription && $monthlyId && $subscription->stripe_price === $monthlyId && $subscription->valid(),
                'is_current_annual' => $subscription && $annualId && $subscription->stripe_price === $annualId && $subscription->valid(),
            ];
        }

        $subscriptionSummary = null;
        if ($subscription) {
            $meta = $subscription->stripe_price ? ($planMetaByPrice[$subscription->stripe_price] ?? null) : null;

            $subscriptionSummary = [
                'status' => $subscription->stripe_status,
                'plan_name' => $meta['name'] ?? 'Diocesan Plan',
                'interval' => $meta['interval'] ?? null,
                'stripe_price' => $subscription->stripe_price,
                'active' => $subscription->valid(),
                'on_trial' => $subscription->onTrial(),
                'on_grace_period' => $subscription->onGracePeriod(),
                'canceled' => $subscription->canceled(),
                'past_due' => $subscription->pastDue(),
                'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
                'ends_at' => $subscription->ends_at?->toIso8601String(),
            ];
        }

        $invoices = [];
        if ($stripeConfigured && ! $demoMode && $team->hasStripeId()) {
            try {
                $invoices = $team->invoicesIncludingPending(['limit' => 12])
                    ->map(fn ($invoice) => [
                        'id' => $invoice->id,
                        'number' => $invoice->number ?: $invoice->id,
                        'date' => $invoice->date()->toIso8601String(),
                        'total' => $invoice->total(),
                        'status' => $invoice->status,
                        'hosted_invoice_url' => $invoice->hosted_invoice_url ?? null,
                        'invoice_pdf' => $invoice->invoice_pdf ?? null,
                    ])
                    ->values()
                    ->all();
            } catch (Throwable $e) {
                Log::warning('Unable to fetch Stripe invoices for team.', [
                    'team_id' => $team->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return Inertia::render('Billing/Index', [
            'team' => [
                'id' => $team->id,
                'name' => $team->name,
                'has_stripe_id' => $team->hasStripeId(),
                'pm_type' => $team->pm_type,
                'pm_last_four' => $team->pm_last_four,
                'trial_ends_at' => $team->trial_ends_at?->toIso8601String(),
            ],
            'subscription' => $subscriptionSummary,
            'plans' => $plans,
            'invoices' => $invoices,
            'stripeConfigured' => $stripeConfigured,
            'demoMode' => $demoMode,
            'trialDays' => (int) config('billing.trial_days', 14),
            'checkoutStatus' => $request->query('checkout'),
            'webhookUrl' => url('/stripe/webhook'),
        ]);
    }

    public function checkout(Request $request): SymfonyResponse
    {
        $team = $this->resolveAuthorizedTeam($request);

        if (config('demo.enabled')) {
            return redirect()->route('billing.index')
                ->with('error', 'Live Stripe checkout is disabled in Demo Mode.');
        }

        if (! $this->isStripeConfigured()) {
            return redirect()->route('billing.index')
                ->with('error', 'Stripe is not configured yet. Add STRIPE_KEY and STRIPE_SECRET in your environment settings.');
        }

        $validated = $request->validate([
            'price_id' => ['required', 'string', Rule::in($this->configuredPriceIds())],
        ]);

        if ($team->subscribed('default')) {
            return redirect()->route('billing.index')
                ->with('error', 'This diocese already has an active subscription. Use the Billing Portal to change plans.');
        }

        $builder = $team->newSubscription('default', $validated['price_id']);

        $trialDays = (int) config('billing.trial_days', 14);
        if (! $team->hasStripeId() && $trialDays > 0) {
            $builder->trialDays($trialDays);
        }

        if (config('billing.allow_promotion_codes', true)) {
            $builder->allowPromotionCodes();
        }

        $checkout = $builder->checkout([
            'success_url' => route('billing.index', ['checkout' => 'success']),
            'cancel_url' => route('billing.index', ['checkout' => 'canceled']),
        ]);

        return Inertia::location($checkout->url);
    }

    public function portal(Request $request): SymfonyResponse
    {
        $team = $this->resolveAuthorizedTeam($request);

        if (config('demo.enabled')) {
            return redirect()->route('billing.index')
                ->with('error', 'The Stripe Billing Portal is disabled in Demo Mode.');
        }

        if (! $this->isStripeConfigured()) {
            return redirect()->route('billing.index')
                ->with('error', 'Stripe is not configured yet. Add STRIPE_KEY and STRIPE_SECRET in your environment settings.');
        }

        $team->createOrGetStripeCustomer();

        return Inertia::location($team->billingPortalUrl(route('billing.index')));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $team = $this->resolveAuthorizedTeam($request);

        if (config('demo.enabled')) {
            return redirect()->route('billing.index')
                ->with('error', 'Subscription changes are disabled in Demo Mode.');
        }

        $subscription = $team->subscription('default');

        if (! $subscription || ! $subscription->valid() || $subscription->onGracePeriod()) {
            return redirect()->route('billing.index')
                ->with('error', 'No active subscription is available to cancel.');
        }

        $subscription->cancel();

        return redirect()->route('billing.index')
            ->with('success', 'Your subscription will cancel at the end of the current billing period.');
    }

    public function resume(Request $request): RedirectResponse
    {
        $team = $this->resolveAuthorizedTeam($request);

        if (config('demo.enabled')) {
            return redirect()->route('billing.index')
                ->with('error', 'Subscription changes are disabled in Demo Mode.');
        }

        $subscription = $team->subscription('default');

        if (! $subscription || ! $subscription->onGracePeriod()) {
            return redirect()->route('billing.index')
                ->with('error', 'There is no canceled subscription in its grace period to resume.');
        }

        $subscription->resume();

        return redirect()->route('billing.index')
            ->with('success', 'Your diocesan subscription has been resumed.');
    }

    private function resolveAuthorizedTeam(Request $request): Team
    {
        $team = $request->user()?->currentTeam;
        abort_unless($team instanceof Team, 404, 'No active diocese workspace found.');

        Gate::authorize('update', $team);

        return $team;
    }

    private function isStripeConfigured(): bool
    {
        return ! empty(config('cashier.key')) && ! empty(config('cashier.secret'));
    }

    /**
     * @return array<int, string>
     */
    private function configuredPriceIds(): array
    {
        $ids = [];
        foreach (config('billing.plans', []) as $plan) {
            if (! empty($plan['monthly_price_id'])) {
                $ids[] = (string) $plan['monthly_price_id'];
            }
            if (! empty($plan['annual_price_id'])) {
                $ids[] = (string) $plan['annual_price_id'];
            }
        }

        return $ids;
    }
}
