<?php

namespace Tests\Feature;

use App\Models\ImportBatch;
use App\Models\Jurisdiction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PrivacyAndAiControlTest extends TestCase
{
    use RefreshDatabase;

    private function createTenantUser(bool $aiEnabled = false): array
    {
        $jurisdiction = Jurisdiction::factory()->create();
        $user = User::factory()->withPersonalTeam()->create();
        $user->currentTeam->forceFill([
            'jurisdiction_id' => $jurisdiction->id,
            'ai_enabled' => $aiEnabled,
        ])->save();
        $user->refresh();

        return [$user, $jurisdiction];
    }

    private function configureOllamaAi(): void
    {
        config()->set('ai_verification.driver', 'ollama');
        config()->set('ai_verification.ollama.base_url', 'https://ollama.com');
        config()->set('ai_verification.ollama.api_key', 'test-ollama-key');
        config()->set('ai_verification.ollama.model', 'gemma4:31b');
    }

    public function test_privacy_policy_and_terms_pages_render_plain_english_content(): void
    {
        $this->get('/privacy-policy')
            ->assertOk()
            ->assertSee('Diocesan Data Ownership')
            ->assertSee('AI Transparency &amp; Opt-In Pledge', false);

        $this->get('/terms-of-service')
            ->assertOk()
            ->assertSee('Terms of Service');
    }

    public function test_new_team_defaults_to_ai_disabled(): void
    {
        $user = User::factory()->withPersonalTeam()->create();

        $this->assertFalse($user->currentTeam->fresh()->ai_enabled);
    }

    public function test_team_owner_can_toggle_ai_settings_and_non_member_is_forbidden(): void
    {
        [$owner] = $this->createTenantUser(false);
        $outsider = User::factory()->withPersonalTeam()->create();
        $team = $owner->currentTeam;

        // Non-member cannot modify team AI settings
        $this->actingAs($outsider)
            ->put(route('teams.ai-settings.update', $team), ['ai_enabled' => true])
            ->assertForbidden();

        // Owner enables optional AI
        $this->actingAs($owner)
            ->put(route('teams.ai-settings.update', $team), ['ai_enabled' => true])
            ->assertRedirect();

        $this->assertTrue($team->fresh()->ai_enabled);

        // Owner disables optional AI
        $this->actingAs($owner)
            ->put(route('teams.ai-settings.update', $team), ['ai_enabled' => false])
            ->assertRedirect();

        $this->assertFalse($team->fresh()->ai_enabled);
    }

    public function test_csv_upload_does_not_call_ai_when_team_ai_is_disabled(): void
    {
        $this->configureOllamaAi();
        Http::fake();

        [$user] = $this->createTenantUser(false);
        $this->actingAs($user);

        $csv = implode("\n", [
            'First Name,Last Name,Email,CustomCol',
            'SecretPastorName,Doe,secret.pastor@diocese.example,Alpha',
        ]);
        $file = UploadedFile::fake()->createWithContent('clergy.csv', $csv);

        $response = $this->post(route('imports.store'), [
            'entity_type' => 'contact',
            'source_type' => 'csv',
            'file' => $file,
            'use_ai_headers' => true,
        ]);

        $batch = ImportBatch::firstOrFail();
        $response->assertRedirect(route('imports.show', $batch));
        $this->assertFalse($batch->ai_used);

        Http::assertNothingSent();
    }

    public function test_csv_upload_with_opt_in_ai_sends_headers_only_and_zero_row_pii(): void
    {
        $this->configureOllamaAi();
        Http::fake([
            'https://ollama.com/api/chat' => Http::response([
                'message' => [
                    'role' => 'assistant',
                    'content' => '{"CustomCol":"notes"}',
                ],
            ], 200),
        ]);

        [$user] = $this->createTenantUser(true);
        $this->actingAs($user);

        $csv = implode("\n", [
            'First Name,Last Name,Email,CustomCol',
            'SecretPastorName,Doe,secret.pastor@diocese.example,PrivateNote123',
        ]);
        $file = UploadedFile::fake()->createWithContent('clergy.csv', $csv);

        $response = $this->post(route('imports.store'), [
            'entity_type' => 'contact',
            'source_type' => 'csv',
            'file' => $file,
            'use_ai_headers' => true,
        ]);

        $batch = ImportBatch::firstOrFail();
        $response->assertRedirect(route('imports.show', $batch));
        $this->assertTrue($batch->ai_used);

        Http::assertSent(function ($request) {
            $body = $request->body();

            return str_contains($body, 'CustomCol')
                && ! str_contains($body, 'SecretPastorName')
                && ! str_contains($body, 'secret.pastor@diocese.example')
                && ! str_contains($body, 'PrivateNote123');
        });
    }

    public function test_paste_text_import_is_blocked_when_team_ai_is_disabled(): void
    {
        $this->configureOllamaAi();
        Http::fake();

        [$user] = $this->createTenantUser(false);
        $this->actingAs($user);

        $response = $this->post(route('imports.store'), [
            'entity_type' => 'contact',
            'source_type' => 'paste',
            'text' => 'Fr. John Doe, St. Jude Parish, john@stjude.example',
        ]);

        $response->assertSessionHasErrors('file');
        $this->assertDatabaseCount('import_batches', 0);

        Http::assertNothingSent();
    }

    public function test_missing_ollama_api_key_keeps_imports_screen_and_local_uploads_working(): void
    {
        config()->set('ai_verification.driver', 'ollama');
        config()->set('ai_verification.ollama.base_url', 'https://ollama.com');
        config()->set('ai_verification.ollama.api_key', null);
        config()->set('ai_verification.ollama.model', 'gemma4:31b');
        Http::fake();

        [$user] = $this->createTenantUser(true);
        $this->actingAs($user);

        // Import screens must render even though AI is not configured server-side.
        $this->get(route('imports.index'))->assertOk();

        // Local spreadsheet upload still stages rows, with AI skipped.
        $csv = implode("\n", [
            'First Name,Last Name,Email,CustomCol',
            'Jane,Doe,jane.doe@diocese.example,Alpha',
        ]);
        $file = UploadedFile::fake()->createWithContent('clergy.csv', $csv);

        $response = $this->post(route('imports.store'), [
            'entity_type' => 'contact',
            'source_type' => 'csv',
            'file' => $file,
            'use_ai_headers' => true,
        ]);

        $batch = ImportBatch::firstOrFail();
        $response->assertRedirect(route('imports.show', $batch));
        $this->assertFalse($batch->ai_used);
        $this->assertSame(1, $batch->total_rows);

        // Existing batch review screen still loads.
        $this->get(route('imports.show', $batch))->assertOk();

        // AI-only paste path fails gracefully with a form error, not a 500.
        $paste = $this->post(route('imports.store'), [
            'entity_type' => 'contact',
            'source_type' => 'paste',
            'text' => 'Fr. John Doe, St. Jude Parish, john@stjude.example',
        ]);
        $paste->assertSessionHasErrors('file');

        Http::assertNothingSent();
    }

    public function test_demo_mode_disables_ai_even_when_the_server_has_a_key_and_a_tenant_opted_in(): void
    {
        $this->configureOllamaAi();
        config()->set('demo.enabled', true);
        Http::fake();

        [$user] = $this->createTenantUser(true);
        $this->actingAs($user);

        $this->get(route('imports.index'))->assertOk();

        $response = $this->post(route('imports.store'), [
            'entity_type' => 'contact',
            'source_type' => 'paste',
            'text' => 'Fr. John Doe, St. Jude Parish, john@stjude.example',
        ]);

        $response->assertSessionHasErrors('file');
        $this->assertDatabaseCount('import_batches', 0);
        Http::assertNothingSent();
    }
}
