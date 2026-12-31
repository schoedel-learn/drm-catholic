<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Jurisdiction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class DataImportTest extends TestCase
{
    use RefreshDatabase;

    private function createTenantUser(): array
    {
        $jurisdiction = Jurisdiction::factory()->create();
        $user = User::factory()->withPersonalTeam()->create();
        $user->currentTeam->forceFill(['jurisdiction_id' => $jurisdiction->id])->save();
        $user->refresh();

        return [$user, $jurisdiction];
    }

    public function test_csv_upload_stages_rows_detects_duplicates_and_commits(): void
    {
        [$user, $jurisdiction] = $this->createTenantUser();
        $this->actingAs($user);

        // Pre-existing contact to trigger duplicate detection
        Contact::create([
            'owner_jurisdiction_id' => $jurisdiction->id,
            'first_name' => 'John',
            'last_name' => 'Smith',
            'email' => 'john@parish.example',
            'role' => 'Pastor',
        ]);

        $csv = implode("\n", [
            'First Name,Last Name,Email,Role',
            'John,Smith,john@parish.example,Pastor',
            'Mary,Lopez,mary@parish.example,DRE',
            'Thomas,Nguyen,thomas@parish.example,Deacon',
        ]);

        $file = UploadedFile::fake()->createWithContent('contacts.csv', $csv);

        $response = $this->post(route('imports.store'), [
            'entity_type' => 'contact',
            'source_type' => 'csv',
            'file' => $file,
        ]);

        $batch = ImportBatch::firstOrFail();
        $response->assertRedirect(route('imports.show', $batch));

        $this->assertSame(3, $batch->total_rows);
        $this->assertSame(2, $batch->ready_rows);
        $this->assertSame(1, $batch->duplicate_rows);

        // Skip Thomas before committing
        $thomasRow = ImportRow::where('import_batch_id', $batch->id)->where('row_number', 3)->firstOrFail();
        $this->patch(route('imports.rows.update', [$batch, $thomasRow]), ['status' => 'skipped'])->assertRedirect();

        // Commit batch -> only Mary should be created
        $this->post(route('imports.commit', $batch))->assertRedirect(route('imports.show', $batch));

        $batch->refresh();
        $this->assertSame(ImportBatch::STATUS_COMMITTED, $batch->status);
        $this->assertSame(1, $batch->imported_rows);
        $this->assertDatabaseHas('contacts', ['email' => 'mary@parish.example']);
        $this->assertDatabaseMissing('contacts', ['email' => 'thomas@parish.example']);
    }

    public function test_xlsx_excel_upload_stages_and_commits_rows(): void
    {
        [$user] = $this->createTenantUser();
        $this->actingAs($user);

        // Build a minimal valid .xlsx workbook in memory
        $tmpPath = tempnam(sys_get_temp_dir(), 'test_xlsx_').'.xlsx';
        $zip = new \ZipArchive;
        $zip->open($tmpPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>First Name</t></si><si><t>Last Name</t></si><si><t>Email</t></si><si><t>Elena</t></si><si><t>Gomez</t></si><si><t>elena@diocese.example</t></si></sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c></row><row r="2"><c r="A2" t="s"><v>3</v></c><c r="B2" t="s"><v>4</v></c><c r="C2" t="s"><v>5</v></c></row></sheetData></worksheet>');
        $zip->close();

        $file = new UploadedFile($tmpPath, 'staff.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $response = $this->post(route('imports.store'), [
            'entity_type' => 'contact',
            'source_type' => 'csv',
            'file' => $file,
        ]);

        $batch = ImportBatch::where('source_type', 'xlsx')->firstOrFail();
        $response->assertRedirect(route('imports.show', $batch));
        $this->assertSame(1, $batch->total_rows);
        $this->assertSame(1, $batch->ready_rows);

        $this->post(route('imports.commit', $batch))->assertRedirect(route('imports.show', $batch));
        $this->assertDatabaseHas('contacts', ['first_name' => 'Elena', 'last_name' => 'Gomez', 'email' => 'elena@diocese.example']);

        @unlink($tmpPath);
    }
}
