<?php

namespace Tests\Feature;

use App\Models\Clergy;
use App\Models\Contact;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\ImportBatch;
use App\Models\Jurisdiction;
use App\Models\Organization;
use App\Models\RoleDefinition;
use App\Models\User;
use App\Models\VerificationFlag;
use App\Services\DataImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BatchThreeScaleAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function createTenantUser(string $role = 'admin'): array
    {
        $jurisdiction = Jurisdiction::factory()->create();
        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->currentTeam;
        $team->forceFill(['jurisdiction_id' => $jurisdiction->id])->save();

        if ($role !== 'admin') {
            $member = User::factory()->create();
            $team->users()->attach($member, ['role' => $role]);
            $member->switchTeam($team);

            return [$member->fresh(), $jurisdiction, $team->fresh()];
        }

        return [$owner->fresh(), $jurisdiction, $team->fresh()];
    }

    public function test_import_and_verification_policies_enforce_permissions_and_tenant_isolation(): void
    {
        [$adminA, $dioceseA] = $this->createTenantUser('admin');
        [$adminB] = $this->createTenantUser('admin');

        $batchA = ImportBatch::create([
            'jurisdiction_id' => $dioceseA->id,
            'created_by' => $adminA->id,
            'entity_type' => ImportBatch::ENTITY_CONTACT,
            'source_type' => 'csv',
            'filename' => 'contacts.csv',
            'status' => ImportBatch::STATUS_REVIEW,
        ]);

        $flagA = VerificationFlag::create([
            'jurisdiction_id' => $dioceseA->id,
            'subject_type' => 'contact',
            'subject_id' => '00000000-0000-0000-0000-000000000001',
            'subject_label' => 'Test Person',
            'field_name' => 'phone',
            'current_value' => '111',
            'suggested_value' => '222',
            'status' => VerificationFlag::STATUS_PENDING,
        ]);

        // Authorized admin in A succeeds
        $this->actingAs($adminA)->get(route('imports.index'))->assertOk();
        $this->actingAs($adminA)->get(route('imports.show', $batchA))->assertOk();
        $this->actingAs($adminA)->get(route('verifications.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('counts.pending', 1)
                ->where('counts.approved', 0)
                ->where('counts.dismissed', 0));

        // Cross-tenant admin B blocked with 404 (prevents cross-tenant ID enumeration)
        $this->actingAs($adminB)->get(route('imports.show', $batchA))->assertStatus(404);
        $this->actingAs($adminB)->delete(route('imports.destroy', $batchA))->assertStatus(404);
        $this->actingAs($adminB)->post(route('verifications.approve', $flagA))->assertNotFound();
        $this->actingAs($adminB)->post(route('verifications.dismiss', $flagA))->assertNotFound();
    }

    public function test_global_search_supports_organizations_clergy_and_exclude_clergy(): void
    {
        [$user, $diocese] = $this->createTenantUser();

        $org = Organization::create([
            'jurisdiction_id' => $diocese->id,
            'name' => 'St. Cecilia Parish',
            'address' => ['city' => 'Austin', 'state' => 'TX'],
        ]);
        Organization::create([
            'jurisdiction_id' => $diocese->id,
            'name' => 'St. Mark Mission',
            'address' => ['city' => 'Denver', 'state' => 'CO'],
        ]);

        $priestContact = Contact::create([
            'owner_jurisdiction_id' => $diocese->id,
            'first_name' => 'Thomas',
            'last_name' => 'Aquinas',
            'role' => 'Pastor',
            'organization_id' => $org->id,
        ]);
        Clergy::create([
            'contact_id' => $priestContact->id,
            'status' => Clergy::STATUS_ACTIVE,
            'ordination_type' => Clergy::ORDINATION_PRIEST,
        ]);

        $layContact = Contact::create([
            'owner_jurisdiction_id' => $diocese->id,
            'first_name' => 'Catherine',
            'last_name' => 'Siena',
            'role' => 'Catechist',
        ]);

        $this->actingAs($user)
            ->getJson('/api/search?type=organizations&q=cecilia')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $org->id);

        $this->actingAs($user)
            ->getJson('/api/search?type=clergy&q=aquinas')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.title', 'Thomas Aquinas');

        $this->actingAs($user)
            ->getJson('/api/search?type=contacts&exclude=clergy&q=')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $layContact->id);

        // Organization index SQL states extraction
        $this->actingAs($user)
            ->get(route('organizations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('states', ['CO', 'TX']));
    }

    public function test_form_show_paginates_submissions(): void
    {
        [$user, $diocese] = $this->createTenantUser();

        $form = Form::create([
            'jurisdiction_id' => $diocese->id,
            'name' => 'Large Intake Form',
            'entity_type' => 'contact',
            'fields' => ['phone'],
            'token' => 'large-intake-token',
            'is_active' => true,
        ]);

        for ($i = 1; $i <= 30; $i++) {
            FormSubmission::create([
                'form_id' => $form->id,
                'submitter_name' => "Person {$i}",
                'submitter_email' => "p{$i}@example.invalid",
                'data' => ['phone' => "555-00{$i}"],
                'submitted_at' => now()->subMinutes($i),
                'review_status' => $i <= 3 ? FormSubmission::REVIEW_PENDING : FormSubmission::REVIEW_APPLIED,
            ]);
        }

        $this->actingAs($user)
            ->get(route('form-builder.show', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Forms/Show')
                ->has('submissions.data', 25)
                ->where('submissions.total', 30)
                ->where('pendingReviewCount', 3));
    }

    public function test_data_import_batches_duplicates_and_parses_non_sheet1_xlsx_with_serial_dates(): void
    {
        [$user, $diocese] = $this->createTenantUser();

        Contact::create([
            'owner_jurisdiction_id' => $diocese->id,
            'first_name' => 'Existing',
            'last_name' => 'Person',
            'role' => 'Staff',
            'email' => 'existing@example.invalid',
        ]);

        // Build a minimal valid .xlsx where the FIRST worksheet is sheet2.xml and contains Excel serial date 44197 (2021-01-01)
        $tmpPath = tempnam(sys_get_temp_dir(), 'drm_xlsx_').'.xlsx';
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($tmpPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="ClergyList" sheetId="1" r:id="rIdCustom2"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rIdCustom2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cellXfs count="2"><xf numFmtId="0"/><xf numFmtId="14"/></cellXfs></styleSheet>');
        $zip->addFromString('xl/worksheets/sheet2.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="inlineStr"><is><t>First Name</t></is></c><c r="B1" t="inlineStr"><is><t>Last Name</t></is></c><c r="C1" t="inlineStr"><is><t>Email</t></is></c><c r="D1" t="inlineStr"><is><t>Ordination Date</t></is></c></row>'
            .'<row r="2"><c r="A2" t="inlineStr"><is><t>Existing</t></is></c><c r="B2" t="inlineStr"><is><t>Person</t></is></c><c r="C2" t="inlineStr"><is><t>existing@example.invalid</t></is></c><c r="D2" s="1"><v>44197</v></c></row>'
            .'<row r="3"><c r="A3" t="inlineStr"><is><t>New</t></is></c><c r="B3" t="inlineStr"><is><t>Deacon</t></is></c><c r="C3" t="inlineStr"><is><t>new.deacon@example.invalid</t></is></c><c r="D3" s="1"><v>44562</v></c></row>'
            .'</sheetData></worksheet>');
        $zip->close();

        try {
            $upload = new UploadedFile($tmpPath, 'clergy_directory.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
            $this->actingAs($user);
            $batch = app(DataImportService::class)->stageCsvUpload($upload, ImportBatch::ENTITY_CONTACT, $user->id, $diocese->id);

            $this->assertSame('xlsx', $batch->source_type);
            $this->assertSame(2, $batch->total_rows);
            $this->assertSame(1, $batch->duplicate_rows);
            $this->assertSame(1, $batch->ready_rows);

            $rows = $batch->rows()->orderBy('row_number')->get();
            $this->assertSame('duplicate', $rows[0]->status);
            $this->assertSame('2021-01-01', $rows[0]->raw_data['Ordination Date']);
            $this->assertSame('ready', $rows[1]->status);
            $this->assertSame('2022-01-01', $rows[1]->raw_data['Ordination Date']);
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_consolidated_counts_on_roles_and_jurisdictions(): void
    {
        [$user, $diocese] = $this->createTenantUser();

        RoleDefinition::create([
            'slug' => 'system_pastor',
            'common_name' => 'Pastor',
            'category' => RoleDefinition::CATEGORY_PARISH,
            'scope' => RoleDefinition::SCOPE_DIOCESAN,
            'is_system' => true,
            'is_active' => true,
        ]);
        RoleDefinition::create([
            'jurisdiction_id' => $diocese->id,
            'slug' => 'custom_liaison',
            'common_name' => 'Custom Liaison',
            'category' => RoleDefinition::CATEGORY_DUAL_ORG,
            'scope' => RoleDefinition::SCOPE_DUAL_ORG,
            'is_system' => false,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('roles.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('counts.total', 2)
                ->where('counts.diocesan', 1)
                ->where('counts.dual_org', 1)
                ->where('counts.custom', 1));

        $this->actingAs($user)
            ->get(route('jurisdictions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('counts.total', 1));
    }
}
