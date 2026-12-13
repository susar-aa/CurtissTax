<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class ModulePlaceholderController extends Controller
{
    /**
     * Render clearly labeled empty-state placeholders for upcoming business modules.
     */
    public function show(string $module)
    {
        $business = app('current_business');

        $modules = [
            'tax-invoices' => [
                'title_key' => 'app.nav_tax_invoices',
                'parent_key' => 'app.nav_sales',
                'icon' => 'file-text',
                'permission' => 'invoices.view',
            ],
            'commercial-invoices' => [
                'title_key' => 'app.nav_commercial_invoices',
                'parent_key' => 'app.nav_sales',
                'icon' => 'file-spreadsheet',
                'permission' => 'invoices.view',
            ],
            'quotations' => [
                'title_key' => 'app.nav_quotations',
                'parent_key' => 'app.nav_sales',
                'icon' => 'file-check-2',
                'permission' => 'invoices.view',
            ],
            'delivery-notes' => [
                'title_key' => 'app.nav_delivery_notes',
                'parent_key' => 'app.nav_sales',
                'icon' => 'truck',
                'permission' => 'invoices.view',
            ],
            'credit-notes' => [
                'title_key' => 'app.nav_credit_notes',
                'parent_key' => 'app.nav_sales',
                'icon' => 'file-minus',
                'permission' => 'invoices.view',
            ],
            'debit-notes' => [
                'title_key' => 'app.nav_debit_notes',
                'parent_key' => 'app.nav_sales',
                'icon' => 'file-plus',
                'permission' => 'invoices.view',
            ],
            'payments' => [
                'title_key' => 'app.nav_payments',
                'parent_key' => null,
                'icon' => 'wallet',
                'permission' => 'payments.view',
            ],
            'suppliers' => [
                'title_key' => 'app.nav_suppliers',
                'parent_key' => null,
                'icon' => 'shopping-bag',
                'permission' => 'suppliers.view',
            ],
            'expenses' => [
                'title_key' => 'app.nav_expenses',
                'parent_key' => null,
                'icon' => 'receipt',
                'permission' => 'expenses.view',
            ],
            'reports' => [
                'title_key' => 'app.nav_reports',
                'parent_key' => null,
                'icon' => 'bar-chart-3',
                'permission' => 'reports.view',
            ],
        ];

        if (!array_key_exists($module, $modules)) {
            abort(404);
        }

        $meta = $modules[$module];

        if (!auth()->user()->hasPermission($meta['permission'], $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        return view('app.module-placeholder', [
            'business' => $business,
            'moduleSlug' => $module,
            'moduleTitle' => __($meta['title_key']),
            'parentTitle' => $meta['parent_key'] ? __($meta['parent_key']) : null,
            'moduleIcon' => $meta['icon'],
        ]);
    }
}
