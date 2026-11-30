<?php

namespace Database\Seeders;

use App\Enums\PlanFeature;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

/**
 * Default Basic / Standard / Premium plans. Created only when missing, so prices
 * and limits edited by the superadmin are never overwritten.
 */
class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            ['code' => 'basic', 'name' => 'Basic', 'price' => 490000, 'max_students' => 100, 'max_teachers' => 10, 'max_groups' => 10, 'max_tests' => 50, 'storage_limit_mb' => 200, 'features' => []],
            ['code' => 'standard', 'name' => 'Standard', 'price' => 1490000, 'max_students' => 500, 'max_teachers' => 50, 'max_groups' => 50, 'max_tests' => 500, 'storage_limit_mb' => 2048, 'features' => [PlanFeature::ExcelImport->value, PlanFeature::PdfReports->value, PlanFeature::QuestionImages->value]],
            ['code' => 'premium', 'name' => 'Premium', 'price' => 3990000, 'max_students' => null, 'max_teachers' => null, 'max_groups' => null, 'max_tests' => null, 'storage_limit_mb' => 20480, 'features' => PlanFeature::values()],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::query()->firstOrCreate(['code' => $plan['code']], [...$plan, 'currency' => 'UZS', 'billing_period' => 'monthly', 'is_active' => true]);
        }
    }
}
