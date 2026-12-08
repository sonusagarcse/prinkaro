<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $superAdminRole = Role::where('slug', Role::SUPER_ADMIN)->first();

        if ($superAdminRole && !User::where('email', 'admin@printkaro.in')->exists()) {
            User::create([
                'name' => 'Super Admin',
                'email' => 'admin@printkaro.in',
                'phone' => '9999999999',
                'password' => Hash::make(env('PRINTKARO_ADMIN_PASSWORD', 'PrintKaro@2026')),
                'role_id' => $superAdminRole->id,
                'is_active' => true,
                'email_verified_at' => now(),
            ]);
        }

        $defaults = [
            ['key' => 'platform_name', 'value' => 'PrintKaro', 'group' => 'general'],
            ['key' => 'support_email', 'value' => 'support@printkaro.in', 'group' => 'general'],
            ['key' => 'default_currency', 'value' => 'INR', 'group' => 'billing'],
            ['key' => 'default_tax_percent', 'value' => '18', 'group' => 'billing'],
            ['key' => 'file_retention_hours', 'value' => '1', 'group' => 'storage'],
            ['key' => 'audit_log_retention_days', 'value' => '2', 'group' => 'storage'],
            ['key' => 'maintenance_mode', 'value' => '0', 'group' => 'system'],
        ];

        foreach ($defaults as $setting) {
            SystemSetting::firstOrCreate(
                ['key' => $setting['key']],
                ['value' => $setting['value'], 'group' => $setting['group']]
            );
        }
    }
}
