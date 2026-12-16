<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Customer;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $business = app('current_business');

        if (!auth()->user()->hasPermission('customers.view', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $query = Customer::where('business_id', $business->id)
            ->select([
                'id',
                'business_id',
                'customer_type',
                'customer_code',
                'name',
                'contact_person',
                'tin',
                'is_vat_registered',
                'vat_number',
                'phone',
                'email',
                'city',
                'is_active',
                'created_at',
            ]);

        if ($request->filled('search')) {
            $term = trim((string) $request->query('search'));
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "{$term}%")
                    ->orWhere('customer_code', 'like', "{$term}%")
                    ->orWhere('tin', 'like', "{$term}%")
                    ->orWhere('phone', 'like', "{$term}%")
                    ->orWhere('email', 'like', "{$term}%");
            });
        }

        if ($request->filled('customer_type') && in_array($request->query('customer_type'), ['individual', 'business'], true)) {
            $query->where('customer_type', $request->query('customer_type'));
        }

        if ($request->filled('status')) {
            if ($request->query('status') === 'active') {
                $query->where('is_active', true);
            } elseif ($request->query('status') === 'inactive') {
                $query->where('is_active', false);
            }
        }

        if ($request->filled('vat_status')) {
            if ($request->query('vat_status') === 'vat') {
                $query->where('is_vat_registered', true);
            } elseif ($request->query('vat_status') === 'non_vat') {
                $query->where('is_vat_registered', false);
            }
        }

        $allowedSorts = ['name', 'customer_code', 'created_at'];
        $sort = in_array($request->query('sort'), $allowedSorts, true) ? $request->query('sort') : 'name';
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';

        $customers = $query->orderBy($sort, $dir)
            ->paginate(15)
            ->withQueryString();

        $canManage = auth()->user()->hasPermission('customers.manage', $business->id);

        return view('app.customers.index', compact('business', 'customers', 'canManage', 'sort', 'dir'));
    }

    public function create()
    {
        $business = app('current_business');

        if (!auth()->user()->hasPermission('customers.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $suggestedCustomerCode = $this->generateNextCustomerCode($business->id);

        return view('app.customers.create', compact('business', 'suggestedCustomerCode'));
    }

    public function store(Request $request)
    {
        $business = app('current_business');

        if (!auth()->user()->hasPermission('customers.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $validated = $this->validateCustomer($request, $business->id);

        try {
            $customer = Customer::create(array_merge($validated, [
                'business_id' => $business->id,
                'is_vat_registered' => $request->boolean('is_vat_registered'),
                'has_shipping_address' => $request->boolean('has_shipping_address'),
                'is_active' => true,
                'created_by_user_id' => auth()->id(),
                'updated_by_user_id' => auth()->id(),
            ]));
        } catch (QueryException $e) {
            if ($e->getCode() === '23000') {
                return $this->duplicateConstraintError($e);
            }
            throw $e;
        }

        AuditLog::log('customer_created', $customer, null, $customer->only([
            'customer_code', 'customer_type', 'name', 'tin', 'is_vat_registered', 'vat_number', 'is_active',
        ]));

        return redirect()->route('app.customers.show', $customer)
            ->with('success', __('app.customer_created_success'));
    }

    public function show(Customer $customer)
    {
        $business = app('current_business');
        $this->authorizeCustomer($customer, $business->id, 'customers.view');

        $canManage = auth()->user()->hasPermission('customers.manage', $business->id);

        return view('app.customers.show', compact('business', 'customer', 'canManage'));
    }

    public function edit(Customer $customer)
    {
        $business = app('current_business');
        $this->authorizeCustomer($customer, $business->id, 'customers.manage');

        return view('app.customers.edit', compact('business', 'customer'));
    }

    public function update(Request $request, Customer $customer)
    {
        $business = app('current_business');
        $this->authorizeCustomer($customer, $business->id, 'customers.manage');

        $validated = $this->validateCustomer($request, $business->id, $customer->id);

        $oldValues = $customer->only([
            'customer_code', 'customer_type', 'name', 'tin', 'is_vat_registered', 'vat_number', 'email', 'phone',
        ]);

        try {
            $customer->update(array_merge($validated, [
                'is_vat_registered' => $request->boolean('is_vat_registered'),
                'has_shipping_address' => $request->boolean('has_shipping_address'),
                'updated_by_user_id' => auth()->id(),
            ]));
        } catch (QueryException $e) {
            if ($e->getCode() === '23000') {
                return $this->duplicateConstraintError($e);
            }
            throw $e;
        }

        AuditLog::log('customer_updated', $customer, $oldValues, $customer->only([
            'customer_code', 'customer_type', 'name', 'tin', 'is_vat_registered', 'vat_number', 'email', 'phone',
        ]));

        return redirect()->route('app.customers.show', $customer)
            ->with('success', __('app.customer_updated_success'));
    }

    public function toggleStatus(Customer $customer)
    {
        $business = app('current_business');
        $this->authorizeCustomer($customer, $business->id, 'customers.manage');

        $oldStatus = $customer->is_active;
        $newStatus = !$oldStatus;

        $customer->update([
            'is_active' => $newStatus,
            'updated_by_user_id' => auth()->id(),
        ]);

        AuditLog::log(
            $newStatus ? 'customer_activated' : 'customer_deactivated',
            $customer,
            ['is_active' => $oldStatus],
            ['is_active' => $newStatus]
        );

        return redirect()->back()
            ->with('success', __('app.customer_status_updated'));
    }

    private function authorizeCustomer(Customer $customer, int $businessId, string $permission): void
    {
        if ((int) $customer->business_id !== $businessId) {
            abort(403, __('app.unauthorized_tenant_access'));
        }

        if (!auth()->user()->hasPermission($permission, $businessId)) {
            abort(403, __('app.unauthorized_permission'));
        }
    }

    private function validateCustomer(Request $request, int $businessId, ?int $ignoreId = null): array
    {
        if ($request->has('tin')) {
            $trimmedTin = trim((string) $request->input('tin'));
            $request->merge(['tin' => $trimmedTin === '' ? null : $trimmedTin]);
        }

        if (!$ignoreId && !$request->filled('customer_code')) {
            $request->merge(['customer_code' => $this->generateNextCustomerCode($businessId)]);
        }

        $tinRegex = config('vat.tin_regex', '/^\d{9}$/');
        $vatRegex = config('vat.vat_number_regex', '/^[A-Za-z0-9\-]{6,30}$/');

        $codeUnique = Rule::unique('customers', 'customer_code')
            ->where(fn ($q) => $q->where('business_id', $businessId));
        if ($ignoreId) {
            $codeUnique->ignore($ignoreId);
        }

        $tinUnique = Rule::unique('customers', 'tin')
            ->where(fn ($q) => $q->where('business_id', $businessId)->whereNotNull('tin'));
        if ($ignoreId) {
            $tinUnique->ignore($ignoreId);
        }

        $validated = $request->validate([
            'customer_type' => ['required', 'in:individual,business'],
            'customer_code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9\-_]+$/', $codeUnique],
            'name' => ['required', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'tin' => ['nullable', 'string', "regex:{$tinRegex}", $tinUnique],
            'is_vat_registered' => ['nullable', 'boolean'],
            'vat_number' => ['nullable', 'required_if:is_vat_registered,1', 'string', "regex:{$vatRegex}"],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'billing_address_line1' => ['nullable', 'string', 'max:255'],
            'billing_address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'country' => ['required', 'string', 'max:10'],
            'has_shipping_address' => ['nullable', 'boolean'],
            'shipping_address_line1' => ['nullable', 'string', 'max:255'],
            'shipping_address_line2' => ['nullable', 'string', 'max:255'],
            'shipping_city' => ['nullable', 'string', 'max:100'],
            'shipping_district' => ['nullable', 'string', 'max:100'],
            'shipping_country' => ['nullable', 'string', 'max:10'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'customer_code.regex' => 'Customer Code may contain letters, numbers, hyphens (-), or underscores (_) — e.g., CUST-0001.',
            'tin.regex' => 'Customer TIN must be a 9-digit number — e.g., 100000000.',
            'vat_number.regex' => 'Customer VAT Registration Number must be 6–30 characters (letters, numbers, or hyphens) — e.g., 100000000-7000.',
            'vat_number.required_if' => 'Customer VAT Registration Number is required when VAT Registered is enabled (e.g., 100000000-7000).',
        ]);

        if (!$request->boolean('has_shipping_address')) {
            $validated['shipping_address_line1'] = null;
            $validated['shipping_address_line2'] = null;
            $validated['shipping_city'] = null;
            $validated['shipping_district'] = null;
            $validated['shipping_country'] = null;
        }

        if (!$request->boolean('is_vat_registered')) {
            $validated['vat_number'] = $validated['vat_number'] ?? null;
        }

        return $validated;
    }

    private function generateNextCustomerCode(int $businessId): string
    {
        $next = Customer::where('business_id', $businessId)->count() + 1;
        do {
            $candidate = 'CUST-' . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            $exists = Customer::where('business_id', $businessId)
                ->where('customer_code', $candidate)
                ->exists();
            $next++;
        } while ($exists);

        return $candidate;
    }

    private function duplicateConstraintError(QueryException $e)
    {
        if (str_contains($e->getMessage(), 'customers_biz_tin_uq')) {
            return back()->withInput()->withErrors(['tin' => __('validation.unique', ['attribute' => 'TIN'])]);
        }

        return back()->withInput()->withErrors(['customer_code' => __('validation.unique', ['attribute' => 'customer code'])]);
    }
}
