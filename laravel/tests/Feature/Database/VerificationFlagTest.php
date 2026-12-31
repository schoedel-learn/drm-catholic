<?php

namespace Tests\Feature\Database;

use App\Models\Jurisdiction;
use App\Models\User;
use App\Models\VerificationFlag;
use App\Services\WebsiteVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VerificationFlagTest extends TestCase
{
    use RefreshDatabase;

    public function test_diff_creates_pending_flags_and_skips_matching_or_duplicate_values(): void
    {
        $jurisdiction = Jurisdiction::factory()->create([
            'name' => 'Diocese of Dallas',
            'phone' => '214-528-2240',
            'bishop' => 'Old Bishop Name',
        ]);

        $service = new WebsiteVerificationService;

        $flags = $service->diffJurisdiction($jurisdiction, [
            'phone' => '214-528-2240', // matches — should be skipped
            'bishop' => 'Most Rev. Edward J. Burns',
            'secondary_email' => 'info@cathdal.org',
        ], sourceUrl: 'https://cathdal.org', evidenceSnippet: 'Leadership directory', confidence: 92);

        $this->assertCount(2, $flags);

        // Re-running with identical values should not duplicate pending flags
        $duplicateRun = $service->diffJurisdiction($jurisdiction, [
            'bishop' => 'Most Rev. Edward J. Burns',
            'secondary_email' => 'info@cathdal.org',
        ]);

        $this->assertCount(0, $duplicateRun);
        $this->assertSame(2, VerificationFlag::pending()->count());
    }

    public function test_approving_flag_updates_target_record_and_dismiss_leaves_it_unchanged(): void
    {
        $reviewer = User::factory()->create();
        $jurisdiction = Jurisdiction::factory()->create([
            'bishop' => 'Old Bishop Name',
            'email' => 'old@example.org',
        ]);

        $service = new WebsiteVerificationService;
        $flags = $service->diffJurisdiction($jurisdiction, [
            'bishop' => 'New Bishop Name',
            'email' => 'wrong@example.org',
        ]);

        $bishopFlag = collect($flags)->firstWhere('field_name', 'bishop');
        $emailFlag = collect($flags)->firstWhere('field_name', 'email');

        $bishopFlag->approveAndApply($reviewer);
        $emailFlag->dismiss($reviewer);

        $jurisdiction->refresh();

        $this->assertSame('New Bishop Name', $jurisdiction->bishop);
        $this->assertSame('old@example.org', $jurisdiction->email);
        $this->assertSame(VerificationFlag::STATUS_APPROVED, $bishopFlag->fresh()->status);
        $this->assertSame($reviewer->id, $bishopFlag->fresh()->reviewed_by);
        $this->assertSame(VerificationFlag::STATUS_DISMISSED, $emailFlag->fresh()->status);
    }
}
