<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Form;
use App\Models\Jurisdiction;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicFormSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private function createTenantUser(string $role = 'admin'): array
    {
        $jurisdiction = Jurisdiction::factory()->create();
        $user = User::factory()->withPersonalTeam()->create();
        $team = $user->currentTeam;
        $team->forceFill(['jurisdiction_id' => $jurisdiction->id])->save();

        if ($role !== 'admin') {
            $member = User::factory()->create();
            $team->users()->attach($member, ['role' => $role]);
            $member->switchTeam($team);

            return [$member, $jurisdiction, $team];
        }

        return [$user, $jurisdiction, $team];
    }

    public function test_can_submit_contact_form_and_create_contact(): void
    {
        $diocese = Jurisdiction::factory()->create();
        $form = Form::create([
            'jurisdiction_id' => $diocese->id,
            'name' => 'New Contact Form',
            'entity_type' => 'contact',
            'fields' => ['phone'],
            'token' => 'test-token-123',
            'is_active' => true,
        ]);

        $response = $this->post(route('public-form.submit', $form->token), [
            'submitter_email' => 'john.doe@example.com',
            'submitter_name' => 'John Doe',
            'data' => [
                'phone' => '555-0199',
            ],
        ]);

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PublicForm/ThankYou')
                ->where('formName', 'New Contact Form'));

        $this->assertDatabaseHas('form_submissions', [
            'form_id' => $form->id,
            'submitter_email' => 'john.doe@example.com',
        ]);

        $this->assertDatabaseHas('contacts', [
            'jurisdiction_id' => $diocese->id,
            'email' => 'john.doe@example.com',
            'first_name' => 'John',
            'last_name' => 'Doe',
            'phone' => '555-0199',
        ]);

        $contact = Contact::withoutGlobalScopes()->where('email', 'john.doe@example.com')->first();
        $this->assertNotNull($contact, 'Contact was not created');
        $this->assertDatabaseHas('form_submissions', [
            'entity_id' => $contact->id,
        ]);
    }

    public function test_can_submit_contact_form_and_update_existing_contact(): void
    {
        $diocese = Jurisdiction::factory()->create();
        $existingContact = Contact::create([
            'jurisdiction_id' => $diocese->id,
            'owner_jurisdiction_id' => $diocese->id,
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'role' => 'parishioner',
            'email' => 'jane.doe@example.com',
        ]);

        $form = Form::create([
            'jurisdiction_id' => $diocese->id,
            'name' => 'Update Info Form',
            'entity_type' => 'contact',
            'fields' => ['phone'],
            'token' => 'test-token-456',
            'is_active' => true,
        ]);

        $this->post(route('public-form.submit', $form->token), [
            'submitter_email' => 'jane.doe@example.com',
            'submitter_name' => 'Jane Updated',
            'data' => [
                'phone' => '555-9999',
            ],
        ])->assertOk();

        $this->assertDatabaseHas('contacts', [
            'id' => $existingContact->id,
            'email' => 'jane.doe@example.com',
            'phone' => '555-9999',
        ]);
    }

    public function test_public_form_show_renders_resolved_fields_and_expired_states(): void
    {
        $diocese = Jurisdiction::factory()->create();
        CustomField::withoutGlobalScopes()->create([
            'jurisdiction_id' => $diocese->id,
            'entity_type' => 'contact',
            'key' => 'preferred_language',
            'label' => 'Preferred Language',
            'type' => 'select',
            'options' => ['English', 'Spanish'],
            'required' => false,
            'order' => 1,
        ]);

        $activeForm = Form::create([
            'jurisdiction_id' => $diocese->id,
            'name' => 'Active Contact Form',
            'entity_type' => 'contact',
            'fields' => ['phone', 'preferred_language'],
            'token' => 'active-form-token',
            'is_active' => true,
        ]);

        $this->get(route('public-form.show', $activeForm->token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PublicForm/Show')
                ->where('form.name', 'Active Contact Form')
                ->has('fields', 2)
                ->where('fields.0.key', 'phone')
                ->where('fields.1.key', 'preferred_language'));

        $inactiveForm = Form::create([
            'jurisdiction_id' => $diocese->id,
            'name' => 'Inactive Form',
            'entity_type' => 'contact',
            'fields' => ['phone'],
            'token' => 'inactive-form-token',
            'is_active' => false,
        ]);

        $this->get(route('public-form.show', $inactiveForm->token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PublicForm/Expired')
                ->where('message', 'This form is no longer accepting responses.'));

        $expiredForm = Form::create([
            'jurisdiction_id' => $diocese->id,
            'name' => 'Expired Form',
            'entity_type' => 'contact',
            'fields' => ['phone'],
            'token' => 'expired-form-token',
            'is_active' => true,
            'expires_at' => now()->subDay(),
        ]);

        $this->get(route('public-form.show', $expiredForm->token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PublicForm/Expired')
                ->where('message', 'This form has expired.'));
    }

    public function test_blank_optional_fields_do_not_overwrite_existing_values_and_extra_keys_are_ignored(): void
    {
        $diocese = Jurisdiction::factory()->create();
        $contact = Contact::create([
            'jurisdiction_id' => $diocese->id,
            'owner_jurisdiction_id' => $diocese->id,
            'first_name' => 'Maria',
            'last_name' => 'Lopez',
            'role' => 'Coordinator',
            'email' => 'maria@example.com',
            'phone' => '555-2222',
            'custom_data' => ['preferred_language' => 'Spanish'],
        ]);

        $form = Form::create([
            'jurisdiction_id' => $diocese->id,
            'name' => 'Partial Update Form',
            'entity_type' => 'contact',
            'fields' => ['first_name', 'phone'],
            'token' => 'partial-update-token',
            'is_active' => true,
        ]);

        $this->post(route('public-form.submit', $form->token), [
            'submitter_email' => 'maria@example.com',
            'submitter_name' => 'Maria Lopez',
            'data' => [
                'first_name' => '',
                'phone' => '',
                'injected_key' => 'malicious-value',
            ],
        ])->assertOk();

        $contact->refresh();
        $this->assertSame('Maria', $contact->first_name);
        $this->assertSame('555-2222', $contact->phone);
        $this->assertSame(['preferred_language' => 'Spanish'], $contact->custom_data);

        $submission = $form->submissions()->firstOrFail();
        $this->assertArrayNotHasKey('injected_key', $submission->data);
    }

    public function test_organization_form_creates_and_updates_organization_with_custom_fields(): void
    {
        $diocese = Jurisdiction::factory()->create();
        CustomField::withoutGlobalScopes()->create([
            'jurisdiction_id' => $diocese->id,
            'entity_type' => 'organization',
            'key' => 'mass_attendance',
            'label' => 'Weekend Mass Attendance',
            'type' => 'number',
            'required' => false,
            'order' => 1,
        ]);

        $form = Form::create([
            'jurisdiction_id' => $diocese->id,
            'name' => 'Parish Directory Update',
            'entity_type' => 'organization',
            'fields' => ['name', 'phone', 'website', 'mass_attendance'],
            'token' => 'org-form-token',
            'is_active' => true,
        ]);

        $this->post(route('public-form.submit', $form->token), [
            'submitter_email' => 'office@stmark.example.com',
            'submitter_name' => 'Parish Secretary',
            'data' => [
                'name' => 'St. Mark Parish',
                'phone' => '555-1000',
                'website' => 'https://stmark.example.com',
                'mass_attendance' => '850',
            ],
        ])->assertOk();

        $org = Organization::withoutGlobalScopes()
            ->where('jurisdiction_id', $diocese->id)
            ->where('email', 'office@stmark.example.com')
            ->firstOrFail();

        $this->assertSame('St. Mark Parish', $org->name);
        $this->assertSame('555-1000', $org->phone);
        $this->assertSame('https://stmark.example.com', $org->website);
        $this->assertSame('850', $org->custom_data['mass_attendance']);

        $this->post(route('public-form.submit', $form->token), [
            'submitter_email' => 'office@stmark.example.com',
            'submitter_name' => 'Parish Secretary',
            'data' => [
                'name' => '',
                'phone' => '555-2000',
                'website' => '',
                'mass_attendance' => '910',
            ],
        ])->assertOk();

        $org->refresh();
        $this->assertSame('St. Mark Parish', $org->name);
        $this->assertSame('555-2000', $org->phone);
        $this->assertSame('https://stmark.example.com', $org->website);
        $this->assertSame('910', $org->custom_data['mass_attendance']);
    }

    public function test_cross_tenant_authenticated_user_can_submit_another_dioceses_public_form(): void
    {
        [$userB] = $this->createTenantUser();
        $dioceseA = Jurisdiction::factory()->create();

        $formA = Form::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'name' => 'Diocese A Public Form',
            'entity_type' => 'contact',
            'fields' => ['phone'],
            'token' => 'diocese-a-public-token',
            'is_active' => true,
        ]);

        $this->actingAs($userB)
            ->post(route('public-form.submit', $formA->token), [
                'submitter_email' => 'visitor@example.com',
                'submitter_name' => 'Cross Tenant Visitor',
                'data' => ['phone' => '555-3333'],
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PublicForm/ThankYou')
                ->where('formName', 'Diocese A Public Form'));

        $this->assertDatabaseHas('contacts', [
            'owner_jurisdiction_id' => $dioceseA->id,
            'jurisdiction_id' => $dioceseA->id,
            'email' => 'visitor@example.com',
            'phone' => '555-3333',
        ]);
    }

    public function test_required_custom_fields_honeypot_and_rate_limiting_work(): void
    {
        $diocese = Jurisdiction::factory()->create();
        CustomField::withoutGlobalScopes()->create([
            'jurisdiction_id' => $diocese->id,
            'entity_type' => 'contact',
            'key' => 'consent_checked',
            'label' => 'Consent',
            'type' => 'checkbox',
            'required' => true,
            'order' => 1,
        ]);
        CustomField::withoutGlobalScopes()->create([
            'jurisdiction_id' => $diocese->id,
            'entity_type' => 'contact',
            'key' => 'parish_code',
            'label' => 'Parish Code',
            'type' => 'text',
            'required' => true,
            'order' => 2,
        ]);

        $form = Form::create([
            'jurisdiction_id' => $diocese->id,
            'name' => 'Validated Form',
            'entity_type' => 'contact',
            'fields' => ['consent_checked', 'parish_code'],
            'token' => 'validated-form-token',
            'is_active' => true,
        ]);

        // Required custom field validation
        $this->post(route('public-form.submit', $form->token), [
            'submitter_email' => 'missing@example.com',
            'submitter_name' => 'Missing Fields',
            'data' => [
                'consent_checked' => false,
                'parish_code' => '',
            ],
        ])->assertSessionHasErrors(['data.consent_checked', 'data.parish_code']);

        // Honeypot silently succeeds without creating submission or contact
        $this->post(route('public-form.submit', $form->token), [
            'submitter_email' => 'bot@example.com',
            'submitter_name' => 'Spam Bot',
            'website_url' => 'https://spam.example.com',
            'data' => [
                'consent_checked' => true,
                'parish_code' => 'P100',
            ],
        ])->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('PublicForm/ThankYou'));

        $this->assertDatabaseMissing('form_submissions', ['submitter_email' => 'bot@example.com']);
        $this->assertDatabaseMissing('contacts', ['email' => 'bot@example.com']);

        // Rate limit blocks the 11th submission from the same IP
        RateLimiter::clear('form-submit:127.0.0.1');
        for ($i = 1; $i <= 10; $i++) {
            $this->post(route('public-form.submit', $form->token), [
                'submitter_email' => "user{$i}@example.com",
                'submitter_name' => "User {$i}",
                'data' => [
                    'consent_checked' => true,
                    'parish_code' => 'P100',
                ],
            ])->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('PublicForm/ThankYou'));
        }

        $this->post(route('public-form.submit', $form->token), [
            'submitter_email' => 'user11@example.com',
            'submitter_name' => 'User 11',
            'data' => [
                'consent_checked' => true,
                'parish_code' => 'P100',
            ],
        ])->assertSessionHasErrors(['form']);
    }

    public function test_form_builder_enforces_tenant_isolation(): void
    {
        [$userA, $dioceseA] = $this->createTenantUser();
        [$userB] = $this->createTenantUser();

        $formA = Form::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'name' => 'Diocese A Private Form',
            'entity_type' => 'contact',
            'fields' => ['phone'],
            'token' => 'diocese-a-private-token',
            'is_active' => true,
        ]);

        $this->actingAs($userB)
            ->get(route('form-builder.show', $formA))
            ->assertNotFound();

        $this->actingAs($userB)
            ->post(route('form-builder.toggle', $formA))
            ->assertNotFound();

        $this->actingAs($userB)
            ->delete(route('form-builder.destroy', $formA))
            ->assertNotFound();

        $this->assertTrue($formA->fresh()->is_active);
        $this->actingAs($userA)
            ->get(route('form-builder.show', $formA))
            ->assertOk();
    }
}
