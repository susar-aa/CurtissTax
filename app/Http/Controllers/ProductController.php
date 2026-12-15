<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\VatRule;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $business = app('current_business');

        if (!auth()->user()->hasPermission('products.view', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $query = Product::leftJoin('product_categories', 'products.category_id', '=', 'product_categories.id')
            ->leftJoin('vat_rules', 'products.vat_rule_id', '=', 'vat_rules.id')
            ->where('products.business_id', $business->id)
            ->select([
                'products.id',
                'products.business_id',
                'products.category_id',
                'products.item_type',
                'products.code',
                'products.name',
                'products.unit_of_measure',
                'products.selling_price',
                'products.vat_category',
                'products.vat_supply_type',
                'products.vat_rule_id',
                'products.is_active',
                'products.created_at',
                'product_categories.name as category_name',
                'vat_rules.code as vat_rule_code',
                'vat_rules.name as vat_rule_name',
            ]);

        if ($request->filled('search')) {
            $term = trim((string) $request->query('search'));
            $query->where(function ($q) use ($term) {
                $q->where('products.name', 'like', "{$term}%")
                    ->orWhere('products.code', 'like', "{$term}%");
            });
        }

        if ($request->filled('item_type') && in_array($request->query('item_type'), ['product', 'service'], true)) {
            $query->where('products.item_type', $request->query('item_type'));
        }

        if ($request->filled('category_id')) {
            $query->where('products.category_id', (int) $request->query('category_id'));
        }

        if ($request->filled('vat_category') && in_array($request->query('vat_category'), [
            VatRule::CATEGORY_STANDARD,
            VatRule::CATEGORY_ZERO_RATED,
            VatRule::CATEGORY_EXEMPT,
            VatRule::CATEGORY_OUT_OF_SCOPE,
        ], true)) {
            $query->where('products.vat_category', $request->query('vat_category'));
        }

        if ($request->filled('status')) {
            if ($request->query('status') === 'active') {
                $query->where('products.is_active', true);
            } elseif ($request->query('status') === 'inactive') {
                $query->where('products.is_active', false);
            }
        }

        $allowedSorts = ['name', 'code', 'selling_price', 'created_at'];
        $sort = in_array($request->query('sort'), $allowedSorts, true) ? $request->query('sort') : 'name';
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';

        $products = $query->orderBy("products.{$sort}", $dir)
            ->paginate(15)
            ->withQueryString();

        $categories = ProductCategory::where('business_id', $business->id)
            ->orderBy('name')
            ->get(['id', 'name', 'description', 'is_active']);

        $canManage = auth()->user()->hasPermission('products.manage', $business->id);

        return view('app.products.index', compact('business', 'products', 'categories', 'canManage', 'sort', 'dir'));
    }

    public function create()
    {
        $business = app('current_business');

        if (!auth()->user()->hasPermission('products.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $categories = $this->getActiveCategories($business->id);
        $vatRules = $this->getEligibleVatRules();

        return view('app.products.create', compact('business', 'categories', 'vatRules'));
    }

    public function store(Request $request)
    {
        $business = app('current_business');

        if (!auth()->user()->hasPermission('products.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        [$validated, $vatRule] = $this->validateProduct($request, $business->id);

        try {
            $product = Product::create([
                'business_id' => $business->id,
                'category_id' => $validated['category_id'] ?? null,
                'item_type' => $validated['item_type'],
                'code' => strtoupper(trim($validated['code'])),
                'name' => trim($validated['name']),
                'description' => $validated['description'] ?? null,
                'unit_of_measure' => trim($validated['unit_of_measure']),
                'selling_price' => $validated['selling_price'],
                'vat_category' => $vatRule->category,
                'vat_supply_type' => $vatRule->supply_type,
                'vat_rule_id' => $vatRule->id,
                'is_active' => true,
                'created_by_user_id' => auth()->id(),
                'updated_by_user_id' => auth()->id(),
            ]);
        } catch (QueryException $e) {
            if ($e->getCode() === '23000') {
                return back()->withInput()->withErrors(['code' => __('validation.unique', ['attribute' => 'code'])]);
            }
            throw $e;
        }

        AuditLog::log('product_created', $product, null, $product->only([
            'code', 'item_type', 'name', 'selling_price', 'vat_category', 'vat_supply_type', 'vat_rule_id', 'is_active',
        ]));

        return redirect()->route('app.products.show', $product)
            ->with('success', __('app.product_created_success'));
    }

    public function show(Product $product)
    {
        $business = app('current_business');
        $this->authorizeProduct($product, $business->id, 'products.view');

        $product->load(['category:id,name', 'vatRule:id,code,name,category,supply_type,legal_reference,requires_evidence,evidence_type']);
        $canManage = auth()->user()->hasPermission('products.manage', $business->id);

        return view('app.products.show', compact('business', 'product', 'canManage'));
    }

    public function edit(Product $product)
    {
        $business = app('current_business');
        $this->authorizeProduct($product, $business->id, 'products.manage');

        $categories = $this->getActiveCategories($business->id, $product->category_id);
        $vatRules = $this->getEligibleVatRules($product->vat_rule_id);

        return view('app.products.edit', compact('business', 'product', 'categories', 'vatRules'));
    }

    public function update(Request $request, Product $product)
    {
        $business = app('current_business');
        $this->authorizeProduct($product, $business->id, 'products.manage');

        [$validated, $vatRule] = $this->validateProduct($request, $business->id, $product);

        $oldValues = $product->only([
            'code', 'item_type', 'name', 'selling_price', 'vat_category', 'vat_supply_type', 'vat_rule_id',
        ]);

        try {
            $product->update([
                'category_id' => $validated['category_id'] ?? null,
                'item_type' => $validated['item_type'],
                'code' => strtoupper(trim($validated['code'])),
                'name' => trim($validated['name']),
                'description' => $validated['description'] ?? null,
                'unit_of_measure' => trim($validated['unit_of_measure']),
                'selling_price' => $validated['selling_price'],
                'vat_category' => $vatRule->category,
                'vat_supply_type' => $vatRule->supply_type,
                'vat_rule_id' => $vatRule->id,
                'updated_by_user_id' => auth()->id(),
            ]);
        } catch (QueryException $e) {
            if ($e->getCode() === '23000') {
                return back()->withInput()->withErrors(['code' => __('validation.unique', ['attribute' => 'code'])]);
            }
            throw $e;
        }

        AuditLog::log('product_updated', $product, $oldValues, $product->only([
            'code', 'item_type', 'name', 'selling_price', 'vat_category', 'vat_supply_type', 'vat_rule_id',
        ]));

        return redirect()->route('app.products.show', $product)
            ->with('success', __('app.product_updated_success'));
    }

    public function toggleStatus(Product $product)
    {
        $business = app('current_business');
        $this->authorizeProduct($product, $business->id, 'products.manage');

        $oldStatus = $product->is_active;
        $newStatus = !$oldStatus;

        $product->update([
            'is_active' => $newStatus,
            'updated_by_user_id' => auth()->id(),
        ]);

        AuditLog::log(
            $newStatus ? 'product_activated' : 'product_deactivated',
            $product,
            ['is_active' => $oldStatus],
            ['is_active' => $newStatus]
        );

        return redirect()->back()
            ->with('success', __('app.product_status_updated'));
    }

    private function authorizeProduct(Product $product, int $businessId, string $permission): void
    {
        if ((int) $product->business_id !== $businessId) {
            abort(403, __('app.unauthorized_tenant_access'));
        }

        if (!auth()->user()->hasPermission($permission, $businessId)) {
            abort(403, __('app.unauthorized_permission'));
        }
    }

    private function getActiveCategories(int $businessId, ?int $preserveCategoryId = null)
    {
        return ProductCategory::where('business_id', $businessId)
            ->where(function ($q) use ($preserveCategoryId) {
                $q->where('is_active', true);
                if ($preserveCategoryId) {
                    $q->orWhere('id', $preserveCategoryId);
                }
            })
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    private function getEligibleVatRules(?int $preserveRuleId = null)
    {
        $today = now()->toDateString();

        return VatRule::whereIn('category', [
                VatRule::CATEGORY_STANDARD,
                VatRule::CATEGORY_ZERO_RATED,
                VatRule::CATEGORY_EXEMPT,
                VatRule::CATEGORY_OUT_OF_SCOPE,
            ])
            ->where(function ($q) use ($preserveRuleId, $today) {
                $q->where(function ($active) use ($today) {
                    $active->where('is_active', true)
                        ->where(function ($d) use ($today) {
                            $d->whereNull('effective_to')
                                ->orWhere('effective_to', '>=', $today);
                        });
                });
                if ($preserveRuleId) {
                    $q->orWhere('id', $preserveRuleId);
                }
            })
            ->orderBy('category')
            ->orderByDesc('effective_from')
            ->get(['id', 'code', 'name', 'category', 'supply_type', 'rate', 'description', 'legal_reference', 'qualifying_conditions', 'requires_evidence', 'is_active']);
    }

    private function validateProduct(Request $request, int $businessId, ?Product $existingProduct = null): array
    {
        $ignoreId = $existingProduct?->id;
        $preserveRuleId = $existingProduct?->vat_rule_id;
        $preserveCategoryId = $existingProduct?->category_id;

        $codeUnique = Rule::unique('products', 'code')
            ->where(fn ($q) => $q->where('business_id', $businessId));
        if ($ignoreId) {
            $codeUnique->ignore($ignoreId);
        }

        $validated = $request->validate([
            'item_type' => ['required', 'in:product,service'],
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9\-_]+$/', $codeUnique],
            'name' => ['required', 'string', 'max:255'],
            'category_id' => [
                'nullable',
                'integer',
                function ($attribute, $value, $fail) use ($businessId, $preserveCategoryId) {
                    $category = ProductCategory::where('id', $value)
                        ->where('business_id', $businessId)
                        ->first();

                    if (!$category || (!$category->is_active && (int) $category->id !== (int) $preserveCategoryId)) {
                        $fail('The selected product category is invalid or inactive.');
                    }
                },
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'unit_of_measure' => ['required', 'string', 'max:40'],
            'selling_price' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'vat_rule_id' => [
                'required',
                'integer',
                function ($attribute, $value, $fail) use ($preserveRuleId) {
                    $rule = VatRule::where('id', $value)
                        ->whereIn('category', [
                            VatRule::CATEGORY_STANDARD,
                            VatRule::CATEGORY_ZERO_RATED,
                            VatRule::CATEGORY_EXEMPT,
                            VatRule::CATEGORY_OUT_OF_SCOPE,
                        ])
                        ->first();

                    if (!$rule || (!$rule->is_active && (int) $rule->id !== (int) $preserveRuleId)) {
                        $fail('The selected VAT classification rule is invalid or inactive.');
                    }
                },
            ],
        ]);

        $vatRule = VatRule::findOrFail($validated['vat_rule_id']);

        return [$validated, $vatRule];
    }
}
