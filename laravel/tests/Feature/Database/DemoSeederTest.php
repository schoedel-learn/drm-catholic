<?php

namespace Tests\Feature\Database;

use App\Models\CalendarEvent;
use App\Models\Clergy;
use App\Models\ClergyAssignment;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\Jurisdiction;
use App\Models\LiturgicalCalendarEvent;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_demo_database_seed_creates_the_documented_local_user(): void
    {
        config(['demo.enabled' => false]);

        $this->seed(DatabaseSeeder::class);

        $user = User::query()->sole();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertTrue(Hash::check('password', $user->password));
        $this->assertNotNull($user->personalTeam());
    }

    public function test_demo_database_seed_creates_deterministic_sample_data(): void
    {
        config([
            'demo.enabled' => true,
            'demo.user_password' => 'demo-test-password',
        ]);

        $this->seed(DatabaseSeeder::class);

        $user = User::query()->sole();

        $this->assertSame('Demo User', $user->name);
        $this->assertSame('demo@example.invalid', $user->email);
        $this->assertTrue(Hash::check('demo-test-password', $user->password));

        $jurisdiction = Jurisdiction::query()->sole();
        $this->assertSame('Diocese of St. Jude', $jurisdiction->name);

        $this->assertSame(5, Organization::withoutGlobalScopes()->count());
        $this->assertSame(6, Contact::withoutGlobalScopes()->count());
        $this->assertSame(3, Clergy::query()->count());
        $this->assertSame(3, ClergyAssignment::query()->count());
        $this->assertSame(3, CustomField::withoutGlobalScopes()->count());
        $this->assertSame(2, Form::withoutGlobalScopes()->count());
        $this->assertSame(2, FormSubmission::query()->count());
        $this->assertSame(4, CalendarEvent::withoutGlobalScopes()->count());
        $this->assertGreaterThan(300, LiturgicalCalendarEvent::query()->count());

        $this->assertDatabaseHas('organizations', [
            'id' => '20000000-0000-4000-8000-000000000001',
            'name' => 'Cathedral of St. Jude',
            'email' => 'office@cathedral.stjude.example.invalid',
        ]);
        $this->assertDatabaseHas('contacts', [
            'id' => '30000000-0000-4000-8000-000000000001',
            'first_name' => 'Michael',
            'last_name' => "O'Connor",
            'email' => 'fr.oconnor@cathedral.stjude.example.invalid',
        ]);
    }

    public function test_demo_database_seed_contains_no_local_preview_account_or_non_invalid_domains(): void
    {
        config([
            'demo.enabled' => true,
            'demo.user_password' => 'demo-test-password',
        ]);

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);

        $identityValues = [
            ...User::query()->pluck('email'),
            ...Jurisdiction::query()->whereNotNull('email')->pluck('email'),
            ...Jurisdiction::query()->whereNotNull('website')->pluck('website'),
            ...Contact::withoutGlobalScopes()->whereNotNull('email')->pluck('email'),
            ...Organization::withoutGlobalScopes()->whereNotNull('email')->pluck('email'),
            ...Organization::withoutGlobalScopes()->whereNotNull('website')->pluck('website'),
            ...FormSubmission::query()->whereNotNull('submitter_email')->pluck('submitter_email'),
        ];

        foreach ($identityValues as $identityValue) {
            $domain = str_contains($identityValue, '@')
                ? substr(strrchr($identityValue, '@'), 1)
                : parse_url($identityValue, PHP_URL_HOST);

            $this->assertIsString($domain);
            $this->assertStringEndsWith('.invalid', $domain);
        }
    }

    public function test_demo_database_seed_fails_when_the_demo_password_is_missing(): void
    {
        config([
            'demo.enabled' => true,
            'demo.user_password' => null,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('DEMO_USER_PASSWORD is required when demo mode is enabled.');

        $this->seed(DatabaseSeeder::class);
    }
}
