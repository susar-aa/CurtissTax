<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ProductCategory;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductCategoryController extends Controller
{
    public function index()
    {
        $business = app('current_business');

        if (!auth()->user()->hasPermission('products.view', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $categories = ProductCategory::where('business_id', $business->id)
            ->orderBy('name')
            ->paginate(20);

        $canManage = auth()->user()->hasPermission('products.manage', $business->id);

        return view('app.products.categories', compact('business', 'categories', 'canManage'));
    }

    public function store(Request $request)
    {
        $business = app('current_business');

        if (!auth()->user()->hasPermission('products.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('product_categories', 'name')->where(fn ($q) => $q->where('business_id', $business->id)),
            ],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $category = ProductCategory::create([
                'business_id' => $business->id,
                'name' => trim($validated['name']),
                'description' => $validated['description'] ?? null,
                'is_active' => true,
            ]);
        } catch (QueryException $e) {
            if ($e->getCode() === '23000') {
                return back()->withInput()->withErrors(['name' => __('validation.unique', ['attribute' => 'name'])]);
            }
            throw $e;
        }

        AuditLog::log('product_category_created', $category, null, $category->only(['name', 'is_active']));

        return $this->redirectBackOrProducts(__('app.category_created_success'));
    }

    public function update(Request $request, ProductCategory $productCategory)
    {
        $business = app('current_business');

        if ((int) $productCategory->business_id !== (int) $business->id) {
            abort(403, __('app.unauthorized_tenant_access'));
        }

        if (!auth()->user()->hasPermission('products.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('product_categories', 'name')
                    ->where(fn ($q) => $q->where('business_id', $business->id))
                    ->ignore($productCategory->id),
            ],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $oldValues = $productCategory->only(['name', 'description']);

        try {
            $productCategory->update([
                'name' => trim($validated['name']),
                'description' => $validated['description'] ?? null,
            ]);
        } catch (QueryException $e) {
            if ($e->getCode() === '23000') {
                return back()->withInput()->withErrors(['name' => __('validation.unique', ['attribute' => 'name'])]);
            }
            throw $e;
        }

        AuditLog::log('product_category_updated', $productCategory, $oldValues, $productCategory->only(['name', 'description']));

        return $this->redirectBackOrProducts(__('app.category_status_updated'));
    }

    public function toggleStatus(ProductCategory $productCategory)
    {
        $business = app('current_business');

        if ((int) $productCategory->business_id !== (int) $business->id) {
            abort(403, __('app.unauthorized_tenant_access'));
        }

        if (!auth()->user()->hasPermission('products.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $old = $productCategory->is_active;
        $productCategory->update(['is_active' => !$old]);

        AuditLog::log(
            !$old ? 'product_category_activated' : 'product_category_deactivated',
            $productCategory,
            ['is_active' => $old],
            ['is_active' => !$old]
        );

        return $this->redirectBackOrProducts(__('app.category_status_updated'));
    }

    private function redirectBackOrProducts(string $message)
    {
        $previous = url()->previous();
        if ($previous && $previous !== url('/')) {
            return redirect()->to($previous)->with('success', $message);
        }

        return redirect()->route('app.products.index')->with('success', $message);
    }
}
