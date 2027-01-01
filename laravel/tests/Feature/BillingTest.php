<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    private function createTeamOwner(): array
    {
        $user = User::factory()->withPersonalTeam()->create();

        return [$user, $user->currentTeam];
    }

    public function test_team_owner_can_view_billing_page_and_shared_flag_is_true(): void
    {
        [$owner, $team] = $this->createTeamOwner();

        $this->actingAs($owner)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Billing/Index')
                ->where('canManageBilling', true)
                ->where('team.id', $team->id)
                ->where('stripeConfigured', false)
                ->has('plans', 2)
                ->where('subscription', null)
            );
    }

    public function test_viewer_cannot_access_or_mutate_billing(): void
    {
        [$owner, $team] = $this->createTeamOwner();
        $viewer = User::factory()->withPersonalTeam()->create();
        $team->users()->attach($viewer, ['role' => 'viewer']);
        $viewer->switchTeam($team);

        $this->actingAs($viewer)
            ->get(route('billing.index'))
            ->assertForbidden();

        $this->actingAs($viewer)
            ->post(route('billing.checkout'), ['price_id' => 'price_test'])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->post(route('billing.portal'))
            ->assertForbidden();

        $this->actingAs($viewer)
            ->post(route('billing.cancel'))
            ->assertForbidden();

        $this->actingAs($viewer)
            ->post(route('billing.resume'))
            ->assertForbidden();
    }

    public function test_viewer_receives_can_manage_billing_false_in_shared_props(): void
    {
        [$owner, $team] = $this->createTeamOwner();
        $viewer = User::factory()->withPersonalTeam()->create();
        $team->users()->attach($viewer, ['role' => 'viewer']);
        $viewer->switchTeam($team);

        $this->actingAs($viewer)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManageBilling', false)
            );
    }

    public function test_checkout_is_blocked_when_demo_mode_or_stripe_unconfigured(): void
    {
        [$owner] = $this->createTeamOwner();

        config()->set('demo.enabled', true);
        $this->actingAs($owner)
            ->post(route('billing.checkout'), ['price_id' => 'price_standard_mo'])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error', 'Live Stripe checkout is disabled in Demo Mode.');

        config()->set('demo.enabled', false);
        config()->set('cashier.key', null);
        config()->set('cashier.secret', null);

        $this->actingAs($owner)
            ->post(route('billing.checkout'), ['price_id' => 'price_standard_mo'])
            ->assertRedirect(route('billing.index'))
            ->assertSessionHas('error');
    }

    public function test_checkout_rejects_unconfigured_price_id_when_stripe_is_configured(): void
    {
        [$owner] = $this->createTeamOwner();

        config()->set('demo.enabled', false);
        config()->set('cashier.key', 'pk_test_123');
        config()->set('cashier.secret', 'sk_test_123');
        config()->set('billing.plans.standard.monthly_price_id', 'price_std_monthly');

        $this->actingAs($owner)
            ->post(route('billing.checkout'), ['price_id' => 'price_hacker_fake'])
            ->assertSessionHasErrors('price_id');
    }

    public function test_active_and_grace_period_team_subscriptions_render_accurately(): void
    {
        [$owner, $team] = $this->createTeamOwner();
        config()->set('billing.plans.standard.monthly_price_id', 'price_std_monthly');

        $team->forceFill([
            'stripe_id' => 'cus_test_123',
            'pm_type' => 'visa',
            'pm_last_four' => '4242',
        ])->save();

        DB::table('subscriptions')->insert([
            'team_id' => $team->id,
            'type' => 'default',
            'stripe_id' => 'sub_test_active',
            'stripe_status' => 'active',
            'stripe_price' => 'price_std_monthly',
            'quantity' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('subscription.active', true)
                ->where('subscription.plan_name', 'Diocesan Standard')
                ->where('subscription.interval', 'Monthly')
                ->where('subscription.on_grace_period', false)
                ->where('team.pm_last_four', '4242')
            );

        // Move subscription into grace period and clear cached Eloquent relation on the in-memory user
        DB::table('subscriptions')
            ->where('stripe_id', 'sub_test_active')
            ->update(['ends_at' => now()->addDays(15)]);
        $owner->refresh();
        $owner->currentTeam->unsetRelation('subscriptions');

        $this->actingAs($owner)
            ->get(route('billing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('subscription.active', true)
                ->where('subscription.on_grace_period', true)
            );
    }

    public function test_stripe_webhook_route_bypasses_csrf(): void
    {
        $response = $this->post('/stripe/webhook', [
            'type' => 'customer.updated',
            'data' => ['object' => ['id' => 'cus_nonexistent']],
        ]);

        $this->assertNotSame(419, $response->getStatusCode());
    }
}
