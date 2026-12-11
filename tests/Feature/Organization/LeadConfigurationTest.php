<?php

namespace Tests\Feature\Organization;

use App\Enums\CustomFieldType;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Models\LeadCategory;
use App\Models\LeadCustomFieldValue;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadConfigurationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
        $this->admin = User::factory()->forOrganization($this->org)->withSystemRole(Role::CLIENT_ADMIN)->create();
    }

    public function test_statuses_can_be_added_and_the_default_moves(): void
    {
        $this->actingAs($this->admin)->post(route('lead-settings.statuses.store'), [
            'name' => 'Callback', 'stage' => 'open', 'color' => '#22c55e', 'sort_order' => 25, 'is_default' => true, 'is_active' => true,
        ])->assertSessionHasNoErrors();

        $this->asTenant($this->org, function () {
            $this->assertSame(['callback'], LeadStatus::query()->where('is_default', true)->pluck('slug')->all());
        });
    }

    public function test_default_status_rules(): void
    {
        [$new, $lost] = $this->asTenant($this->org, fn () => [
            LeadStatus::query()->where('slug', 'new')->firstOrFail(),
            LeadStatus::query()->where('slug', 'lost')->firstOrFail(),
        ]);

        // The default cannot be switched off directly, and a closed stage cannot be default.
        $this->actingAs($this->admin)->put(route('lead-settings.statuses.update', $new), [
            'name' => 'New', 'stage' => 'open', 'is_default' => false, 'is_active' => true,
        ])->assertSessionHasErrors('is_default');
        $this->actingAs($this->admin)->put(route('lead-settings.statuses.update', $lost), [
            'name' => 'Lost', 'stage' => 'lost', 'is_default' => true, 'is_active' => true,
        ])->assertSessionHasErrors('is_default');
    }

    public function test_built_in_statuses_keep_stage_and_stay_active(): void
    {
        $converted = $this->asTenant($this->org, fn () => LeadStatus::query()->where('slug', 'converted')->firstOrFail());

        $this->actingAs($this->admin)->put(route('lead-settings.statuses.update', $converted), [
            'name' => 'Won', 'stage' => 'open', 'is_active' => false,
        ])->assertSessionHasErrors(['stage', 'is_active']);

        $this->actingAs($this->admin)->put(route('lead-settings.statuses.update', $converted), [
            'name' => 'Won', 'stage' => 'won', 'is_active' => true,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Won', $converted->refresh()->name);
        $this->assertSame('converted', $converted->slug);
    }

    public function test_a_status_used_by_leads_keeps_its_stage(): void
    {
        $status = $this->asTenant($this->org, function () {
            $status = LeadStatus::query()->where('slug', 'interested')->firstOrFail();
            Lead::factory()->create(['lead_status_id' => $status->id]);

            return $status;
        });

        $this->actingAs($this->admin)->put(route('lead-settings.statuses.update', $status), [
            'name' => 'Interested', 'stage' => 'won', 'is_active' => true,
        ])->assertSessionHasErrors('stage');
    }

    public function test_names_must_be_unique_including_their_slug(): void
    {
        $this->actingAs($this->admin)->post(route('lead-settings.statuses.store'), ['name' => 'Follow up', 'stage' => 'open'])
            ->assertSessionHasErrors('name'); // "Follow-up" already exists
        $this->actingAs($this->admin)->post(route('lead-settings.sources.store'), ['name' => 'Website'])
            ->assertSessionHasErrors('name');
    }

    public function test_built_in_sources_cannot_be_deactivated(): void
    {
        $csv = $this->asTenant($this->org, fn () => LeadSource::query()->where('slug', LeadSource::CSV_IMPORT)->firstOrFail());

        $this->actingAs($this->admin)->put(route('lead-settings.sources.update', $csv), ['name' => 'CSV Import', 'is_active' => false])
            ->assertSessionHasErrors('is_active');

        $this->actingAs($this->admin)->post(route('lead-settings.sources.store'), ['name' => 'Walk-in'])->assertSessionHasNoErrors();
    }

    public function test_categories_are_created_and_deactivated(): void
    {
        $this->actingAs($this->admin)->post(route('lead-settings.categories.store'), ['name' => 'Premium', 'color' => '#f59e0b'])->assertSessionHasNoErrors();
        $category = $this->asTenant($this->org, fn () => LeadCategory::query()->where('slug', 'premium')->firstOrFail());

        $this->actingAs($this->admin)->put(route('lead-settings.categories.update', $category), ['name' => 'Premium', 'is_active' => false])->assertSessionHasNoErrors();
        $this->assertFalse($category->refresh()->is_active);
    }

    public function test_another_organizations_values_are_not_found_and_managers_are_kept_out(): void
    {
        $foreign = $this->asTenant(Organization::factory()->create(), fn () => LeadStatus::query()->firstOrFail());
        $manager = User::factory()->forOrganization($this->org)->withSystemRole(Role::SALES_MANAGER)->create();

        $this->actingAs($this->admin)->put(route('lead-settings.statuses.update', $foreign), ['name' => 'X', 'stage' => 'open'])->assertNotFound();
        $this->actingAs($manager)->get(route('lead-settings.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('lead-settings.index'))->assertOk();
    }

    public function test_custom_fields_with_options(): void
    {
        $this->actingAs($this->admin)->post(route('custom-fields.store'), [
            'label' => 'Mother Tongue',
            'type' => 'select',
            'options' => [['label' => 'Marathi'], ['label' => 'Hindi'], ['label' => 'Marathi']],
            'telecaller_access' => 'edit',
            'is_filterable' => true,
        ])->assertRedirect(route('custom-fields.index'));

        $field = $this->asTenant($this->org, fn () => CustomFieldDefinition::query()->where('key', 'mother_tongue')->firstOrFail());
        $this->assertSame(CustomFieldType::Select, $field->type);
        $this->assertSame(['marathi', 'hindi'], array_column($field->options, 'key'));

        // Removing an option in the form archives it.
        $this->actingAs($this->admin)->put(route('custom-fields.update', $field), [
            'label' => 'Mother tongue', 'type' => 'select', 'telecaller_access' => 'read',
            'options' => [['key' => 'marathi', 'label' => 'Marathi'], ['label' => 'Kannada']],
        ])->assertSessionHasNoErrors();

        $options = collect($field->refresh()->options)->keyBy('key');
        $this->assertTrue($options['hindi']['archived']);
        $this->assertFalse($options['kannada']['archived']);
        $this->assertSame('mother_tongue', $field->key);
    }

    public function test_custom_field_rules(): void
    {
        // Reserved and badly formed keys, and a select field without options.
        $this->actingAs($this->admin)->post(route('custom-fields.store'), ['label' => 'Email', 'key' => 'email', 'type' => 'text', 'telecaller_access' => 'read'])->assertSessionHasErrors('key');
        $this->actingAs($this->admin)->post(route('custom-fields.store'), ['label' => 'X', 'key' => '9lives', 'type' => 'text', 'telecaller_access' => 'read'])->assertSessionHasErrors('key');
        $this->actingAs($this->admin)->post(route('custom-fields.store'), ['label' => 'Gotra', 'type' => 'select', 'options' => [], 'telecaller_access' => 'read'])->assertSessionHasErrors('options');
        $this->actingAs($this->admin)->post(route('custom-fields.store'), ['label' => 'Age', 'type' => 'number', 'validation' => ['min' => 50, 'max' => 18], 'telecaller_access' => 'read'])->assertSessionHasErrors('validation.max');
    }

    public function test_key_and_type_are_fixed_once_values_exist(): void
    {
        $field = $this->asTenant($this->org, function () {
            $field = CustomFieldDefinition::query()->create(['entity' => 'lead', 'key' => 'age', 'label' => 'Age', 'type' => CustomFieldType::Number, 'telecaller_access' => 'read']);
            LeadCustomFieldValue::query()->create(['lead_id' => Lead::factory()->create()->id, 'field_id' => $field->id, 'value_number' => 27]);

            return $field;
        });

        $this->actingAs($this->admin)->put(route('custom-fields.update', $field), ['label' => 'Age', 'type' => 'text', 'telecaller_access' => 'read'])->assertSessionHasErrors('type');
        $this->actingAs($this->admin)->put(route('custom-fields.update', $field), ['label' => 'Age (years)', 'type' => 'number', 'telecaller_access' => 'read'])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->post(route('custom-fields.archive', $field))->assertSessionHasNoErrors();
        $this->assertNotNull($field->refresh()->archived_at);
        $this->actingAs($this->admin)->post(route('custom-fields.restore', $field))->assertSessionHasNoErrors();
        $this->assertNull($field->refresh()->archived_at);

        $this->actingAs($this->admin)->get(route('custom-fields.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('custom-fields.edit', $field))->assertOk();
    }
}
