<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleAndPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            [
                'slug' => Role::SUPER_ADMIN,
                'name' => 'Super Admin',
                'description' => 'Platform owner with full administrative access.',
            ],
            [
                'slug' => Role::SHOP_OWNER,
                'name' => 'Shop Owner',
                'description' => 'Owns and manages an individual cyber cafe or print shop.',
            ],
            [
                'slug' => Role::SHOP_MANAGER,
                'name' => 'Shop Manager',
                'description' => 'Manages daily shop operations, pricing, printers, and operators.',
            ],
            [
                'slug' => Role::SHOP_OPERATOR,
                'name' => 'Shop Operator',
                'description' => 'Handles incoming print orders and manual printing.',
            ],
            [
                'slug' => Role::CUSTOMER,
                'name' => 'Customer',
                'description' => 'Uploads documents and places printing orders.',
            ],
        ];

        foreach ($roles as $roleData) {
            Role::updateOrCreate(['slug' => $roleData['slug']], $roleData);
        }

        $permissions = [
            // Admin
            ['slug' => 'admin.dashboard.view', 'name' => 'View Admin Dashboard', 'group' => 'admin'],
            ['slug' => 'admin.shops.manage', 'name' => 'Manage All Shops', 'group' => 'admin'],
            ['slug' => 'admin.licenses.manage', 'name' => 'Manage Licenses & Devices', 'group' => 'admin'],
            ['slug' => 'admin.plans.manage', 'name' => 'Manage Subscription Plans', 'group' => 'admin'],
            ['slug' => 'admin.settings.manage', 'name' => 'Manage Platform Settings', 'group' => 'admin'],
            ['slug' => 'admin.audit.view', 'name' => 'View Audit Logs', 'group' => 'admin'],

            // Shop
            ['slug' => 'shop.dashboard.view', 'name' => 'View Shop Dashboard', 'group' => 'shop'],
            ['slug' => 'shop.profile.manage', 'name' => 'Manage Shop Profile & QR', 'group' => 'shop'],
            ['slug' => 'shop.pricing.manage', 'name' => 'Manage Pricing Rules', 'group' => 'shop'],
            ['slug' => 'shop.staff.manage', 'name' => 'Manage Shop Staff', 'group' => 'staff'],
            ['slug' => 'shop.printers.manage', 'name' => 'Manage Printers & Agents', 'group' => 'printer'],
            ['slug' => 'shop.subscription.manage', 'name' => 'Manage Shop Subscription & License', 'group' => 'license'],
            ['slug' => 'shop.reports.view', 'name' => 'View Shop Reports', 'group' => 'report'],

            // Orders & Print Jobs
            ['slug' => 'orders.view', 'name' => 'View Shop Orders', 'group' => 'order'],
            ['slug' => 'orders.manual_print', 'name' => 'Create Manual Print Orders', 'group' => 'order'],
            ['slug' => 'print_jobs.manage', 'name' => 'Manage Print Queue & Retry Jobs', 'group' => 'order'],
            ['slug' => 'payments.view', 'name' => 'View Payments & Issue Refunds', 'group' => 'payment'],

            // Customer
            ['slug' => 'customer.portal.access', 'name' => 'Access Customer Portal', 'group' => 'customer'],
            ['slug' => 'customer.orders.create', 'name' => 'Place Print Orders', 'group' => 'customer'],
        ];

        foreach ($permissions as $perm) {
            Permission::updateOrCreate(['slug' => $perm['slug']], $perm);
        }

        $allPermissionIds = Permission::pluck('id', 'slug');

        $rolePermissions = [
            Role::SUPER_ADMIN => $allPermissionIds->keys()->all(),
            Role::SHOP_OWNER => [
                'shop.dashboard.view',
                'shop.profile.manage',
                'shop.pricing.manage',
                'shop.staff.manage',
                'shop.printers.manage',
                'shop.subscription.manage',
                'shop.reports.view',
                'orders.view',
                'orders.manual_print',
                'print_jobs.manage',
                'payments.view',
            ],
            Role::SHOP_MANAGER => [
                'shop.dashboard.view',
                'shop.pricing.manage',
                'shop.printers.manage',
                'shop.reports.view',
                'orders.view',
                'orders.manual_print',
                'print_jobs.manage',
                'payments.view',
            ],
            Role::SHOP_OPERATOR => [
                'shop.dashboard.view',
                'orders.view',
                'orders.manual_print',
                'print_jobs.manage',
            ],
            Role::CUSTOMER => [
                'customer.portal.access',
                'customer.orders.create',
            ],
        ];

        foreach ($rolePermissions as $roleSlug => $slugs) {
            $role = Role::where('slug', $roleSlug)->first();
            if ($role) {
                $ids = collect($slugs)->map(fn (string $s) => $allPermissionIds[$s] ?? null)->filter()->all();
                $role->permissions()->sync($ids);
            }
        }
    }
}
