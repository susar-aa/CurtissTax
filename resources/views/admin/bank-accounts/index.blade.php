@extends('layouts.admin')

@section('title', 'Bank Accounts – ' . __('app.brand'))

@section('content')
<div class="space-y-6" x-data="{ editingId: null }">
    <div class="border-b border-neutral-800 pb-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-white">Bank Accounts</h1>
            <p class="text-xs text-neutral-400 mt-1">Manage CurtissTax collection bank accounts for future subscription bank transfers.</p>
        </div>

        <form method="GET" action="{{ route('admin.bank-accounts.index') }}" class="flex items-center gap-2">
            <select name="status" onchange="this.form.submit()"
                    class="px-3 py-1.5 rounded-lg bg-neutral-900 border border-neutral-800 text-xs text-white">
                <option value="">All Statuses</option>
                <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active Only</option>
                <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Inactive Only</option>
            </select>
        </form>
    </div>

    @if($errors->any())
        <div class="p-3 rounded-lg bg-red-950/60 border border-red-800 text-xs text-red-300 space-y-1">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <!-- Add New Bank Account -->
    <div class="rounded-xl bg-neutral-900 border border-neutral-800 p-5">
        <h2 class="text-sm font-semibold text-white mb-4">Add Bank Account</h2>
        <form method="POST" action="{{ route('admin.bank-accounts.store') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 items-end">
            @csrf
            <div>
                <label class="block text-[11px] text-neutral-400 mb-1">Bank Name *</label>
                <input type="text" name="bank_name" value="{{ old('bank_name') }}" required
                       placeholder="e.g. Commercial Bank"
                       class="w-full px-3 py-1.5 rounded-lg bg-neutral-950 border border-neutral-800 text-xs text-white">
            </div>
            <div>
                <label class="block text-[11px] text-neutral-400 mb-1">Account Holder Name *</label>
                <input type="text" name="account_holder_name" value="{{ old('account_holder_name') }}" required
                       placeholder="e.g. CurtissTax (Pvt) Ltd"
                       class="w-full px-3 py-1.5 rounded-lg bg-neutral-950 border border-neutral-800 text-xs text-white">
            </div>
            <div>
                <label class="block text-[11px] text-neutral-400 mb-1">Account Number *</label>
                <input type="text" name="account_number" value="{{ old('account_number') }}" required
                       placeholder="e.g. 1000200030"
                       class="w-full px-3 py-1.5 rounded-lg bg-neutral-950 border border-neutral-800 text-xs text-white font-mono">
            </div>
            <div>
                <label class="block text-[11px] text-neutral-400 mb-1">Branch Name *</label>
                <input type="text" name="branch_name" value="{{ old('branch_name') }}" required
                       placeholder="e.g. Colombo 03"
                       class="w-full px-3 py-1.5 rounded-lg bg-neutral-950 border border-neutral-800 text-xs text-white">
            </div>
            <div class="flex items-center justify-between gap-3">
                <label class="inline-flex items-center gap-1.5 text-xs text-neutral-300">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" checked class="rounded bg-neutral-950 border-neutral-700">
                    <span>Active</span>
                </label>
                <button type="submit"
                        class="px-4 py-1.5 rounded-lg bg-white text-neutral-950 text-xs font-semibold hover:bg-neutral-200 transition">
                    Add Account
                </button>
            </div>
        </form>
    </div>

    <!-- Bank Accounts List -->
    <div class="rounded-xl bg-neutral-900 border border-neutral-800 overflow-hidden">
        @if($bankAccounts->isEmpty())
            <div class="p-8 text-center text-xs text-neutral-400">No bank accounts configured yet.</div>
        @else
            <!-- Mobile Card View -->
            <div class="md:hidden divide-y divide-neutral-800">
                @foreach($bankAccounts as $account)
                    <div class="p-4 space-y-2 text-xs">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="font-semibold text-white">{{ $account->bank_name }}</div>
                                <div class="text-[11px] text-neutral-400">{{ $account->account_holder_name }} · {{ $account->branch_name }}</div>
                            </div>
                            @if($account->is_active)
                                <span class="px-2 py-0.5 rounded text-[10px] font-semibold uppercase bg-emerald-950 text-emerald-300 border border-emerald-800">Active</span>
                            @else
                                <span class="px-2 py-0.5 rounded text-[10px] font-semibold uppercase bg-neutral-800 text-neutral-400 border border-neutral-700">Inactive</span>
                            @endif
                        </div>
                        <div class="flex items-center justify-between pt-1">
                            <span class="font-mono text-neutral-200">{{ $account->account_number }}</span>
                            <div class="flex items-center gap-3">
                                <button type="button"
                                        @click="editingId = editingId === {{ $account->id }} ? null : {{ $account->id }}"
                                        class="text-neutral-300 hover:text-white underline">
                                    Edit
                                </button>
                                <form method="POST" action="{{ route('admin.bank-accounts.toggle-status', $account) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="text-amber-400 hover:text-amber-300 underline">
                                        {{ $account->is_active ? 'Deactivate' : 'Activate' }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="border-b border-neutral-800 bg-neutral-950 text-neutral-400 uppercase text-[10px]">
                            <th class="px-4 py-3">Bank Name</th>
                            <th class="px-4 py-3">Account Holder</th>
                            <th class="px-4 py-3">Account Number</th>
                            <th class="px-4 py-3">Branch</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-800">
                        @foreach($bankAccounts as $account)
                            <tr class="hover:bg-neutral-800/40">
                                <td class="px-4 py-3 font-medium text-white">{{ $account->bank_name }}</td>
                                <td class="px-4 py-3 text-neutral-300">{{ $account->account_holder_name }}</td>
                                <td class="px-4 py-3 font-mono text-neutral-200">{{ $account->account_number }}</td>
                                <td class="px-4 py-3 text-neutral-300">{{ $account->branch_name }}</td>
                                <td class="px-4 py-3">
                                    @if($account->is_active)
                                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold uppercase bg-emerald-950 text-emerald-300 border border-emerald-800">Active</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold uppercase bg-neutral-800 text-neutral-400 border border-neutral-700">Inactive</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                                    <button type="button"
                                            @click="editingId = editingId === {{ $account->id }} ? null : {{ $account->id }}"
                                            class="text-neutral-300 hover:text-white underline">
                                        Edit
                                    </button>
                                    <form method="POST" action="{{ route('admin.bank-accounts.toggle-status', $account) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="text-amber-400 hover:text-amber-300 underline">
                                            {{ $account->is_active ? 'Deactivate' : 'Activate' }}
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <tr x-show="editingId === {{ $account->id }}" style="display: none;" class="bg-neutral-950/70">
                                <td colspan="6" class="px-4 py-4">
                                    <form method="POST" action="{{ route('admin.bank-accounts.update', $account) }}"
                                          class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                                        @csrf
                                        @method('PUT')
                                        <div>
                                            <label class="block text-[10px] text-neutral-400 mb-1">Bank Name</label>
                                            <input type="text" name="bank_name" value="{{ $account->bank_name }}" required
                                                   class="w-full px-2.5 py-1.5 rounded bg-neutral-900 border border-neutral-700 text-xs text-white">
                                        </div>
                                        <div>
                                            <label class="block text-[10px] text-neutral-400 mb-1">Account Holder</label>
                                            <input type="text" name="account_holder_name" value="{{ $account->account_holder_name }}" required
                                                   class="w-full px-2.5 py-1.5 rounded bg-neutral-900 border border-neutral-700 text-xs text-white">
                                        </div>
                                        <div>
                                            <label class="block text-[10px] text-neutral-400 mb-1">Account Number</label>
                                            <input type="text" name="account_number" value="{{ $account->account_number }}" required
                                                   class="w-full px-2.5 py-1.5 rounded bg-neutral-900 border border-neutral-700 text-xs text-white font-mono">
                                        </div>
                                        <div>
                                            <label class="block text-[10px] text-neutral-400 mb-1">Branch</label>
                                            <input type="text" name="branch_name" value="{{ $account->branch_name }}" required
                                                   class="w-full px-2.5 py-1.5 rounded bg-neutral-900 border border-neutral-700 text-xs text-white">
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <input type="hidden" name="is_active" value="{{ $account->is_active ? '1' : '0' }}">
                                            <button type="submit" class="px-3 py-1.5 rounded bg-white text-neutral-950 text-xs font-semibold">Save</button>
                                            <button type="button" @click="editingId = null" class="px-3 py-1.5 rounded border border-neutral-700 text-xs text-neutral-300">Cancel</button>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3 border-t border-neutral-800">
                {{ $bankAccounts->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
