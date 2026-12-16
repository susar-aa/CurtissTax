<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
<meta charset="UTF-8">
<title>{{ $invoice->invoice_number ?: ('DRAFT-' . $invoice->id) }}</title>
<style>
    @page { size: A4 portrait; margin: 14mm 14mm 18mm 14mm; margin-footer: 7mm; }
    body { font-family: {{ $fontFamily }}; font-size: 8.8pt; line-height: 1.5; color: #17201e; margin: 0; padding: 0; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; padding: 0; text-align: left; }
    .r { text-align: right; }
    .nw { white-space: nowrap; }
    .muted { color: #68756f; }
    .small { font-size: 7.8pt; }
    .draft { background-color: #fef3c7; color: #92400e; padding: 7px; text-align: center; font-weight: bold; }
    .gap { height: 8mm; line-height: 8mm; font-size: 1pt; }
    .title { font-size: 27pt; color: #0f6b5c; line-height: 1.1; }
    .number { font-size: 11pt; font-weight: bold; }
    .supplier { font-size: 12.5pt; font-weight: bold; }
    .label { font-size: 7.8pt; font-weight: bold; color: #0f6b5c; padding-bottom: 4px; }
    .party { font-size: 11.5pt; font-weight: bold; }
    td.due { background-color: #0f6b5c; color: #ffffff; padding: 14px 16px; }
    .amount { font-size: 21pt; font-weight: bold; color: #ffffff; line-height: 1.3; }
    .facts td { border-top: 1px solid #dce5e1; border-bottom: 1px solid #dce5e1; padding: 9px 6px 9px 0; }
    .body { padding-top: 0; }
    .items th { font-size: 7.8pt; font-weight: normal; color: #68756f; border-bottom: 1.5px solid #17201e; padding: 0 5px 6px 5px; white-space: nowrap; }
    .items td { font-size: 8.5pt; padding: 11px 5px; border-bottom: 1px solid #e6ece9; }
    .items th.r, .items td.r { text-align: right; }
    .items tr { page-break-inside: avoid; }
    .totals td { padding: 3px 5px; }
    .totals td.grand { background-color: #eef6f3; border-top: 2px solid #0f6b5c; color: #0f6b5c; font-size: 12.5pt; font-weight: bold; padding: 10px 8px; }
    .sig { border-top: 1px solid #9aa8a2; padding-top: 4px; text-align: center; }
    .foot { text-align: center; font-size: 7.5pt; color: #68756f; border-top: 1px solid #dce5e1; padding-top: 6px; }
</style>
</head>
<body>
@php
    $logoDataUri = null;
    $disk = \Illuminate\Support\Facades\Storage::disk('local');
    if (!empty($business->logo_path) && $disk->exists($business->logo_path)) {
        $mime = $disk->mimeType($business->logo_path) ?: 'image/png';
        $logoDataUri = 'data:' . $mime . ';base64,' . base64_encode($disk->get($business->logo_path));
    }

    $cleanSupplierAddress = $invoice->supplier_address
        ? implode(', ', array_unique(array_filter(array_map('trim', explode(',', $invoice->supplier_address)))))
        : '';

    $hasIntegralExemptDisclosure = false;
    $hasDiscount = (float) $invoice->discount_total > 0;
    $hasNonStandardBreakdown = (float) $invoice->zero_rated_amount > 0
        || (float) $invoice->exempt_amount > 0
        || (float) $invoice->out_of_scope_amount > 0;

    $money = fn ($value) => number_format((float) $value, 2);

    $facts = array_filter([
        __('app.tax_invoice_date') => $invoice->invoice_date->format($dateFormat),
        __('app.tax_invoice_supply_date') => $invoice->supply_date->format($dateFormat),
        __('app.tax_invoice_due_date') => $invoice->due_date?->format($dateFormat),
        __('app.tax_invoice_payment_terms') => $invoice->payment_terms,
        __('app.tax_invoice_pricing_mode') => $invoice->pricing_mode === 'inclusive' ? __('app.tax_invoice_vat_inclusive') : __('app.tax_invoice_vat_exclusive'),
    ]);
@endphp

<htmlpagefooter name="invoiceFooter">
    <div class="foot">{{ $business->settings?->invoice_footer_notes ?: __('app.tax_invoice_generated_by', ['app' => 'CurtissTax']) }}</div>
</htmlpagefooter>
<sethtmlpagefooter name="invoiceFooter" value="on" />

@if($invoice->isDraft())
    <div class="draft">{{ __('app.tax_invoice_pdf_draft_notice') }}</div>
    <div class="gap">&nbsp;</div>
@endif

{{-- Masthead: document identity left, supplier right --}}
<table>
    <tr>
        <td style="width: 45%;">
            <span class="title">{{ __('app.tax_invoice_title') }}</span><br>
            <span class="number">{{ $invoice->invoice_number ?: __('app.tax_invoice_status_draft') }}</span><br>
            <span class="small muted">{{ __('app.sample_original_buyer') }}</span>
        </td>
        <td class="r" style="padding-right: 10px;">
            <span class="supplier">{{ $invoice->supplier_legal_name ?: $invoice->supplier_name }}</span>
            <div class="small muted">
                @if($invoice->supplier_legal_name && $invoice->supplier_legal_name !== $invoice->supplier_name)
                    {{ __('app.tax_invoice_trading_as') }}: {{ $invoice->supplier_name }}<br>
                @endif
                @if($cleanSupplierAddress) {{ $cleanSupplierAddress }}<br> @endif
                @if($invoice->supplier_phone) Tel: {{ $invoice->supplier_phone }}<br> @endif
                @if($invoice->supplier_email) {{ $invoice->supplier_email }}<br> @endif
                @if($invoice->supplier_tin) TIN: {{ $invoice->supplier_tin }}<br> @endif
                @if($invoice->supplier_vat_number) VAT Reg. No.: {{ $invoice->supplier_vat_number }} @endif
            </div>
        </td>
        @if($logoDataUri)
            <td class="r" style="width: 19mm;"><img src="{{ $logoDataUri }}" alt="" style="max-width: 18mm; max-height: 18mm;"></td>
        @endif
    </tr>
</table>
<div class="gap">&nbsp;</div>

{{-- Buyer, delivery and amount payable --}}
<table>
    <tr>
        <td style="width: 34%; padding-right: 12px;">
            <div class="label">{{ __('app.tax_invoice_bill_to') }}</div>
            <span class="party">{{ $invoice->customer_name }}</span>
            <div class="small muted">
                @if($invoice->customer_billing_address) {{ $invoice->customer_billing_address }}<br> @endif
                @if($invoice->customer_phone) {{ $invoice->customer_phone }}<br> @endif
                @if($invoice->customer_email) {{ $invoice->customer_email }}<br> @endif
                @if($invoice->customer_tin) TIN: {{ $invoice->customer_tin }}<br> @endif
                @if($invoice->customer_vat_number) VAT: {{ $invoice->customer_vat_number }} @endif
            </div>
        </td>
        <td style="width: 26%; padding-right: 12px;">
            @if($invoice->customer_shipping_address)
                <div class="label">{{ __('app.shipping_address') }}</div>
                <span class="small">{{ $invoice->customer_shipping_address }}</span>
            @endif
        </td>
        <td class="due r" style="width: 40%;">
            <span class="small" style="color: #ffffff;">{{ __('app.tax_invoice_grand_total') }}</span><br>
            <span class="amount">LKR {{ $money($invoice->grand_total) }}</span><br>
            <span class="small" style="color: #ffffff;">Sri Lankan Rupee</span>
        </td>
    </tr>
</table>
<div class="gap">&nbsp;</div>

{{-- Key facts --}}
<table class="facts">
    <tr>
        @foreach($facts as $label => $value)
            <td><span class="small muted">{{ $label }}</span><br><strong>{{ $value }}</strong></td>
        @endforeach
    </tr>
</table>
<div class="gap">&nbsp;</div>

{{-- Line items --}}
<table class="items">
    <thead>
        <tr>
            <th style="width: {{ $hasDiscount ? '25%' : '35%' }};">{{ __('app.description') }}</th>
            <th class="r" style="width: 9%;">{{ __('app.quantity') }}</th>
            <th class="r" style="width: 12%;">{{ __('app.unit_price') }}</th>
            @if($hasDiscount)
                <th class="r" style="width: 10%;">{{ __('app.discount') }}</th>
            @endif
            <th class="r" style="width: 13%;">Excl. VAT</th>
            <th class="r" style="width: 7%;">VAT %</th>
            <th class="r" style="width: 11%;">VAT Amt</th>
            <th class="r" style="width: 13%;">Total</th>
        </tr>
    </thead>
    <tbody>
        @foreach($invoice->items as $item)
            @php
                $isDisclosedIntegral = $item->is_integral_to_taxable_supply
                    && in_array($item->vat_category, ['exempt', 'out_of_scope'], true);
                $hasIntegralExemptDisclosure = $hasIntegralExemptDisclosure || $isDisclosedIntegral;
                $shortVatLabel = match ($item->vat_category) {
                    'standard' => number_format((float) $item->vat_rate, 0) . '%',
                    'zero_rated' => '0%',
                    'exempt' => 'Exempt',
                    'out_of_scope' => 'N/A',
                    default => __('app.vat_cat_' . $item->vat_category),
                };
                $qty = rtrim(rtrim(number_format((float) $item->quantity, 4, '.', ','), '0'), '.');
            @endphp
            <tr>
                <td>
                    <strong>{{ $item->description }}@if($isDisclosedIntegral) *@endif</strong>
                    @if($item->item_code) <br><span class="small muted">{{ $item->item_code }}</span> @endif
                </td>
                <td class="r nw">{{ $qty }} {{ $item->unit_of_measure }}</td>
                <td class="r nw">{{ $money($item->unit_price) }}</td>
                @if($hasDiscount)
                    <td class="r nw">{{ (float) $item->discount_amount > 0 ? $money($item->discount_amount) : '—' }}</td>
                @endif
                <td class="r nw">{{ $money($item->net_amount) }}</td>
                <td class="r nw muted">{{ $shortVatLabel }}</td>
                <td class="r nw">{{ $money($item->vat_amount) }}</td>
                <td class="r nw"><strong>{{ $money($item->gross_amount) }}</strong></td>
            </tr>
        @endforeach
    </tbody>
</table>
@if($hasIntegralExemptDisclosure)
    <div class="small muted">* {{ __('app.tax_invoice_integral_disclosure_badge') }}</div>
@endif
<div class="gap">&nbsp;</div>

{{-- Notes and totals --}}
<table style="page-break-inside: avoid;">
    <tr>
        <td style="width: 52%; padding-right: 8mm;">
            @if($invoice->show_bank_details && !empty($invoice->bank_details_snapshot))
                @php $bank = $invoice->bank_details_snapshot; @endphp
                <table>
                    <tr><td class="label">{{ __('app.bank_details') }}</td></tr>
                    <tr><td class="body small" style="padding-bottom: 10px;">
                        <strong>{{ $bank['bank_name'] ?? '' }}</strong>{{ !empty($bank['bank_branch']) ? ', ' . $bank['bank_branch'] : '' }}<br>
                        @if(!empty($bank['bank_account_name'])) {{ __('app.account_name') }}: {{ $bank['bank_account_name'] }}<br> @endif
                        @if(!empty($bank['bank_account_number'])) {{ __('app.account_number') }}: <strong>{{ $bank['bank_account_number'] }}</strong><br> @endif
                        @if(!empty($bank['bank_swift_code'])) SWIFT: {{ $bank['bank_swift_code'] }} @endif
                    </td></tr>
                </table>
            @endif
            @foreach(['payment_instructions' => 'app.payment_instructions', 'terms' => 'app.terms_and_conditions', 'notes' => 'app.notes'] as $field => $label)
                @if($invoice->{$field})
                    <table>
                        <tr><td class="label">{{ __($label) }}</td></tr>
                        <tr><td class="body small" style="padding-bottom: 10px;">{{ $invoice->{$field} }}</td></tr>
                    </table>
                @endif
            @endforeach
        </td>
        <td style="width: 48%;">
            @php
                $rows = [[__('app.tax_invoice_subtotal'), 'LKR ' . $money($invoice->subtotal_before_discount)]];
                if ($hasDiscount) {
                    $rows[] = [__('app.discount'), '- LKR ' . $money($invoice->discount_total)];
                    $rows[] = [__('app.tax_invoice_net_total'), 'LKR ' . $money($invoice->net_total)];
                }
                if ($hasNonStandardBreakdown && (float) $invoice->taxable_amount > 0) {
                    $rows[] = [__('app.tax_invoice_taxable_amount'), 'LKR ' . $money($invoice->taxable_amount)];
                }
                foreach (['zero_rated', 'exempt', 'out_of_scope'] as $category) {
                    if ((float) $invoice->{$category . '_amount'} > 0) {
                        $rows[] = [__('app.vat_cat_' . $category), 'LKR ' . $money($invoice->{$category . '_amount'})];
                    }
                }
                $rows[] = [__('app.vat_amount'), 'LKR ' . $money($invoice->vat_total)];
            @endphp
            <table class="totals">
                @foreach($rows as [$label, $value])
                    <tr><td class="muted">{{ $label }}</td><td class="r nw">{{ $value }}</td></tr>
                @endforeach
                <tr>
                    <td class="grand">{{ __('app.tax_invoice_grand_total') }}</td>
                    <td class="grand r nw">LKR {{ $money($invoice->grand_total) }}</td>
                </tr>
            </table>
        </td>
    </tr>
</table>

{{-- Signatures --}}
<table style="page-break-inside: avoid;">
    <tr><td colspan="3" style="height: 24mm;">&nbsp;</td></tr>
    <tr>
        <td class="sig small muted" style="width: 36%;">Customer Acknowledgement</td>
        <td style="width: 28%;"></td>
        <td class="sig small muted" style="width: 36%;">Authorized Signature / Company Stamp</td>
    </tr>
</table>
</body>
</html>