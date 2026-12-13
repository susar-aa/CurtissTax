<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleAndPermissionSeeder extends Seeder
{
    public function run()
    {
        $permissions = [
            // Business Profile & Settings
            ['name' => 'View Business Profile', 'slug' => 'business.view', 'group' => 'business'],
            ['name' => 'Manage Business Profile & Settings', 'slug' => 'business.manage', 'group' => 'business'],
            ['name' => 'Manage Settings (Legacy)', 'slug' => 'settings.manage', 'group' => 'business'],
            ['name' => 'Manage Branches', 'slug' => 'branches.manage', 'group' => 'business'],

            // Customers
            ['name' => 'View Customers', 'slug' => 'customers.view', 'group' => 'customers'],
            ['name' => 'Manage Customers', 'slug' => 'customers.manage', 'group' => 'customers'],

            // Products & Services
            ['name' => 'View Products & Services', 'slug' => 'products.view', 'group' => 'products'],
            ['name' => 'Manage Products & Services', 'slug' => 'products.manage', 'group' => 'products'],

            // Invoicing & Sales Documents
            ['name' => 'View Invoices', 'slug' => 'invoices.view', 'group' => 'invoices'],
            ['name' => 'Manage Invoices', 'slug' => 'invoices.manage', 'group' => 'invoices'],

            // Payments & Receipts
            ['name' => 'View Payments', 'slug' => 'payments.view', 'group' => 'payments'],
            ['name' => 'Manage Payments', 'slug' => 'payments.manage', 'group' => 'payments'],

            // Suppliers
            ['name' => 'View Suppliers', 'slug' => 'suppliers.view', 'group' => 'suppliers'],
            ['name' => 'Manage Suppliers', 'slug' => 'suppliers.manage', 'group' => 'suppliers'],

            // Expenses
            ['name' => 'View Expenses', 'slug' => 'expenses.view', 'group' => 'expenses'],
            ['name' => 'Manage Expenses', 'slug' => 'expenses.manage', 'group' => 'expenses'],

            // Reports & Audit Trails
            ['name' => 'View Reports', 'slug' => 'reports.view', 'group' => 'reports'],
            ['name' => 'View Audit Logs', 'slug' => 'audit.view', 'group' => 'audit'],

            // Team Management
            ['name' => 'View Team Members', 'slug' => 'team.view', 'group' => 'team'],
            ['name' => 'Manage Team Members', 'slug' => 'team.manage', 'group' => 'team'],
            ['name' => 'Invite Team Members', 'slug' => 'team.invite', 'group' => 'team'],

            // Subscriptions & Billing
            ['name' => 'View Subscription', 'slug' => 'subscription.view', 'group' => 'subscription'],
            ['name' => 'Manage Subscription', 'slug' => 'subscription.manage', 'group' => 'subscription'],
        ];

        foreach ($permissions as $perm) {
            Permission::updateOrCreate(['slug' => $perm['slug']], $perm);
        }

        $roles = [
            [
                'name' => 'Owner',
                'slug' => 'owner',
                'description' => 'Full administrative control over business profile, subscription, and team',
                'permissions' => Permission::pluck('id')->toArray(),
            ],
            [
                'name' => 'Administrator',
                'slug' => 'admin',
                'description' => 'Can manage business team, settings, and day-to-day operations',
                'permissions' => Permission::where('group', '!=', 'subscription')->pluck('id')->toArray(),
            ],
            [
                'name' => 'Accountant',
                'slug' => 'accountant',
                'description' => 'Can manage sales, customers, products, payments, suppliers, expenses, reports and audit logs',
                'permissions' => Permission::whereIn('slug', [
                    'business.view',
                    'customers.view', 'customers.manage',
                    'products.view', 'products.manage',
                    'invoices.view', 'invoices.manage',
                    'payments.view', 'payments.manage',
                    'suppliers.view', 'suppliers.manage',
                    'expenses.view', 'expenses.manage',
                    'reports.view',
                    'audit.view',
                ])->pluck('id')->toArray(),
            ],
            [
                'name' => 'Staff',
                'slug' => 'staff',
                'description' => 'Limited operational access to view business profile, customers, products, and invoices',
                'permissions' => Permission::whereIn('slug', [
                    'business.view',
                    'customers.view',
                    'products.view',
                    'invoices.view',
                ])->pluck('id')->toArray(),
            ],
        ];

        foreach ($roles as $roleData) {
            $role = Role::updateOrCreate(
                ['slug' => $roleData['slug']],
                ['name' => $roleData['name'], 'description' => $roleData['description'], 'is_system' => true]
            );

            if (!empty($roleData['permissions'])) {
                $role->permissions()->sync($roleData['permissions']);
            }
        }
    }
}
