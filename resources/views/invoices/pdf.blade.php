<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="UTF-8">
    <title>{{ $invoice->invoice_number ?: ('DRAFT-' . $invoice->id) }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 14mm 14mm 20mm 14mm;
            footer: html_invoiceFooter;
        }
        body {
            font-family: {{ $fontFamily }};
            font-size: 9pt;
            color: #1F2937;
            background-color: #FFFFFF;
            line-height: 1.45;
            margin: 0;
            padding: 0;
        }
        .draft-banner {
            background-color: #FEF3C7;
            color: #92400E;
            border: 1px solid #F59E0B;
            padding: 6px 12px;
            font-size: 8.5pt;
            font-weight: bold;
            text-align: center;
            margin-bottom: 14px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
            border-top: 3px solid #172033;
            border-bottom: 1px solid #E5E7EB;
        }
        .header-table > tbody > tr > td {
            vertical-align: top;
            padding-top: 14px;
            padding-bottom: 14px;
        }
        .brand-row {
            width: 100%;
            border-collapse: collapse;
        }
        .brand-row td {
            padding: 0;
            vertical-align: top;
        }
        .supplier-name {
            font-size: 14.5pt;
            font-weight: bold;
            color: #172033;
            margin-bottom: 3px;
            line-height: 1.2;
        }
        .meta-line {
            font-size: 8.2pt;
            color: #4B5563;
            line-height: 1.45;
            word-wrap: break-word;
        }
        .tax-ids {
            margin-top: 5px;
            font-size: 8.2pt;
            color: #172033;
            line-height: 1.45;
        }
        .doc-title {
            font-size: 19pt;
            font-weight: bold;
            letter-spacing: 0.7px;
            color: #172033;
            text-align: right;
            line-height: 1.1;
            margin-bottom: 3px;
        }
        .doc-designation {
            font-size: 7pt;
            font-weight: bold;
            letter-spacing: 0.9px;
            text-transform: uppercase;
            color: #6B7280;
            text-align: right;
            margin-bottom: 10px;
        }
        .doc-meta-table {
            width: 100%;
            border-collapse: collapse;
        }
        .doc-meta-table td {
            padding: 2px 0;
            font-size: 8.3pt;
            vertical-align: top;
        }
        .doc-meta-table td.m-label {
            text-align: right;
            color: #6B7280;
            padding-right: 10px;
            white-space: nowrap;
        }
        .doc-meta-table td.m-val {
            text-align: right;
            font-weight: bold;
            color: #172033;
            word-break: break-all;
        }
        .two-col {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        .two-col td.party-col {
            width: 48%;
            vertical-align: top;
            padding: 0;
        }
        .two-col td.spacer {
            width: 4%;
        }
        .section-label {
            font-size: 7pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.9px;
            color: #172033;
            border-bottom: 1px solid #E5E7EB;
            padding-bottom: 4px;
            margin-bottom: 7px;
        }
        .buyer-name {
            font-size: 10pt;
            font-weight: bold;
            color: #172033;
            margin-bottom: 3px;
        }
        .details-kv {
            width: 100%;
            border-collapse: collapse;
        }
        .details-kv td {
            padding: 2.5px 0;
            font-size: 8.2pt;
            vertical-align: top;
        }
        .details-kv td.k {
            color: #6B7280;
            width: 40%;
            padding-right: 8px;
        }
        .details-kv td.v {
            color: #172033;
            font-weight: bold;
            text-align: right;
            word-wrap: break-word;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
            table-layout: fixed;
        }
        .items-table thead {
            display: table-header-group;
        }
        .items-table th {
            background-color: #172033;
            color: #FFFFFF;
            font-size: 7pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.35px;
            padding: 8px 6px;
            text-align: left;
            border-bottom: 2px solid #172033;
        }
        .items-table th.num,
        .items-table td.num {
            text-align: right;
        }
        .items-table tbody tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .items-table td {
            padding: 9px 6px;
            font-size: 8.3pt;
            border-bottom: 1px solid #E5E7EB;
            vertical-align: top;
            color: #1F2937;
            word-wrap: break-word;
        }
        .items-table tr.alt td {
            background-color: #F9FAFB;
        }
        .item-desc {
            font-weight: bold;
            color: #172033;
        }
        .item-sub {
            font-size: 7.3pt;
            color: #6B7280;
            margin-top: 2px;
        }
        .integral-footnote {
            font-size: 7.5pt;
            color: #4B5563;
            margin-bottom: 14px;
            padding: 5px 8px;
            background-color: #F9FAFB;
            border-left: 2px solid #172033;
        }
        .summary-wrap {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .summary-wrap td.left-notes {
            width: 52%;
            vertical-align: top;
            padding-right: 20px;
        }
        .summary-wrap td.right-totals {
            width: 48%;
            vertical-align: top;
        }
        .note-block {
            margin-bottom: 11px;
            font-size: 8pt;
            color: #374151;
            line-height: 1.45;
            word-wrap: break-word;
        }
        .totals-table {
            width: 100%;
            border-collapse: collapse;
        }
        .totals-table td {
            padding: 6px 10px;
            font-size: 8.5pt;
            border-bottom: 1px solid #E5E7EB;
        }
        .totals-table td.label {
            color: #4B5563;
        }
        .totals-table td.value {
            text-align: right;
            font-weight: bold;
            color: #172033;
            white-space: nowrap;
        }
        .totals-table tr.grand td,
        .totals-table tr.grand td.value {
            background-color: #172033;
            color: #FFFFFF;
            font-size: 10.5pt;
            font-weight: bold;
            padding: 10px 10px;
            border-bottom: none;
        }
        .signature-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 28px;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .signature-table td {
            vertical-align: bottom;
            font-size: 7.8pt;
            color: #4B5563;
        }
        .sig-space {
            height: 28px;
        }
        .sig-line {
            border-top: 1px solid #9CA3AF;
            padding-top: 5px;
            text-align: center;
        }
        .page-footer {
            border-top: 1px solid #E5E7EB;
            padding-top: 6px;
            font-size: 7.4pt;
            color: #6B7280;
            width: 100%;
            border-collapse: collapse;
        }
    </style>
</head>
<body>
    @php
        $logoDataUri = null;
        if (!empty($business->logo_path) && \Illuminate\Support\Facades\Storage::disk('local')->exists($business->logo_path)) {
            $mime = \Illuminate\Support\Facades\Storage::disk('local')->mimeType($business->logo_path) ?: 'image/png';
            $logoDataUri = 'data:' . $mime . ';base64,' . base64_encode(\Illuminate\Support\Facades\Storage::disk('local')->get($business->logo_path));
        }

        $cleanSupplierAddress = $invoice->supplier_address
            ? implode(', ', array_unique(array_filter(array_map('trim', explode(',', $invoice->supplier_address)))))
            : '';

        $hasIntegralExemptDisclosure = false;
        $hasDiscount = (float) $invoice->discount_total > 0;
        $hasNonStandardBreakdown = (float) $invoice->zero_rated_amount > 0
            || (float) $invoice->exempt_amount > 0
            || (float) $invoice->out_of_scope_amount > 0;
    @endphp

    <htmlpagefooter name="invoiceFooter">
        <table class="page-footer">
            <tr>
                <td style="width: 82%; text-align: left;">
                    {{ $business->settings?->invoice_footer_notes ?: __('app.tax_invoice_generated_by', ['app' => 'CurtissTax']) }}
                </td>
                <td style="width: 18%; text-align: right; white-space: nowrap;">
                    Page {PAGENO} / {nbpg}
                </td>
            </tr>
        </table>
    </htmlpagefooter>

    @if($invoice->isDraft())
        <div class="draft-banner">{{ __('app.tax_invoice_pdf_draft_notice') }}</div>
    @endif

    <table class="header-table">
        <tr>
            <td style="width: 56%; padding-right: 14px;">
                <table class="brand-row">
                    <tr>
                        @if($logoDataUri)
                            <td style="width: 60px; padding-right: 12px;">
                                <img src="{{ $logoDataUri }}" alt="" style="max-width: 52px; max-height: 52px; width: auto; height: auto;">
                            </td>
                        @endif
                        <td>
                            <div class="supplier-name">{{ $invoice->supplier_legal_name ?: $invoice->supplier_name }}</div>
                            @if($invoice->supplier_legal_name && $invoice->supplier_legal_name !== $invoice->supplier_name)
                                <div class="meta-line">{{ __('app.tax_invoice_trading_as') }}: {{ $invoice->supplier_name }}</div>
                            @endif
                            @if($cleanSupplierAddress)
                                <div class="meta-line">{{ $cleanSupplierAddress }}</div>
                            @endif
                            @if($invoice->supplier_phone || $invoice->supplier_email)
                                <div class="meta-line">
                                    {{ $invoice->supplier_phone ? __('app.phone') . ': ' . $invoice->supplier_phone : '' }}
                                    {{ ($invoice->supplier_phone && $invoice->supplier_email) ? '  |  ' : '' }}
                                    {{ $invoice->supplier_email ? __('app.email') . ': ' . $invoice->supplier_email : '' }}
                                </div>
                            @endif
                            @if($invoice->supplier_tin || $invoice->supplier_vat_number)
                                <div class="tax-ids">
                                    @if($invoice->supplier_tin)
                                        <span><strong>TIN:</strong> {{ $invoice->supplier_tin }}</span>
                                    @endif
                                    @if($invoice->supplier_tin && $invoice->supplier_vat_number)
                                        &nbsp;&nbsp;|&nbsp;&nbsp;
                                    @endif
                                    @if($invoice->supplier_vat_number)
                                        <span><strong>VAT Reg. No.:</strong> {{ $invoice->supplier_vat_number }}</span>
                                    @endif
                                </div>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
            <td style="width: 44%; text-align: right;">
                <div class="doc-title">{{ __('app.tax_invoice_title') }}</div>
                <div class="doc-designation">{{ __('app.sample_original_buyer') }}</div>
                <table class="doc-meta-table">
                    <tr>
                        <td class="m-label">{{ __('app.tax_invoice_number') }}</td>
                        <td class="m-val">{{ $invoice->invoice_number ?: __('app.tax_invoice_status_draft') }}</td>
                    </tr>
                    <tr>
                        <td class="m-label">{{ __('app.tax_invoice_date') }}</td>
                        <td class="m-val">{{ $invoice->invoice_date->format($dateFormat) }}</td>
                    </tr>
                    <tr>
                        <td class="m-label">{{ __('app.tax_invoice_supply_date') }}</td>
                        <td class="m-val">{{ $invoice->supply_date->format($dateFormat) }}</td>
                    </tr>
                    @if($invoice->due_date)
                        <tr>
                            <td class="m-label">{{ __('app.tax_invoice_due_date') }}</td>
                            <td class="m-val">{{ $invoice->due_date->format($dateFormat) }}</td>
                        </tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    <table class="two-col">
        <tr>
            <td class="party-col">
                <div class="section-label">{{ __('app.tax_invoice_bill_to') }}</div>
                <div class="buyer-name">{{ $invoice->customer_name }}</div>
                @if($invoice->customer_billing_address)
                    <div class="meta-line">{{ $invoice->customer_billing_address }}</div>
                @endif
                @if($invoice->customer_tin || $invoice->customer_vat_number)
                    <div class="meta-line" style="margin-top: 3px; color: #172033;">
                        @if($invoice->customer_tin)
                            <strong>TIN:</strong> {{ $invoice->customer_tin }}
                        @endif
                        @if($invoice->customer_tin && $invoice->customer_vat_number)
                            &nbsp;&nbsp;|&nbsp;&nbsp;
                        @endif
                        @if($invoice->customer_vat_number)
                            <strong>VAT Reg. No.:</strong> {{ $invoice->customer_vat_number }}
                        @endif
                    </div>
                @endif
                @if($invoice->customer_phone || $invoice->customer_email)
                    <div class="meta-line" style="margin-top: 2px;">
                        {{ $invoice->customer_phone ? __('app.phone') . ': ' . $invoice->customer_phone : '' }}
                        {{ ($invoice->customer_phone && $invoice->customer_email) ? '  |  ' : '' }}
                        {{ $invoice->customer_email ? __('app.email') . ': ' . $invoice->customer_email : '' }}
                    </div>
                @endif
            </td>
            <td class="spacer"></td>
            <td class="party-col">
                <div class="section-label">{{ __('app.tax_invoice_details') }}</div>
                <table class="details-kv">
                    <tr>
                        <td class="k">Currency</td>
                        <td class="v">{{ $invoice->currency ?: 'LKR' }}</td>
                    </tr>
                    <tr>
                        <td class="k">{{ __('app.tax_invoice_pricing_mode') }}</td>
                        <td class="v">{{ $invoice->pricing_mode === 'inclusive' ? __('app.tax_invoice_vat_inclusive') : __('app.tax_invoice_vat_exclusive') }}</td>
                    </tr>
                    @if($invoice->payment_terms)
                        <tr>
                            <td class="k">{{ __('app.tax_invoice_payment_terms') }}</td>
                            <td class="v">{{ $invoice->payment_terms }}</td>
                        </tr>
                    @endif
                    @if($invoice->customer_shipping_address)
                        <tr>
                            <td class="k">{{ __('app.shipping_address') }}</td>
                            <td class="v">{{ $invoice->customer_shipping_address }}</td>
                        </tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 4%;">#</th>
                <th style="width: {{ $hasDiscount ? '27%' : '34%' }};">{{ __('app.description') }}</th>
                <th class="num" style="width: {{ $hasDiscount ? '9%' : '10%' }};">{{ __('app.quantity') }}</th>
                <th class="num" style="width: {{ $hasDiscount ? '11%' : '12%' }};">{{ __('app.unit_price') }}</th>
                @if($hasDiscount)
                    <th class="num" style="width: 9%;">{{ __('app.discount') }}</th>
                @endif
                <th class="num" style="width: 11%;">{{ __('app.tax_invoice_excl_vat') }}</th>
                <th class="num" style="width: 9%;">VAT</th>
                <th class="num" style="width: 9%;">{{ __('app.vat_amount') }}</th>
                <th class="num" style="width: 11%;">{{ __('app.line_total') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->items as $idx => $item)
                @php
                    $isDisclosedIntegral = $item->is_integral_to_taxable_supply
                        && in_array($item->vat_category, ['exempt', 'out_of_scope'], true);
                    if ($isDisclosedIntegral) {
                        $hasIntegralExemptDisclosure = true;
                    }
                    $vatLabel = match ($item->vat_category) {
                        'standard' => number_format((float) $item->vat_rate, 2) . '% Std',
                        'zero_rated' => '0.00% Zero',
                        'exempt' => 'Exempt',
                        'out_of_scope' => 'Out of Scope',
                        default => __('app.vat_cat_' . $item->vat_category),
                    };
                    $qtyFormatted = rtrim(rtrim(number_format((float) $item->quantity, 4, '.', ','), '0'), '.');
                @endphp
                <tr class="{{ $idx % 2 === 1 ? 'alt' : '' }}">
                    <td style="color: #6B7280;">{{ $item->line_number }}</td>
                    <td>
                        <div class="item-desc">
                            {{ $item->description }}@if($isDisclosedIntegral) *@endif
                        </div>
                        @if($item->item_code)
                            <div class="item-sub">{{ $item->item_code }}</div>
                        @endif
                    </td>
                    <td class="num" style="white-space: nowrap;">{{ $qtyFormatted }}{{ $item->unit_of_measure ? ' ' . $item->unit_of_measure : '' }}</td>
                    <td class="num" style="white-space: nowrap;">{{ number_format((float) $item->unit_price, 2) }}</td>
                    @if($hasDiscount)
                        <td class="num" style="white-space: nowrap;">{{ (float) $item->discount_amount > 0 ? number_format((float) $item->discount_amount, 2) : '—' }}</td>
                    @endif
                    <td class="num" style="white-space: nowrap;">{{ number_format((float) $item->net_amount, 2) }}</td>
                    <td class="num" style="color: #4B5563;">{{ $vatLabel }}</td>
                    <td class="num" style="white-space: nowrap;">{{ number_format((float) $item->vat_amount, 2) }}</td>
                    <td class="num" style="white-space: nowrap;"><strong>{{ number_format((float) $item->gross_amount, 2) }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if($hasIntegralExemptDisclosure)
        <div class="integral-footnote">* {{ __('app.tax_invoice_integral_disclosure_badge') }}</div>
    @endif

    <table class="summary-wrap">
        <tr>
            <td class="left-notes">
                @if($invoice->show_bank_details && !empty($invoice->bank_details_snapshot))
                    @php $bank = $invoice->bank_details_snapshot; @endphp
                    <div class="note-block">
                        <div class="section-label">{{ __('app.bank_details') }}</div>
                        <div>
                            <strong>{{ $bank['bank_name'] ?? '' }}</strong>{{ !empty($bank['bank_branch']) ? ' — ' . $bank['bank_branch'] : '' }}<br>
                            @if(!empty($bank['bank_account_name']))
                                {{ __('app.account_name') }}: {{ $bank['bank_account_name'] }}<br>
                            @endif
                            @if(!empty($bank['bank_account_number']))
                                {{ __('app.account_number') }}: {{ $bank['bank_account_number'] }}
                            @endif
                            @if(!empty($bank['bank_swift_code']))
                                &nbsp;|&nbsp;SWIFT: {{ $bank['bank_swift_code'] }}
                            @endif
                        </div>
                    </div>
                @endif
                @if($invoice->payment_instructions)
                    <div class="note-block">
                        <div class="section-label">{{ __('app.payment_instructions') }}</div>
                        <div>{{ $invoice->payment_instructions }}</div>
                    </div>
                @endif
                @if($invoice->terms)
                    <div class="note-block">
                        <div class="section-label">{{ __('app.terms_and_conditions') }}</div>
                        <div>{{ $invoice->terms }}</div>
                    </div>
                @endif
                @if($invoice->notes)
                    <div class="note-block">
                        <div class="section-label">{{ __('app.notes') }}</div>
                        <div>{{ $invoice->notes }}</div>
                    </div>
                @endif
            </td>
            <td class="right-totals">
                <table class="totals-table">
                    <tr>
                        <td class="label">{{ __('app.tax_invoice_subtotal') }}</td>
                        <td class="value">LKR {{ number_format((float) $invoice->subtotal_before_discount, 2) }}</td>
                    </tr>
                    @if($hasDiscount)
                        <tr>
                            <td class="label">{{ __('app.discount') }}</td>
                            <td class="value">- LKR {{ number_format((float) $invoice->discount_total, 2) }}</td>
                        </tr>
                    @endif
                    @if($hasDiscount || $hasNonStandardBreakdown)
                        <tr>
                            <td class="label">{{ __('app.tax_invoice_net_total') }}</td>
                            <td class="value">LKR {{ number_format((float) $invoice->net_total, 2) }}</td>
                        </tr>
                    @endif
                    @if($hasNonStandardBreakdown && (float) $invoice->taxable_amount > 0)
                        <tr>
                            <td class="label">{{ __('app.tax_invoice_taxable_amount') }}</td>
                            <td class="value">LKR {{ number_format((float) $invoice->taxable_amount, 2) }}</td>
                        </tr>
                    @endif
                    @if((float) $invoice->zero_rated_amount > 0)
                        <tr>
                            <td class="label">{{ __('app.vat_cat_zero_rated') }}</td>
                            <td class="value">LKR {{ number_format((float) $invoice->zero_rated_amount, 2) }}</td>
                        </tr>
                    @endif
                    @if((float) $invoice->exempt_amount > 0)
                        <tr>
                            <td class="label">{{ __('app.vat_cat_exempt') }}</td>
                            <td class="value">LKR {{ number_format((float) $invoice->exempt_amount, 2) }}</td>
                        </tr>
                    @endif
                    @if((float) $invoice->out_of_scope_amount > 0)
                        <tr>
                            <td class="label">{{ __('app.vat_cat_out_of_scope') }}</td>
                            <td class="value">LKR {{ number_format((float) $invoice->out_of_scope_amount, 2) }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td class="label">{{ __('app.vat_amount') }}</td>
                        <td class="value">LKR {{ number_format((float) $invoice->vat_total, 2) }}</td>
                    </tr>
                    <tr class="grand">
                        <td style="color: #FFFFFF;">{{ __('app.tax_invoice_grand_total') }}</td>
                        <td class="value" style="color: #FFFFFF;">LKR {{ number_format((float) $invoice->grand_total, 2) }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="signature-table">
        <tr>
            <td style="width: 34%;">
                <div class="sig-space"></div>
                <div class="sig-line">Customer Acknowledgement</div>
            </td>
            <td style="width: 30%;"></td>
            <td style="width: 36%;">
                <div class="sig-space"></div>
                <div class="sig-line">Authorized Signature / Company Stamp</div>
            </td>
        </tr>
    </table>
</body>
</html>
