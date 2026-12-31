<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TeamLogoTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_owner_can_upload_and_remove_diocesan_logo(): void
    {
        Storage::fake('public');

        $user = User::factory()->withPersonalTeam()->create();
        $team = $user->currentTeam;

        // Upload custom logo
        $file = UploadedFile::fake()->image('diocese-seal.png', 200, 200);

        $response = $this->actingAs($user)
            ->post(route('teams.logo.update', $team), ['logo' => $file]);

        $response->assertRedirect();
        $team->refresh();

        $this->assertNotNull($team->logo_path);
        Storage::disk('public')->assertExists($team->logo_path);
        $oldPath = $team->logo_path;

        // Revert to default logo
        $deleteResponse = $this->actingAs($user)
            ->delete(route('teams.logo.destroy', $team));

        $deleteResponse->assertRedirect();
        $team->refresh();

        $this->assertNull($team->logo_path);
        Storage::disk('public')->assertMissing($oldPath);
    }

    public function test_non_member_cannot_update_team_logo(): void
    {
        Storage::fake('public');

        $owner = User::factory()->withPersonalTeam()->create();
        $other = User::factory()->withPersonalTeam()->create();
        $file = UploadedFile::fake()->image('seal.png', 100, 100);

        $response = $this->actingAs($other)
            ->post(route('teams.logo.update', $owner->currentTeam), ['logo' => $file]);

        $response->assertForbidden();
    }
}
