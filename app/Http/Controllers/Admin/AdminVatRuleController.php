<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\VatRule;
use App\Services\VatRuleService;
use Illuminate\Http\Request;
use InvalidArgumentException;

class AdminVatRuleController extends Controller
{
    public function index()
    {
        $rules = VatRule::orderBy('category')
            ->orderByDesc('effective_from')
            ->paginate(20);

        $categories = [
            VatRule::CATEGORY_STANDARD => 'Standard Rated (Goods & Services)',
            VatRule::CATEGORY_FINANCIAL_SERVICES => 'Financial Services VAT',
            VatRule::CATEGORY_ZERO_RATED => 'Zero-Rated Supplies (0%)',
            VatRule::CATEGORY_EXEMPT => 'Exempt Supplies',
            VatRule::CATEGORY_OUT_OF_SCOPE => 'Out-of-Scope Transactions',
        ];

        $supplyTypes = [
            'goods_and_services' => 'Ordinary Goods & Services',
            'financial_services' => 'Financial Services (Section 25C)',
            'direct_exports_and_qualifying_services' => 'Direct Exports & Qualifying Services (Sec 7)',
            'garment_buying_office_services' => 'Garment Buying Office Services (Act 14 of 2026)',
            'exempt_first_schedule' => 'Exempt Supplies (First Schedule)',
            'non_vat_scope' => 'Out-of-Scope Transactions (Sec 2)',
        ];

        return view('admin.vat-rules.index', compact('rules', 'categories', 'supplyTypes'));
    }

    public function store(Request $request, VatRuleService $ruleService)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:60', 'unique:vat_rules,code', 'regex:/^[A-Za-z0-9_]+$/'],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'in:standard,financial_services,zero_rated,exempt,out_of_scope'],
            'supply_type' => ['required', 'in:goods_and_services,financial_services,direct_exports_and_qualifying_services,garment_buying_office_services,exempt_first_schedule,non_vat_scope'],
            'rate' => ['required', 'numeric', 'between:0,100'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'legal_reference' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        try {
            $ruleService->createRule([
                'code' => $validated['code'],
                'name' => $validated['name'],
                'category' => $validated['category'],
                'supply_type' => $validated['supply_type'],
                'rate' => $validated['rate'],
                'effective_from' => $validated['effective_from'],
                'effective_to' => $validated['effective_to'] ?? null,
                'legal_reference' => $validated['legal_reference'],
                'description' => $validated['description'] ?? null,
                'is_active' => $request->boolean('is_active', true),
            ], auth()->user());

            return redirect()->route('admin.vat-rules.index')
                ->with('success', 'VAT rule created and logged in audit trail.');
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['effective_from' => $e->getMessage()]);
        }
    }

    public function toggle(VatRule $vatRule, VatRuleService $ruleService)
    {
        try {
            $ruleService->toggleStatus($vatRule, auth()->user());
            return redirect()->route('admin.vat-rules.index')
                ->with('success', "VAT rule [{$vatRule->code}] status updated.");
        } catch (InvalidArgumentException $e) {
            return redirect()->route('admin.vat-rules.index')
                ->with('error', $e->getMessage());
        }
    }
}
