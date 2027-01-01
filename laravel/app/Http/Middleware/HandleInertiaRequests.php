<?php

namespace App\Http\Middleware;

use App\Models\Activity;
use App\Models\ContactCertification;
use App\Models\VerificationFlag;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'demoMode' => (bool) config('demo.enabled'),
            'tenantLogoUrl' => fn () => $request->user()?->currentTeam?->logo_url,
            'canManageBilling' => fn () => $request->user()?->currentTeam
                ? $request->user()->can('update', $request->user()->currentTeam)
                : false,
            'attentionCounts' => fn () => $this->resolveAttentionCounts($request),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }

    /**
     * Compute tenant-scoped attention counts for top navigation badges.
     *
     * @return array{overdue_tasks: int, pending_verifications: int, expiring_certifications: int, total: int}|null
     */
    private function resolveAttentionCounts(Request $request): ?array
    {
        $user = $request->user();
        $tenantId = $user?->currentTeam?->jurisdiction_id;

        if (! $user || ! $tenantId) {
            return null;
        }

        $overdueTasks = Activity::query()
            ->where('type', Activity::TYPE_TASK)
            ->whereNull('completed_at')
            ->whereNotNull('due_at')
            ->where('due_at', '<', now())
            ->count();

        $pendingVerifications = VerificationFlag::query()
            ->where('jurisdiction_id', $tenantId)
            ->where('status', VerificationFlag::STATUS_PENDING)
            ->count();

        $today = now()->toDateString();
        $soonEnd = now()->addDays(60)->endOfDay()->toDateTimeString();

        $expiringCertifications = ContactCertification::query()
            ->where('status', ContactCertification::STATUS_ACTIVE)
            ->whereNotNull('expires_at')
            ->where('expires_at', '>=', $today)
            ->where('expires_at', '<=', $soonEnd)
            ->count();

        return [
            'overdue_tasks' => $overdueTasks,
            'pending_verifications' => $pendingVerifications,
            'expiring_certifications' => $expiringCertifications,
            'total' => $overdueTasks + $pendingVerifications + $expiringCertifications,
        ];
    }
}
