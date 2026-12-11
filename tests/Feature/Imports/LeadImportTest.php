<?php

namespace Tests\Feature\Imports;

use App\Enums\CustomFieldType;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Enums\LeadAssignmentState;
use App\Models\AuditLog;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Models\LeadCategory;
use App\Models\LeadCustomFieldValue;
use App\Models\LeadImport;
use App\Models\LeadImportRow;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class LeadImportTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->org = Organization::factory()->create(['default_country' => 'IN']);
        $this->admin = User::factory()->forOrganization($this->org)->withSystemRole(Role::CLIENT_ADMIN)->create();

        $this->asTenant($this->org, function () {
            LeadCategory::query()->create(['name' => 'Premium', 'slug' => 'premium']);
            CustomFieldDefinition::query()->create([
                'entity' => 'lead', 'key' => 'mother_tongue', 'label' => 'Mother Tongue', 'type' => CustomFieldType::Select,
                'options' => [['key' => 'marathi', 'label' => 'Marathi', 'archived' => false], ['key' => 'hindi', 'label' => 'Hindi', 'archived' => false]],
                'telecaller_access' => 'read', 'is_importable' => true,
            ]);
            CustomFieldDefinition::query()->create([
                'entity' => 'lead', 'key' => 'age', 'label' => 'Age', 'type' => CustomFieldType::Number,
                'validation' => ['min' => 18], 'telecaller_access' => 'read', 'is_importable' => true,
            ]);
            CustomFieldDefinition::query()->create([
                'entity' => 'lead', 'key' => 'birth_date', 'label' => 'Birth date', 'type' => CustomFieldType::Date,
                'telecaller_access' => 'read', 'is_importable' => true,
            ]);
        });
    }

    private function csv(string $content, string $name = 'leads.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function sampleCsv(): string
    {
        return implode("\n", [
            'Full Name,Mobile No,Email,City,Category,Mother Tongue,Age,Birth date',
            'Asha Patil,98220 11111,ASHA@example.com,Pune,premium,Marathi,29,14/02/1996',  // 2 valid
            'Ravi Kumar,+91 98220 22222,,Mumbai,,hindi,31,',                               // 3 valid
            ',9822033333,,,,,,',                                                           // 4 no name
            'Bad Mobile,12345,,,,,,',                                                      // 5 bad mobile
            'Asha Again,9822011111,,,,,,',                                                 // 6 duplicate of row 2
            'Existing,9822044444,,,,,,',                                                   // 7 existing lead
            'Unknown Cat,9822055555,,,Gold,,,',                                            // 8 unknown category
            'Young,9822066666,,,,Tamil,15,31/02/2000',                                     // 9 option, min, date
            '',                                                                            // blank line, skipped
            '=HYPERLINK("http://x"),9822077777,not-an-email,,,,,',                         // 11 bad email
        ])."\n";
    }

    /** Uploads, maps with the suggestion and waits for validation (sync queue). */
    private function uploadAndMap(UploadedFile $file): LeadImport
    {
        $this->actingAs($this->admin)->post(route('imports.store'), ['file' => $file])->assertSessionHasNoErrors();
        $import = $this->asTenant($this->org, fn () => LeadImport::query()->latest('id')->firstOrFail());

        $suggested = null;
        $this->actingAs($this->admin)->get(route('imports.show', $import))->assertOk()
            ->assertInertia(function (Assert $page) use (&$suggested) {
                $page->component('organization/imports/show')->where('import.status', 'mapping');
                $suggested = $page->toArray()['props']['mapping']['suggested'];
            });

        $sourceId = $this->asTenant($this->org, fn () => LeadSource::query()->where('slug', LeadSource::CSV_IMPORT)->value('id'));
        $this->actingAs($this->admin)->put(route('imports.mapping', $import), ['columns' => $suggested, 'lead_source_id' => $sourceId])
            ->assertSessionHasNoErrors();

        return $import->refresh();
    }

    public function test_a_csv_file_goes_from_upload_to_leads(): void
    {
        $this->asTenant($this->org, fn () => Lead::factory()->create(['mobile_e164' => '+919822044444']));

        $import = $this->uploadAndMap($this->csv($this->sampleCsv()));

        $this->assertSame(ImportStatus::Ready, $import->status);
        $this->assertSame(['row' => 1, 'columns' => ['Full Name', 'Mobile No', 'Email', 'City', 'Category', 'Mother Tongue', 'Age', 'Birth date']], $import->headers);
        $this->assertSame(['name', 'mobile', 'email', 'location', 'category', 'custom:mother_tongue', 'custom:age', 'custom:birth_date'], array_values($import->column_mapping['columns']));
        $this->assertSame(9, $import->total_rows);
        $this->assertSame(2, $import->valid_rows);
        $this->assertSame(5, $import->invalid_count);
        $this->assertSame(1, $import->duplicate_in_file_count);
        $this->assertSame(1, $import->duplicate_existing_count);

        $rows = $this->asTenant($this->org, fn () => LeadImportRow::query()->where('lead_import_id', $import->id)->get()->keyBy('row_number'));
        $this->assertSame(ImportRowStatus::DuplicateInFile, $rows[6]->status);
        $this->assertSame(['Same mobile as row 2.'], $rows[6]->errors);
        $this->assertSame(ImportRowStatus::DuplicateExisting, $rows[7]->status);
        $this->assertNotNull($rows[7]->lead_id);
        $this->assertSame(['Category "Gold" does not exist.'], $rows[8]->errors);
        $this->assertCount(3, $rows[9]->errors); // option, minimum, impossible date
        $this->assertFalse($rows->has(10)); // blank line
        $this->assertSame(11, $rows[11]->row_number);

        // Preview is paginated per status.
        $this->actingAs($this->admin)->get(route('imports.show', [$import, 'status' => 'valid']))
            ->assertInertia(fn (Assert $page) => $page->where('rows.filter', 'valid')->where('rows.page.total', 2));

        $this->actingAs($this->admin)->post(route('imports.confirm', $import))->assertSessionHasNoErrors();
        $import->refresh();
        $this->assertSame(ImportStatus::Completed, $import->status);
        $this->assertSame(2, $import->imported_count);

        $this->asTenant($this->org, function () use ($import) {
            $asha = Lead::query()->where('mobile_e164', '+919822011111')->firstOrFail();
            $this->assertSame('Asha Patil', $asha->name);
            $this->assertSame('asha@example.com', $asha->email);
            $this->assertSame('Pune', $asha->location);
            $this->assertSame($import->id, $asha->lead_import_id);
            $this->assertSame(LeadAssignmentState::Available, $asha->assignment_state);
            $this->assertSame(LeadStatus::query()->where('is_default', true)->value('id'), $asha->lead_status_id);
            $this->assertSame(LeadCategory::query()->where('slug', 'premium')->value('id'), $asha->lead_category_id);
            $this->assertSame($this->admin->id, $asha->created_by);

            $values = LeadCustomFieldValue::query()->where('lead_id', $asha->id)->with('field')->get()->keyBy(fn ($v) => $v->field->key);
            $this->assertSame('marathi', $values['mother_tongue']->value_string);
            $this->assertEquals(29, $values['age']->value_number);
            $this->assertSame('1996-02-14', $values['birth_date']->value_date->format('Y-m-d'));

            // Imported staging rows are pruned; problem rows stay for the report.
            $this->assertSame(0, LeadImportRow::query()->where('status', ImportRowStatus::Imported->value)->count());
            $this->assertSame(7, LeadImportRow::query()->where('lead_import_id', $import->id)->count());
            $this->assertSame(3, Lead::query()->count());
        });

        Storage::disk('local')->assertMissing($import->stored_path);
        $this->assertSame([], Storage::disk('local')->allFiles(), 'the internal prepared file is removed too');

        $actions = AuditLog::query()->where('auditable_id', $import->id)->pluck('action')->all();
        $this->assertSame(['import.uploaded', 'import.mapping_saved', 'import.started', 'import.completed'], $actions);
    }

    public function test_an_xlsx_file_with_numeric_mobiles_and_date_cells(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['Name', 'Phone', 'Birth date']));
        $writer->addRow(Row::fromValues(['Meera', 9822012345, new \DateTimeImmutable('1990-05-06')]));
        $writer->addRow(Row::fromValues(['Kiran', 919822054321, '06/07/1991']));
        $writer->close();

        $import = $this->uploadAndMap(new UploadedFile($path, 'people.xlsx', null, null, true));
        $this->assertSame(2, $import->valid_rows, json_encode($this->asTenant($this->org, fn () => LeadImportRow::query()->pluck('errors'))));

        $this->actingAs($this->admin)->post(route('imports.confirm', $import));

        $this->asTenant($this->org, function () {
            $this->assertSame(['+919822012345', '+919822054321'], Lead::query()->orderBy('mobile_e164')->pluck('mobile_e164')->all());
            $this->assertSame(['1990-05-06', '1991-07-06'], LeadCustomFieldValue::query()->orderBy('value_date')->get()->map(fn ($v) => $v->value_date->format('Y-m-d'))->all());
        });
    }

    public function test_jobs_stop_and_resume_without_losing_or_repeating_rows(): void
    {
        config(['crm.imports.chunk_size' => 2, 'crm.imports.job_seconds' => 0]);

        $lines = ['Name,Mobile'];
        for ($i = 1; $i <= 11; $i++) {
            $lines[] = "Person {$i},98220".str_pad((string) $i, 5, '0', STR_PAD_LEFT);
        }
        $lines[] = 'Person 1 again,9822000001';

        $import = $this->uploadAndMap($this->csv(implode("\n", $lines)));
        $this->assertSame([12, 11, 1], [$import->total_rows, $import->valid_rows, $import->duplicate_in_file_count]);

        $this->actingAs($this->admin)->post(route('imports.confirm', $import));
        $this->assertSame(11, $import->refresh()->imported_count);
        $this->assertSame(11, $this->asTenant($this->org, fn () => Lead::query()->count()));
    }

    public function test_a_lead_created_after_the_preview_is_not_duplicated(): void
    {
        $import = $this->uploadAndMap($this->csv("Name,Mobile\nA,9822011111\nB,9822022222\n"));
        $this->assertSame(2, $import->valid_rows);

        $this->asTenant($this->org, fn () => Lead::factory()->create(['mobile_e164' => '+919822022222']));
        $this->actingAs($this->admin)->post(route('imports.confirm', $import));

        $import->refresh();
        $this->assertSame([1, 1], [$import->imported_count, $import->duplicate_existing_count]);
        $this->assertSame(2, $this->asTenant($this->org, fn () => Lead::query()->count()));
    }

    public function test_files_over_the_row_limit_fail_cleanly(): void
    {
        config(['crm.imports.max_rows' => 3]);

        $import = $this->uploadAndMap($this->csv("Name,Mobile\nA,9822011111\nB,9822022222\nC,9822033333\nD,9822044444\n"));

        $this->assertSame(ImportStatus::Failed, $import->status);
        $this->assertStringContainsString('more than 3 data rows', (string) $import->failure_message);
        $this->assertSame(0, $this->asTenant($this->org, fn () => LeadImportRow::query()->count()));
        Storage::disk('local')->assertMissing($import->stored_path);
    }

    public function test_cancelling_removes_staged_rows_and_the_file(): void
    {
        $import = $this->uploadAndMap($this->csv("Name,Mobile\nA,9822011111\n"));

        $this->actingAs($this->admin)->post(route('imports.cancel', $import))->assertRedirect(route('imports.index'));
        $this->assertSame(ImportStatus::Cancelled, $import->refresh()->status);
        Storage::disk('local')->assertMissing($import->stored_path);

        $this->actingAs($this->admin)->post(route('imports.confirm', $import))->assertSessionHasErrors('import');
        $this->assertSame(0, $this->asTenant($this->org, fn () => Lead::query()->count() + LeadImportRow::query()->count()));
    }

    public function test_the_mapping_can_be_changed_after_the_preview(): void
    {
        $import = $this->uploadAndMap($this->csv("Name,Mobile,Other\nA,9822011111,x\n"));

        $this->actingAs($this->admin)->post(route('imports.remap', $import))->assertRedirect();
        $this->assertSame(ImportStatus::Mapping, $import->refresh()->status);
        $this->assertSame(0, $this->asTenant($this->org, fn () => LeadImportRow::query()->count()));

        // Mapping again reuses the prepared file and gives the same result with the new mapping.
        $prepared = $import->prepared_path;
        $this->assertNotNull($prepared);
        Storage::disk('local')->assertExists($prepared);
        $source = $this->asTenant($this->org, fn () => LeadSource::query()->value('id'));
        $this->actingAs($this->admin)->put(route('imports.mapping', $import), ['columns' => ['name', 'mobile', 'location'], 'lead_source_id' => $source])->assertSessionHasNoErrors();
        $import->refresh();
        $this->assertSame([ImportStatus::Ready, 1, 1, $prepared], [$import->status, $import->total_rows, $import->valid_rows, $import->prepared_path]);
        $this->assertSame('x', $this->asTenant($this->org, fn () => LeadImportRow::query()->value('location')));
    }

    public function test_upload_rules(): void
    {
        $this->actingAs($this->admin)->post(route('imports.store'), ['file' => UploadedFile::fake()->create('old.xls', 10)])
            ->assertSessionHasErrors(['file' => 'Old .xls files are not supported. Open the file in Excel and save it as .xlsx or .csv.']);
        $this->actingAs($this->admin)->post(route('imports.store'), ['file' => UploadedFile::fake()->createWithContent('fake.xlsx', "Name,Mobile\n")])
            ->assertSessionHasErrors('file');
        $this->actingAs($this->admin)->post(route('imports.store'), ['file' => $this->csv("Name,Mobile\n")])
            ->assertSessionHasErrors(['file' => 'The file has a header row but no data rows.']);
        $this->actingAs($this->admin)->post(route('imports.store'), ['file' => UploadedFile::fake()->create('a.pdf', 10)])
            ->assertSessionHasErrors('file');

        $this->assertSame(0, $this->asTenant($this->org, fn () => LeadImport::query()->count()));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_uploading_the_same_file_again_warns(): void
    {
        $content = "Name,Mobile\nA,9822011111\n";
        $this->actingAs($this->admin)->post(route('imports.store'), ['file' => $this->csv($content)])->assertSessionMissing('warning');
        $this->actingAs($this->admin)->post(route('imports.store'), ['file' => $this->csv($content)])->assertSessionHas('warning');
    }

    public function test_mapping_rules(): void
    {
        $this->actingAs($this->admin)->post(route('imports.store'), ['file' => $this->csv("Name,Mobile,City\nA,9822011111,Pune\n")]);
        $import = $this->asTenant($this->org, fn () => LeadImport::query()->firstOrFail());
        $source = $this->asTenant($this->org, fn () => LeadSource::query()->value('id'));
        $foreignSource = $this->asTenant(Organization::factory()->create(), fn () => LeadSource::query()->value('id'));

        $put = fn (array $data) => $this->actingAs($this->admin)->put(route('imports.mapping', $import), $data);

        $put(['columns' => ['name', null, 'location'], 'lead_source_id' => $source])->assertSessionHasErrors(['columns' => 'Choose the column that holds Mobile.']);
        $put(['columns' => ['name', 'mobile', 'name'], 'lead_source_id' => $source])->assertSessionHasErrors('columns.2');
        $put(['columns' => ['name', 'mobile', 'location', 'email'], 'lead_source_id' => $source])->assertSessionHasErrors('columns');
        $put(['columns' => ['name', 'mobile', 'custom:nope'], 'lead_source_id' => $source])->assertSessionHasErrors('columns.2');
        $put(['columns' => ['name', 'mobile', null], 'lead_source_id' => $foreignSource])->assertSessionHasErrors('lead_source_id');

        $this->asTenant($this->org, fn () => CustomFieldDefinition::query()->where('key', 'age')->update(['is_required' => true]));
        $put(['columns' => ['name', 'mobile', null], 'lead_source_id' => $source])->assertSessionHasErrors(['columns' => 'Choose the column that holds Age.']);

        $this->assertSame(ImportStatus::Mapping, $import->refresh()->status);
    }

    public function test_error_report_is_audited_and_safe_to_open_in_excel(): void
    {
        $import = $this->uploadAndMap($this->csv($this->sampleCsv()));

        $response = $this->actingAs($this->admin)->get(route('imports.error-report', $import))->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringContainsString('Row,Result,Problem,"Full Name"', str_replace("\u{FEFF}", '', $csv));
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('Asha Patil', $csv); // valid rows are not in the report
        $this->assertTrue(AuditLog::query()->where('action', 'import.error_report_downloaded')->where('auditable_id', $import->id)->exists());
    }

    public function test_view_only_users_see_counts_but_no_customer_rows(): void
    {
        $import = $this->uploadAndMap($this->csv("Name,Mobile\nA,9822011111\n"));

        $this->actingAs($this->admin)->post(route('roles.store'), ['name' => 'Import viewer', 'permissions' => ['imports.view']])->assertSessionHasNoErrors();
        $viewer = User::factory()->forOrganization($this->org)->create();
        $this->asTenant($this->org, fn () => $viewer->assignRole(Role::query()->forOrganization($this->org)->where('name', 'Import viewer')->firstOrFail()));

        $this->actingAs($viewer)->get(route('imports.index'))->assertOk();
        $this->actingAs($viewer)->get(route('imports.show', $import))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('import.valid_rows', 1)->missing('rows')->missing('mapping')->where('canManage', false));
        $this->actingAs($viewer)->get(route('imports.error-report', $import))->assertForbidden();
        $this->actingAs($viewer)->post(route('imports.confirm', $import))->assertForbidden();

        $telecaller = User::factory()->forOrganization($this->org)->withSystemRole(Role::TELECALLER)->create();
        $this->actingAs($telecaller)->get(route('imports.index'))->assertForbidden();
        $this->actingAs($telecaller)->post(route('imports.store'), ['file' => $this->csv("Name,Mobile\nA,1\n")])->assertForbidden();
    }

    public function test_another_organizations_import_is_not_found(): void
    {
        $import = $this->uploadAndMap($this->csv("Name,Mobile\nA,9822011111\n"));

        $other = Organization::factory()->create();
        $otherAdmin = User::factory()->forOrganization($other)->withSystemRole(Role::CLIENT_ADMIN)->create();

        $this->actingAs($otherAdmin)->get(route('imports.show', $import))->assertNotFound();
        $this->actingAs($otherAdmin)->post(route('imports.confirm', $import))->assertNotFound();
        $this->actingAs($otherAdmin)->get(route('imports.error-report', $import))->assertNotFound();
        $this->actingAs($otherAdmin)->get(route('imports.index'))
            ->assertInertia(fn (Assert $page) => $page->where('imports.total', 0));
        $this->assertSame(ImportStatus::Ready, $import->refresh()->status);
    }
}
