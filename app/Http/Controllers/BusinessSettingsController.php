<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BusinessSetting;
use App\Models\BusinessVatHistory;
use App\Models\TaxInvoiceSequence;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class BusinessSettingsController extends Controller
{
    public function index()
    {
        $business = app('current_business');

        if (!auth()->user()->hasPermission('business.view', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $settings = $business->settings ?: BusinessSetting::firstOrCreate(['business_id' => $business->id]);
        $canManage = auth()->user()->hasPermission('business.manage', $business->id);

        $taxSequence = TaxInvoiceSequence::where('business_id', $business->id)
            ->orderBy('id')
            ->first();

        $vatHistories = $business->vatHistories()
            ->leftJoin('users', 'business_vat_histories.changed_by_user_id', '=', 'users.id')
            ->select([
                'business_vat_histories.id',
                'business_vat_histories.is_vat_registered',
                'business_vat_histories.tin',
                'business_vat_histories.vat_number',
                'business_vat_histories.vat_registered_at',
                'business_vat_histories.created_at',
                'users.name as changed_by_name',
            ])
            ->limit(10)
            ->get();

        $dateFormats = [
            'Y-m-d' => 'YYYY-MM-DD (2026-12-10)',
            'd/m/Y' => 'DD/MM/YYYY (10/12/2026)',
            'd-m-Y' => 'DD-MM-YYYY (10-12-2026)',
            'm/d/Y' => 'MM/DD/YYYY (12/10/2026)',
        ];

        $timezones = [
            'Asia/Colombo' => 'Asia/Colombo (Sri Lanka UTC+05:30)',
            'UTC' => 'UTC (Coordinated Universal Time)',
            'Asia/Singapore' => 'Asia/Singapore (UTC+08:00)',
            'Asia/Dubai' => 'Asia/Dubai (UTC+04:00)',
            'Europe/London' => 'Europe/London (GMT/BST)',
        ];

        return view('app.settings', compact('business', 'settings', 'canManage', 'dateFormats', 'timezones', 'taxSequence', 'vatHistories'));
    }

    /**
     * Serve the current business logo securely from private storage (tenant-isolated).
     */
    public function logo()
    {
        $business = app('current_business');

        if (!auth()->user()->hasPermission('business.view', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        if (empty($business->logo_path) || !Storage::disk('local')->exists($business->logo_path)) {
            abort(404);
        }

        return Storage::disk('local')->response($business->logo_path);
    }

    public function update(Request $request)
    {
        $business = app('current_business');

        if (!auth()->user()->hasPermission('business.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $settings = $business->settings ?: BusinessSetting::firstOrCreate(['business_id' => $business->id]);

        $tinRegex = config('vat.tin_regex', '/^\d{9}$/');
        $vatRegex = config('vat.vat_number_regex', '/^[A-Za-z0-9\-]{6,30}$/');

        $validated = $request->validate([
            // 1. Business Profile
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'registration_number' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9\-\/\s]+$/'],
            'tin' => ['nullable', 'string', "regex:{$tinRegex}"],
            'is_vat_registered' => ['nullable', 'boolean'],
            'vat_number' => ['nullable', 'required_if:is_vat_registered,1', 'string', "regex:{$vatRegex}"],
            'vat_registered_at' => ['nullable', 'date'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],

            // 2. Business Configuration
            'default_app_locale' => ['required', 'in:en,si,ta'],
            'invoice_locale' => ['required', 'in:en,si,ta'],
            'financial_year_start_month' => ['required', 'integer', 'between:1,12'],
            'financial_year_start_day' => ['required', 'integer', 'between:1,31'],
            'date_format' => ['required', 'in:Y-m-d,d/m/Y,d-m-Y,m/d/Y'],
            'timezone' => ['required', 'timezone'],

            // 3. Invoice Configuration (no VAT rates here)
            'invoice_prefix' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-_\/]+$/'],
            'invoice_next_number' => ['required', 'integer', 'min:1', 'max:99999999'],
            'invoice_number_padding' => ['required', 'integer', 'between:1,8'],
            'invoice_footer_notes' => ['nullable', 'string', 'max:1000'],
            'invoice_payment_instructions' => ['nullable', 'string', 'max:1000'],
            'invoice_terms' => ['nullable', 'string', 'max:1000'],

            // Statutory Tax Invoice Numbering (Gazette 2481/22: YYMMM_QQQQ_XXXXX)
            'tax_branch_code' => ['nullable', 'string', 'max:15', 'regex:/^[A-Za-z0-9]{1,15}$/'],
            'tax_reset_policy' => ['nullable', 'in:continuous,monthly,yearly'],
            'tax_padding_length' => ['nullable', 'integer', 'between:1,8'],

            // Bank Details
            'show_bank_details' => ['nullable', 'boolean'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_branch' => ['nullable', 'string', 'max:100'],
            'bank_account_name' => ['nullable', 'string', 'max:100'],
            'bank_account_number' => ['nullable', 'string', 'max:50'],
            'bank_swift_code' => ['nullable', 'string', 'max:30'],
        ], [
            'registration_number.regex' => 'Business Registration Number (BRN) may contain letters, numbers, spaces, hyphens (-), or slashes (/) — e.g., PV 00123456 or PV00123456.',
            'tin.regex' => 'TIN must be a 9-digit number — e.g., 100000000.',
            'vat_number.regex' => 'VAT Registration Number must be 6–30 characters (letters, numbers, or hyphens) — e.g., 100000000-7000.',
            'vat_number.required_if' => 'VAT Registration Number is required when VAT Registered is enabled (e.g., 100000000-7000).',
            'invoice_prefix.regex' => 'Invoice Prefix may contain letters, numbers, hyphens (-), underscores (_), or slashes (/) — e.g., INV-.',
            'tax_branch_code.regex' => 'Tax Branch Code (QQQQ) must be 1–15 letters or numbers with no spaces — e.g., MAIN or COL01.',
        ]);

        // Protect existing invoice sequence from decreasing
        if ((int) $validated['invoice_next_number'] < (int) $settings->invoice_next_number) {
            return back()
                ->withInput()
                ->withErrors([
                    'invoice_next_number' => __('app.invoice_sequence_cannot_decrease', [
                        'current' => $settings->invoice_next_number,
                    ]),
                ]);
        }

        // Handle secure logo upload / removal on private local disk
        $logoPath = $business->logo_path;
        if ($request->boolean('remove_logo') && $logoPath) {
            Storage::disk('local')->delete($logoPath);
            $logoPath = null;
        }

        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            if (@getimagesize($file->getRealPath()) === false) {
                return back()
                    ->withInput()
                    ->withErrors(['logo' => __('app.invalid_logo_file')]);
            }

            if ($logoPath) {
                Storage::disk('local')->delete($logoPath);
            }

            $logoPath = $file->store("business-logos/{$business->id}", 'local');
        }

        $oldValues = array_merge(
            $business->only([
                'name', 'legal_name', 'registration_number', 'tin',
                'vat_number', 'is_vat_registered', 'phone', 'email', 'website', 'city', 'district',
            ]),
            $settings->only([
                'default_app_locale', 'invoice_locale', 'financial_year_start_month',
                'financial_year_start_day', 'date_format', 'timezone',
                'invoice_prefix', 'invoice_next_number', 'invoice_number_padding',
            ])
        );

        $oldVatSnapshot = [
            'is_vat_registered' => (bool) $business->is_vat_registered,
            'tin' => $business->tin,
            'vat_number' => $business->vat_number,
            'vat_registered_at' => $business->vat_registered_at?->toDateString(),
        ];

        $business->update([
            'name' => $validated['name'],
            'legal_name' => !empty($validated['legal_name']) ? $validated['legal_name'] : $validated['name'],
            'registration_number' => $validated['registration_number'] ?? null,
            'tin' => $validated['tin'] ?? null,
            'vat_number' => $validated['vat_number'] ?? null,
            'vat_registered_at' => $validated['vat_registered_at'] ?? null,
            'is_vat_registered' => $request->boolean('is_vat_registered'),
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'website' => $validated['website'] ?? null,
            'address_line1' => $validated['address_line1'] ?? null,
            'address_line2' => $validated['address_line2'] ?? null,
            'city' => $validated['city'] ?? null,
            'district' => $validated['district'] ?? null,
            'province' => $validated['province'] ?? null,
            'postal_code' => $validated['postal_code'] ?? null,
            'currency' => 'LKR',
            'logo_path' => $logoPath,
        ]);

        $settings->fill([
            'default_app_locale' => $validated['default_app_locale'],
            'invoice_locale' => $validated['invoice_locale'],
            'financial_year_start_month' => $validated['financial_year_start_month'],
            'financial_year_start_day' => $validated['financial_year_start_day'],
            'date_format' => $validated['date_format'],
            'timezone' => $validated['timezone'],
            'invoice_prefix' => $validated['invoice_prefix'],
            'invoice_next_number' => $validated['invoice_next_number'],
            'invoice_number_padding' => $validated['invoice_number_padding'],
            'invoice_footer_notes' => $validated['invoice_footer_notes'] ?? null,
            'invoice_payment_instructions' => $validated['invoice_payment_instructions'] ?? null,
            'invoice_terms' => $validated['invoice_terms'] ?? null,
            'show_bank_details' => $request->boolean('show_bank_details'),
            'bank_name' => $validated['bank_name'] ?? null,
            'bank_branch' => $validated['bank_branch'] ?? null,
            'bank_account_name' => $validated['bank_account_name'] ?? null,
            'bank_account_number' => $validated['bank_account_number'] ?? null,
            'bank_swift_code' => $validated['bank_swift_code'] ?? null,
        ])->save();

        $newVatSnapshot = [
            'is_vat_registered' => (bool) $business->is_vat_registered,
            'tin' => $business->tin,
            'vat_number' => $business->vat_number,
            'vat_registered_at' => $business->vat_registered_at?->toDateString(),
        ];

        if ($oldVatSnapshot !== $newVatSnapshot) {
            $effectiveFrom = !empty($newVatSnapshot['vat_registered_at'])
                ? $newVatSnapshot['vat_registered_at']
                : now()->toDateString();

            $openHistory = BusinessVatHistory::where('business_id', $business->id)
                ->whereNull('effective_to')
                ->orderByDesc('id')
                ->first();

            if ($openHistory) {
                $closeDate = Carbon::parse($effectiveFrom)->subDay()->toDateString();
                if ($openHistory->effective_from && $closeDate < $openHistory->effective_from->toDateString()) {
                    $closeDate = $openHistory->effective_from->toDateString();
                }
                $openHistory->update(['effective_to' => $closeDate]);
            }

            BusinessVatHistory::create([
                'business_id' => $business->id,
                'is_vat_registered' => $newVatSnapshot['is_vat_registered'],
                'tin' => $newVatSnapshot['tin'],
                'vat_number' => $newVatSnapshot['vat_number'],
                'vat_registered_at' => $newVatSnapshot['vat_registered_at'],
                'effective_from' => $effectiveFrom,
                'effective_to' => null,
                'changed_by_user_id' => auth()->id(),
                'reason' => $newVatSnapshot['is_vat_registered'] ? 'VAT registration updated' : 'Non-VAT / deregistration updated',
            ]);
        }

        if (!empty($validated['tax_branch_code'])) {
            $branchCode = strtoupper(trim($validated['tax_branch_code']));
            $taxSeq = TaxInvoiceSequence::firstOrCreate(
                ['business_id' => $business->id, 'branch_code' => $branchCode],
                ['reset_policy' => 'continuous', 'next_serial' => 1, 'padding_length' => 1]
            );
            $taxSeq->update([
                'reset_policy' => $validated['tax_reset_policy'] ?? $taxSeq->reset_policy,
                'padding_length' => $validated['tax_padding_length'] ?? $taxSeq->padding_length,
            ]);
        }

        $newValues = array_merge(
            $business->only([
                'name', 'legal_name', 'registration_number', 'tin',
                'vat_number', 'is_vat_registered', 'phone', 'email', 'website', 'city', 'district',
            ]),
            $settings->only([
                'default_app_locale', 'invoice_locale', 'financial_year_start_month',
                'financial_year_start_day', 'date_format', 'timezone',
                'invoice_prefix', 'invoice_next_number', 'invoice_number_padding',
            ])
        );

        AuditLog::log('business_settings_updated', $business, $oldValues, $newValues);

        return redirect()->route('app.settings.index')
            ->with('success', __('app.settings_saved_success'));
    }
}
