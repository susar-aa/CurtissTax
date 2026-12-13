<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PlatformBankAccount;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class AdminBankAccountController extends Controller
{
    public function index(Request $request)
    {
        $query = PlatformBankAccount::select([
            'id',
            'bank_name',
            'account_holder_name',
            'account_number',
            'branch_name',
            'is_active',
            'created_at',
            'updated_at',
        ]);

        if ($request->filled('status')) {
            if ($request->query('status') === 'active') {
                $query->where('is_active', true);
            } elseif ($request->query('status') === 'inactive') {
                $query->where('is_active', false);
            }
        }

        $bankAccounts = $query
            ->orderByDesc('is_active')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.bank-accounts.index', compact('bankAccounts'));
    }

    public function store(Request $request)
    {
        $validated = $this->validateBankAccount($request);

        $duplicate = PlatformBankAccount::where('bank_name', $validated['bank_name'])
            ->where('account_number', $validated['account_number'])
            ->exists();

        if ($duplicate) {
            return back()->withInput()->withErrors([
                'account_number' => 'A bank account with this bank name and account number already exists.',
            ]);
        }

        try {
            $account = PlatformBankAccount::create(array_merge($validated, [
                'is_active' => $request->boolean('is_active', true),
                'created_by_user_id' => auth()->id(),
                'updated_by_user_id' => auth()->id(),
            ]));
        } catch (QueryException $e) {
            return back()->withInput()->withErrors([
                'account_number' => 'A bank account with this bank name and account number already exists.',
            ]);
        }

        AuditLog::create([
            'business_id' => null,
            'user_id' => auth()->id(),
            'event' => 'platform_bank_account_created',
            'auditable_type' => PlatformBankAccount::class,
            'auditable_id' => $account->id,
            'old_values' => null,
            'new_values' => $account->only(['bank_name', 'account_holder_name', 'account_number', 'branch_name', 'is_active']),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()
            ->route('admin.bank-accounts.index')
            ->with('success', 'Bank account created successfully.');
    }

    public function update(Request $request, PlatformBankAccount $bankAccount)
    {
        $validated = $this->validateBankAccount($request);

        $duplicate = PlatformBankAccount::where('bank_name', $validated['bank_name'])
            ->where('account_number', $validated['account_number'])
            ->where('id', '!=', $bankAccount->id)
            ->exists();

        if ($duplicate) {
            return back()->withInput()->withErrors([
                'account_number' => 'Another bank account with this bank name and account number already exists.',
            ]);
        }

        $oldValues = $bankAccount->only(['bank_name', 'account_holder_name', 'account_number', 'branch_name', 'is_active']);

        try {
            $bankAccount->update(array_merge($validated, [
                'is_active' => $request->boolean('is_active', $bankAccount->is_active),
                'updated_by_user_id' => auth()->id(),
            ]));
        } catch (QueryException $e) {
            return back()->withInput()->withErrors([
                'account_number' => 'Another bank account with this bank name and account number already exists.',
            ]);
        }

        AuditLog::create([
            'business_id' => null,
            'user_id' => auth()->id(),
            'event' => 'platform_bank_account_updated',
            'auditable_type' => PlatformBankAccount::class,
            'auditable_id' => $bankAccount->id,
            'old_values' => $oldValues,
            'new_values' => $bankAccount->only(['bank_name', 'account_holder_name', 'account_number', 'branch_name', 'is_active']),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()
            ->route('admin.bank-accounts.index')
            ->with('success', 'Bank account updated successfully.');
    }

    public function toggleStatus(Request $request, PlatformBankAccount $bankAccount)
    {
        $oldValues = ['is_active' => $bankAccount->is_active];
        $bankAccount->update([
            'is_active' => !$bankAccount->is_active,
            'updated_by_user_id' => auth()->id(),
        ]);

        AuditLog::create([
            'business_id' => null,
            'user_id' => auth()->id(),
            'event' => 'platform_bank_account_toggled',
            'auditable_type' => PlatformBankAccount::class,
            'auditable_id' => $bankAccount->id,
            'old_values' => $oldValues,
            'new_values' => ['is_active' => $bankAccount->is_active],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()
            ->route('admin.bank-accounts.index')
            ->with('success', 'Bank account status updated successfully.');
    }

    private function validateBankAccount(Request $request): array
    {
        $validated = $request->validate([
            'bank_name' => ['required', 'string', 'max:150'],
            'account_holder_name' => ['required', 'string', 'max:150'],
            'account_number' => ['required', 'string', 'max:60'],
            'branch_name' => ['required', 'string', 'max:150'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return [
            'bank_name' => trim($validated['bank_name']),
            'account_holder_name' => trim($validated['account_holder_name']),
            'account_number' => preg_replace('/\s+/', '', trim($validated['account_number'])),
            'branch_name' => trim($validated['branch_name']),
        ];
    }
}
