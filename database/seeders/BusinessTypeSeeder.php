<?php

namespace Database\Seeders;

use App\Models\BusinessType;
use Illuminate\Database\Seeder;

/**
 * Platform business types and their starter custom-field templates (decision K).
 * Idempotent: existing types keep any edits made by the platform admin.
 */
class BusinessTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            'matrimony' => [
                'name' => 'Matrimony',
                'description' => 'Matrimonial platforms and marriage bureaus.',
                'fields' => [
                    ['key' => 'age', 'label' => 'Age', 'type' => 'number', 'validation' => ['min' => 18, 'max' => 100], 'is_filterable' => true],
                    ['key' => 'gender', 'label' => 'Gender', 'type' => 'select', 'is_filterable' => true, 'options' => [
                        ['key' => 'male', 'label' => 'Male'], ['key' => 'female', 'label' => 'Female'], ['key' => 'other', 'label' => 'Other'],
                    ]],
                    ['key' => 'education', 'label' => 'Education', 'type' => 'text'],
                    ['key' => 'occupation', 'label' => 'Occupation', 'type' => 'text'],
                    ['key' => 'religion', 'label' => 'Religion / Community', 'type' => 'text', 'is_filterable' => true],
                    ['key' => 'marital_status', 'label' => 'Marital status', 'type' => 'select', 'is_filterable' => true, 'options' => [
                        ['key' => 'never_married', 'label' => 'Never married'], ['key' => 'divorced', 'label' => 'Divorced'],
                        ['key' => 'widowed', 'label' => 'Widowed'], ['key' => 'separated', 'label' => 'Separated'],
                    ]],
                ],
            ],
            'e-commerce' => [
                'name' => 'E-commerce',
                'description' => 'Online stores and marketplaces.',
                'fields' => [
                    ['key' => 'product_interest', 'label' => 'Product interest', 'type' => 'text', 'is_filterable' => true],
                    ['key' => 'order_value', 'label' => 'Expected order value', 'type' => 'decimal', 'validation' => ['min' => 0], 'is_filterable' => true],
                    ['key' => 'purchase_requirements', 'label' => 'Purchase requirements', 'type' => 'textarea'],
                ],
            ],
            'other' => [
                'name' => 'Other',
                'description' => 'Any other business.',
                'fields' => [],
            ],
        ];

        foreach ($types as $slug => $type) {
            BusinessType::query()->firstOrCreate(['slug' => $slug], [
                'name' => $type['name'],
                'description' => $type['description'],
                'default_custom_fields' => $type['fields'] ?: null,
                'is_active' => true,
            ]);
        }
    }
}
