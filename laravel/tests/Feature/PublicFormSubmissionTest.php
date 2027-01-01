<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\ContactPosition;
use App\Models\CustomField;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\Jurisdiction;
use App\Models\Organization;
use App\Models\RoleDefinition;
use App\Models\User;
use App\Models\VerificationFlag;
use Database\Seeders\RoleDefinitionSeeder;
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

        // Rate limit blocks the 31st submission per form per IP, without blocking another form
        $rateKey = 'form-submit:'.$form->id.':127.0.0.1';
        RateLimiter::clear($rateKey);
        for ($i = 1; $i <= 30; $i++) {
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
            'submitter_email' => 'user31@example.com',
            'submitter_name' => 'User 31',
            'data' => [
                'consent_checked' => true,
                'parish_code' => 'P100',
            ],
        ])->assertSessionHasErrors(['form']);

        // Second form from same IP is NOT blocked
        $otherForm = Form::create([
            'jurisdiction_id' => $diocese->id,
            'name' => 'Other Form',
            'entity_type' => 'contact',
            'fields' => ['parish_code'],
            'token' => 'other-form-token',
            'is_active' => true,
        ]);
        RateLimiter::clear('form-submit:'.$otherForm->id.':127.0.0.1');
        $this->post(route('public-form.submit', $otherForm->token), [
            'submitter_email' => 'other@example.com',
            'submitter_name' => 'Other User',
            'data' => ['parish_code' => 'P200'],
        ])->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('PublicForm/ThankYou'));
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

    public function test_contact_form_with_parish_and_role_creates_contact_position_and_rejects_cross_tenant_org(): void
    {
        $this->seed(RoleDefinitionSeeder::class);

        $dioceseA = Jurisdiction::factory()->create();
        $dioceseB = Jurisdiction::factory()->create();

        $parishA = Organization::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'name' => 'St. Joseph Parish',
        ]);
        $parishB = Organization::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseB->id,
            'name' => 'Foreign Parish',
        ]);
        $role = RoleDefinition::system()->where('slug', 'parish_dre')->firstOrFail();

        $form = Form::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'name' => 'Ministry Roster Update',
            'entity_type' => 'contact',
            'fields' => ['phone', 'organization_id', 'role_definition_id'],
            'token' => 'parish-role-token',
            'is_active' => true,
        ]);

        // Public form resolves Parish and Role dropdown data
        $this->get(route('public-form.show', $form->token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PublicForm/Show')
                ->where('fields.1.type', 'entity_select')
                ->where('fields.1.options.0.value', $parishA->id)
                ->where('fields.2.type', 'role_select')
                ->has('fields.2.groups'));

        // Cross-tenant organization_id must fail validation
        $this->post(route('public-form.submit', $form->token), [
            'submitter_email' => 'dre@example.com',
            'submitter_name' => 'Claire Thomas',
            'data' => [
                'phone' => '555-4000',
                'organization_id' => $parishB->id,
                'role_definition_id' => $role->id,
            ],
        ])->assertSessionHasErrors(['data.organization_id']);

        // Valid parish and role create Contact + active ContactPosition
        $this->post(route('public-form.submit', $form->token), [
            'submitter_email' => 'dre@example.com',
            'submitter_name' => 'Claire Thomas',
            'data' => [
                'phone' => '555-4000',
                'organization_id' => $parishA->id,
                'role_definition_id' => $role->id,
            ],
        ])->assertOk();

        $contact = Contact::withoutGlobalScopes()
            ->where('owner_jurisdiction_id', $dioceseA->id)
            ->where('email', 'dre@example.com')
            ->firstOrFail();

        $this->assertSame($parishA->id, $contact->organization_id);
        $this->assertSame($role->common_name, $contact->role);

        $this->assertDatabaseHas('contact_positions', [
            'contact_id' => $contact->id,
            'organization_id' => $parishA->id,
            'role_definition_id' => $role->id,
            'status' => ContactPosition::STATUS_ACTIVE,
        ]);
    }

    public function test_review_mode_queues_new_contact_until_approved_or_dismissed(): void
    {
        $this->seed(RoleDefinitionSeeder::class);
        [$admin, $diocese] = $this->createTenantUser();

        $parish = Organization::withoutGlobalScopes()->create([
            'jurisdiction_id' => $diocese->id,
            'name' => 'Sacred Heart Parish',
        ]);
        $role = RoleDefinition::system()->where('slug', 'parish_volunteer')->firstOrFail();

        $form = Form::withoutGlobalScopes()->create([
            'jurisdiction_id' => $diocese->id,
            'name' => 'Volunteer Intake',
            'entity_type' => 'contact',
            'fields' => ['phone', 'organization_id', 'role_definition_id'],
            'token' => 'review-new-contact-token',
            'is_active' => true,
            'requires_review' => true,
        ]);

        // Submit new contact #1 -> approve
        $this->post(route('public-form.submit', $form->token), [
            'submitter_email' => 'new-volunteer@example.com',
            'submitter_name' => 'Sam Volunteer',
            'data' => [
                'phone' => '555-7777',
                'organization_id' => $parish->id,
                'role_definition_id' => $role->id,
            ],
        ])->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PublicForm/ThankYou')
                ->where('requiresReview', true));

        $this->assertDatabaseMissing('contacts', ['email' => 'new-volunteer@example.com']);
        $submission1 = FormSubmission::where('submitter_email', 'new-volunteer@example.com')->firstOrFail();
        $this->assertSame(FormSubmission::REVIEW_PENDING, $submission1->review_status);

        $flag1 = VerificationFlag::where('subject_type', VerificationFlag::SUBJECT_FORM_SUBMISSION)
            ->where('subject_id', $submission1->id)
            ->firstOrFail();

        $this->actingAs($admin)->post(route('verifications.approve', $flag1))->assertRedirect();

        $contact = Contact::withoutGlobalScopes()
            ->where('owner_jurisdiction_id', $diocese->id)
            ->where('email', 'new-volunteer@example.com')
            ->firstOrFail();
        $this->assertSame('555-7777', $contact->phone);
        $this->assertSame($parish->id, $contact->organization_id);
        $this->assertSame(FormSubmission::REVIEW_APPROVED, $submission1->fresh()->review_status);
        $this->assertDatabaseHas('contact_positions', [
            'contact_id' => $contact->id,
            'organization_id' => $parish->id,
            'role_definition_id' => $role->id,
        ]);

        // Submit new contact #2 -> dismiss
        $this->post(route('public-form.submit', $form->token), [
            'submitter_email' => 'dismiss-me@example.com',
            'submitter_name' => 'Dismissed User',
            'data' => ['phone' => '555-8888'],
        ])->assertOk();

        $submission2 = FormSubmission::where('submitter_email', 'dismiss-me@example.com')->firstOrFail();
        $flag2 = VerificationFlag::where('subject_type', VerificationFlag::SUBJECT_FORM_SUBMISSION)
            ->where('subject_id', $submission2->id)
            ->firstOrFail();

        $this->actingAs($admin)->post(route('verifications.dismiss', $flag2))->assertRedirect();

        $this->assertDatabaseMissing('contacts', ['email' => 'dismiss-me@example.com']);
        $this->assertSame(FormSubmission::REVIEW_DISMISSED, $submission2->fresh()->review_status);
    }

    public function test_review_mode_queues_existing_contact_field_diffs_and_enforces_tenant_isolation(): void
    {
        $this->seed(RoleDefinitionSeeder::class);
        [$adminA, $dioceseA] = $this->createTenantUser();
        [$adminB] = $this->createTenantUser();

        $parishA = Organization::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'name' => 'St. Paul Parish',
        ]);
        $role = RoleDefinition::system()->where('slug', 'parish_director_music')->firstOrFail();

        CustomField::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'entity_type' => 'contact',
            'key' => 'preferred_language',
            'label' => 'Preferred Language',
            'type' => 'text',
            'required' => false,
            'order' => 1,
        ]);

        $existing = Contact::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'owner_jurisdiction_id' => $dioceseA->id,
            'first_name' => 'Paul',
            'last_name' => 'Martin',
            'role' => 'Volunteer',
            'email' => 'paul@example.com',
            'phone' => '555-1111',
            'custom_data' => ['preferred_language' => 'English'],
        ]);

        $form = Form::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'name' => 'Contact Refresh',
            'entity_type' => 'contact',
            'fields' => ['phone', 'organization_id', 'role_definition_id', 'preferred_language'],
            'token' => 'review-existing-token',
            'is_active' => true,
            'requires_review' => true,
        ]);

        $this->post(route('public-form.submit', $form->token), [
            'submitter_email' => 'paul@example.com',
            'submitter_name' => 'Paul Martin',
            'data' => [
                'phone' => '555-9999',
                'organization_id' => $parishA->id,
                'role_definition_id' => $role->id,
                'preferred_language' => 'Spanish',
            ],
        ])->assertOk();

        // Live record remains untouched until staff approve
        $existing->refresh();
        $this->assertSame('555-1111', $existing->phone);
        $this->assertNull($existing->organization_id);
        $this->assertSame('Volunteer', $existing->role);
        $this->assertSame('English', $existing->custom_data['preferred_language']);

        $flags = VerificationFlag::where('subject_type', VerificationFlag::SUBJECT_CONTACT)
            ->where('subject_id', $existing->id)
            ->where('status', VerificationFlag::STATUS_PENDING)
            ->get();
        $this->assertCount(4, $flags);

        // Tenant B cannot see or approve Tenant A's verification flags
        $this->actingAs($adminB)
            ->get(route('verifications.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('flags.data', 0));

        $this->actingAs($adminB)
            ->post(route('verifications.approve', $flags->first()))
            ->assertNotFound();

        // Approve all 4 flags as Tenant A (order org before role so ContactPosition is created)
        $orderedFlags = $flags->sortBy(fn (VerificationFlag $f) => $f->field_name === 'role_definition_id' ? 1 : 0);
        foreach ($orderedFlags as $flag) {
            $this->actingAs($adminA)->post(route('verifications.approve', $flag))->assertRedirect();
        }

        $existing->refresh();
        $this->assertSame('555-9999', $existing->phone);
        $this->assertSame($parishA->id, $existing->organization_id);
        $this->assertSame($role->common_name, $existing->role);
        $this->assertSame('Spanish', $existing->custom_data['preferred_language']);
        $this->assertDatabaseHas('contact_positions', [
            'contact_id' => $existing->id,
            'organization_id' => $parishA->id,
            'role_definition_id' => $role->id,
        ]);

        $submission = $form->submissions()->firstOrFail();
        $this->assertSame(FormSubmission::REVIEW_APPROVED, $submission->review_status);
    }

    public function test_csv_export_streams_resolved_labels_sanitizes_formulas_and_enforces_tenant_isolation(): void
    {
        $this->seed(RoleDefinitionSeeder::class);
        [$adminA, $dioceseA] = $this->createTenantUser();
        [$adminB] = $this->createTenantUser();

        $parish = Organization::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'name' => 'St. Luke Parish',
        ]);
        $role = RoleDefinition::system()->where('slug', 'parish_pastor')->firstOrFail();

        $form = Form::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'name' => 'Parish Export Test',
            'entity_type' => 'contact',
            'fields' => ['first_name', 'phone', 'organization_id', 'role_definition_id'],
            'token' => 'csv-export-token',
            'is_active' => true,
        ]);

        $this->post(route('public-form.submit', $form->token), [
            'submitter_email' => 'pastor@stluke.example.com',
            'submitter_name' => 'Fr. Mark',
            'data' => [
                'first_name' => '=SUM(1+1)',
                'phone' => '+1 555-0100',
                'organization_id' => $parish->id,
                'role_definition_id' => $role->id,
            ],
        ])->assertOk();

        // Cross-tenant export blocked
        $this->actingAs($adminB)
            ->get(route('form-builder.export', $form))
            ->assertNotFound();

        $response = $this->actingAs($adminA)->get(route('form-builder.export', $form));
        $response->assertOk();
        $contentType = (string) $response->headers->get('Content-Type');
        $this->assertStringContainsString('text/csv', $contentType);

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('"First Name","Phone Number","Parish / Organization","Canonical Roles / Ministries"', $csv);
        $this->assertStringContainsString("'=SUM(1+1)", $csv);
        $this->assertStringContainsString('"+1 555-0100"', $csv);
        $this->assertStringContainsString('"St. Luke Parish"', $csv);
        $this->assertStringContainsString('"St. Luke Parish",Pastor', $csv);
    }

    public function test_multi_select_roles_on_contacts_and_public_forms(): void
    {
        $this->seed(RoleDefinitionSeeder::class);
        [$admin, $diocese] = $this->createTenantUser();

        $catechist = RoleDefinition::system()->where('slug', 'parish_catechist')->firstOrFail();
        $lector = RoleDefinition::system()->where('slug', 'parish_lector')->firstOrFail();
        $acolyte = RoleDefinition::system()->where('slug', 'parish_acolyte')->firstOrFail();
        $lem = RoleDefinition::system()->where('slug', 'diocesan_lay_ecclesial_minister')->firstOrFail();

        // 1. Create unaffiliated Contact (null organization_id) with multiple roles
        $this->actingAs($admin)->post(route('contacts.store'), [
            'first_name' => 'Grace',
            'last_name' => 'Kim',
            'email' => 'grace@example.com',
            'role_definition_ids' => [$catechist->id, $lem->id],
        ])->assertRedirect(route('contacts.index'));

        $grace = Contact::withoutGlobalScopes()->where('email', 'grace@example.com')->firstOrFail();
        $this->assertNull($grace->organization_id);
        $this->assertSame(2, $grace->activePositions()->count());
        $this->assertStringContainsString('Catechist', $grace->role);
        $this->assertStringContainsString('Lay Ecclesial Minister', $grace->role);

        // Filter Contacts by role_definition_id
        $this->actingAs($admin)
            ->get(route('contacts.index', ['role_definition_id' => $catechist->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('contacts.data', 1)
                ->where('contacts.data.0.email', 'grace@example.com'));

        // Update Contact roles: remove Catechist, add Lector & Acolyte
        $this->actingAs($admin)->put(route('contacts.update', $grace), [
            'first_name' => 'Grace',
            'last_name' => 'Kim',
            'email' => 'grace@example.com',
            'role' => '',
            'role_definition_ids' => [$lector->id, $acolyte->id],
        ])->assertRedirect(route('contacts.show', $grace));

        $grace->refresh();
        $roleSlugs = $grace->activePositions()->with('roleDefinition')->get()
            ->pluck('roleDefinition.slug')->sort()->values()->all();
        $this->assertSame(['parish_acolyte', 'parish_lector'], $roleSlugs);

        // 2. Public form with multi-select role array (auto-apply) + CSV export
        $form = Form::withoutGlobalScopes()->create([
            'jurisdiction_id' => $diocese->id,
            'name' => 'Ministry Multi-Role Intake',
            'entity_type' => 'contact',
            'fields' => ['role_definition_id'],
            'token' => 'multi-role-intake-token',
            'is_active' => true,
        ]);

        $this->post(route('public-form.submit', $form->token), [
            'submitter_email' => 'multi@example.com',
            'submitter_name' => 'Luke Rivera',
            'data' => [
                'role_definition_id' => [$catechist->id, $lector->id, $acolyte->id],
            ],
        ])->assertOk();

        $luke = Contact::withoutGlobalScopes()->where('email', 'multi@example.com')->firstOrFail();
        $this->assertSame(3, $luke->activePositions()->count());
        $this->assertStringContainsString('Catechist', $luke->role);
        $this->assertStringContainsString('Lector', $luke->role);
        $this->assertStringContainsString('Acolyte', $luke->role);

        $csv = $this->actingAs($admin)
            ->get(route('form-builder.export', $form))
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Catechist', $csv);
        $this->assertStringContainsString('Lector', $csv);
        $this->assertStringContainsString('Acolyte', $csv);
    }
}
