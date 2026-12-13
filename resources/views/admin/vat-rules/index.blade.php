@extends('layouts.admin')

@section('title', 'VAT Compliance Rules – Super Admin')

@section('content')
<div class="space-y-8">
    <div class="border-b border-neutral-800 pb-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-white">Sri Lankan VAT Rules Engine</h1>
            <p class="text-xs text-neutral-400 mt-1">
                Manage effective-dated statutory VAT rules. Historical rules are preserved and never deleted or overwritten.
            </p>
        </div>
    </div>

    @if ($errors->any())
        <div class="p-4 rounded-xl bg-red-950/70 border border-red-800 text-red-300 text-xs space-y-1">
            @foreach ($errors->all() as $error)
                <div class="flex items-center space-x-2">
                    <i data-lucide="alert-circle" class="w-4 h-4 flex-shrink-0"></i>
                    <span>{{ $error }}</span>
                </div>
            @endforeach
        </div>
    @endif

    <!-- Existing & Historical Rules Table -->
    <div class="rounded-xl bg-neutral-900 border border-neutral-800 overflow-hidden">
        <div class="px-6 py-4 border-b border-neutral-800 flex items-center justify-between">
            <h2 class="text-sm font-semibold text-white">Configured VAT Rules (Effective-Dated)</h2>
            <span class="text-[11px] text-neutral-400 font-mono">{{ $rules->total() }} total rules</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-neutral-950/70 text-neutral-400 uppercase tracking-wider border-b border-neutral-800">
                    <tr>
                        <th class="px-4 py-3">Code / Name</th>
                        <th class="px-4 py-3">Category</th>
                        <th class="px-4 py-3 text-right">Rate</th>
                        <th class="px-4 py-3">Effective Period</th>
                        <th class="px-4 py-3">Legal Reference</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-800/70 text-neutral-300">
                    @foreach($rules as $rule)
                        <tr class="hover:bg-neutral-800/30 transition">
                            <td class="px-4 py-3">
                                <div class="font-mono font-semibold text-white">{{ $rule->code }}</div>
                                <div class="text-[11px] text-neutral-400">{{ $rule->name }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded text-[10px] font-mono bg-neutral-800 text-neutral-200 border border-neutral-700">
                                    {{ $rule->category }}
                                </span>
                                <div class="text-[10px] text-neutral-500 mt-0.5">{{ $rule->supply_type }}</div>
                            </td>
                            <td class="px-4 py-3 text-right font-mono font-bold text-white">
                                {{ number_format($rule->rate, 2) }}%
                            </td>
                            <td class="px-4 py-3 font-mono text-[11px]">
                                <div>From: <span class="text-white">{{ $rule->effective_from->format('Y-m-d') }}</span></div>
                                <div>To: <span class="text-neutral-400">{{ $rule->effective_to ? $rule->effective_to->format('Y-m-d') : 'Open' }}</span></div>
                            </td>
                            <td class="px-4 py-3 max-w-xs">
                                <div class="text-[11px] text-neutral-300">{{ $rule->legal_reference }}</div>
                                @if($rule->description)
                                    <div class="text-[10px] text-neutral-500 mt-0.5">{{ $rule->description }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if($rule->is_active)
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-950 text-emerald-400 border border-emerald-800/60">Active</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-neutral-800 text-neutral-400 border border-neutral-700">Disabled</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <form method="POST" action="{{ route('admin.vat-rules.toggle', $rule) }}">
                                    @csrf
                                    <button type="submit"
                                            class="px-3 py-1 rounded bg-neutral-800 hover:bg-neutral-700 text-neutral-200 text-[11px] font-medium transition">
                                        {{ $rule->is_active ? 'Disable' : 'Enable' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="px-6 py-3 border-t border-neutral-800">
            {{ $rules->links() }}
        </div>
    </div>

    <!-- Add Future-Dated / New VAT Rule -->
    <div class="rounded-xl bg-neutral-900 border border-neutral-800 p-6 space-y-5">
        <h2 class="text-sm font-semibold uppercase tracking-wider text-white border-b border-neutral-800 pb-3">
            Add Effective-Dated VAT Rule
        </h2>

        <form method="POST" action="{{ route('admin.vat-rules.store') }}" class="space-y-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">Rule Code *</label>
                    <input type="text" name="code" value="{{ old('code') }}" required placeholder="e.g. SL_STD_2027"
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">Rule Name *</label>
                    <input type="text" name="name" value="{{ old('name') }}" required placeholder="e.g. Sri Lanka Standard VAT (2027)"
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">Category *</label>
                    <select name="category" class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
                        @foreach($categories as $key => $label)
                            <option value="{{ $key }}" {{ old('category') === $key ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">Supply Type *</label>
                    <select name="supply_type" class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
                        @foreach($supplyTypes as $key => $label)
                            <option value="{{ $key }}" {{ old('supply_type') === $key ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">Rate (%) *</label>
                    <input type="number" step="0.01" min="0" max="100" name="rate" value="{{ old('rate', '18.00') }}" required
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">Status</label>
                    <label class="flex items-center space-x-2 pt-2 text-xs text-neutral-300">
                        <input type="checkbox" name="is_active" value="1" checked class="rounded bg-neutral-950 border-neutral-800">
                        <span>Active</span>
                    </label>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">Effective From *</label>
                    <input type="date" name="effective_from" value="{{ old('effective_from') }}" required
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">Effective To (Optional)</label>
                    <input type="date" name="effective_to" value="{{ old('effective_to') }}"
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">Legal Reference *</label>
                    <input type="text" name="legal_reference" value="{{ old('legal_reference') }}" required placeholder="Act / Gazette No."
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">Description</label>
                <textarea name="description" rows="2" class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">{{ old('description') }}</textarea>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="px-5 py-2 rounded-lg bg-amber-400 text-neutral-950 font-bold text-xs hover:bg-amber-300 transition">
                    Create VAT Rule
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
