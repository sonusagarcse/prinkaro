<?php

namespace Database\Seeders;

use App\Models\LicensePlan;
use Illuminate\Database\Seeder;

class LicensePlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'name' => 'Free Demo',
                'slug' => 'demo',
                'description' => '14-day free trial for newly registered shops to test QR printing & Windows Agent.',
                'price_monthly' => 0.00,
                'price_quarterly' => 0.00,
                'price_half_yearly' => 0.00,
                'price_annual' => 0.00,
                'max_devices' => 1,
                'max_printers' => 1,
                'max_storage_mb' => 512,
                'max_monthly_orders' => 100,
                'features' => ['14-Day Demo License', '1 Windows Print Agent', 'QR Counter Printing'],
                'is_active' => true,
                'is_demo' => true,
                'demo_days' => 14,
            ],
            [
                'name' => 'Starter',
                'slug' => 'starter',
                'description' => 'Ideal for single-PC cyber cafes and CSC centers.',
                'price_monthly' => 299.00,
                'price_quarterly' => 799.00,
                'price_half_yearly' => 1499.00,
                'price_annual' => 2799.00,
                'max_devices' => 1,
                'max_printers' => 1,
                'max_storage_mb' => 1024,
                'max_monthly_orders' => 1000,
                'features' => ['Basic Dashboard', 'QR Printing', 'Standard Reports'],
                'is_active' => true,
            ],
            [
                'name' => 'Professional',
                'slug' => 'professional',
                'description' => 'For growing cyber cafes with multiple printers and staff.',
                'price_monthly' => 599.00,
                'price_quarterly' => 1599.00,
                'price_half_yearly' => 2999.00,
                'price_annual' => 5499.00,
                'max_devices' => 2,
                'max_printers' => 3,
                'max_storage_mb' => 5120,
                'max_monthly_orders' => 5000,
                'features' => ['Advanced Reports', 'Customer History', 'Multiple Staff Accounts'],
                'is_active' => true,
            ],
            [
                'name' => 'Business',
                'slug' => 'business',
                'description' => 'High-volume printing shops and multi-branch operators.',
                'price_monthly' => 1199.00,
                'price_quarterly' => 3299.00,
                'price_half_yearly' => 6299.00,
                'price_annual' => 11499.00,
                'max_devices' => 5,
                'max_printers' => 10,
                'max_storage_mb' => 20480,
                'max_monthly_orders' => 25000,
                'features' => ['Advanced Analytics', 'Multiple Branches', 'Priority Support'],
                'is_active' => true,
            ],
        ];

        foreach ($plans as $plan) {
            LicensePlan::updateOrCreate(['slug' => $plan['slug']], $plan);
        }
    }
}
