<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="UTF-8">
    <title>{{ $invoice->invoice_number ?: ('DRAFT-' . $invoice->id) }}</title>
    <style>
        body {
            font-family: {{ $fontFamily }};
            font-size: 9pt;
            color: #1f2937;
            line-height: 1.5;
        }
        .draft-banner {
            background-color: #fef3c7;
            color: #92400e;
            border: 1px solid #f59e0b;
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
            border-bottom: 2px solid #111827;
        }
        .header-table td {
            vertical-align: top;
            padding-bottom: 14px;
        }
        .supplier-name {
            font-size: 14pt;
            font-weight: bold;
            color: #111827;
            margin-bottom: 3px;
        }
        .meta-line {
            font-size: 8.5pt;
            color: #4b5563;
            line-height: 1.5;
        }
        .tax-ids {
            margin-top: 4px;
            font-size: 8.5pt;
            color: #111827;
            line-height: 1.5;
        }
        .doc-title {
            font-size: 18pt;
            font-weight: bold;
            letter-spacing: 0.6px;
            color: #111827;
            text-align: right;
            margin-bottom: 6px;
        }
        .doc-meta-table {
            width: 100%;
            border-collapse: collapse;
        }
        .doc-meta-table td {
            padding: 1.5px 0;
            font-size: 8.5pt;
            text-align: right;
            color: #374151;
        }
        .two-col {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        .two-col td.card {
            width: 48.5%;
            vertical-align: top;
            padding: 10px 12px;
            border: 1px solid #e5e7eb;
            background-color: #f9fafb;
        }
        .two-col td.spacer {
            width: 3%;
            border: none;
            padding: 0;
        }
        .section-label {
            font-size: 7.5pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #6b7280;
            margin-bottom: 5px;
        }
        .buyer-name {
            font-size: 10pt;
            font-weight: bold;
            color: #111827;
            margin-bottom: 3px;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        .items-table th {
            background-color: #111827;
            color: #ffffff;
            font-size: 7.5pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            padding: 8px 6px;
            text-align: left;
            border-bottom: 2px solid #111827;
        }
        .items-table th.num,
        .items-table td.num {
            text-align: right;
            white-space: nowrap;
        }
        .items-table td {
            padding: 9px 6px;
            font-size: 8.5pt;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: top;
            color: #1f2937;
        }
        .item-desc {
            font-weight: bold;
            color: #111827;
        }
        .item-sub {
            font-size: 7.5pt;
            color: #6b7280;
            margin-top: 2px;
        }
        .summary-wrap {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        .summary-wrap td.left-notes {
            width: 54%;
            vertical-align: top;
            padding-right: 18px;
        }
        .summary-wrap td.right-totals {
            width: 46%;
            vertical-align: top;
        }
        .info-card {
            border-left: 3px solid #d1d5db;
            background-color: #f9fafb;
            padding: 8px 12px;
            margin-bottom: 10px;
            font-size: 8pt;
            color: #374151;
            line-height: 1.5;
        }
        .totals-table {
            width: 100%;
            border-collapse: collapse;
        }
        .totals-table td {
            padding: 6px 10px;
            font-size: 8.5pt;
            border-bottom: 1px solid #e5e7eb;
        }
        .totals-table td.label {
            color: #4b5563;
        }
        .totals-table td.value {
            text-align: right;
            font-weight: bold;
            color: #111827;
            white-space: nowrap;
        }
        .totals-table tr.grand td {
            background-color: #111827;
            color: #ffffff;
            font-size: 10pt;
            font-weight: bold;
            padding: 9px 10px;
            border-bottom: none;
        }
        .integral-footnote {
            font-size: 7.5pt;
            color: #6b7280;
            margin-bottom: 12px;
        }
        .footer-note {
            margin-top: 16px;
            border-top: 1px solid #e5e7eb;
            padding-top: 8px;
            font-size: 7.5pt;
            color: #6b7280;
            text-align: center;
        }
    </style>
</head>
<body>
    @if($invoice->isDraft())
        <div class="draft-banner">{{ __('app.tax_invoice_pdf_draft_notice') }}</div>
    @endif

    <table class="header-table">
        <tr>
            <td style="width: 58%; padding-right: 14px;">
                <div class="supplier-name">{{ $invoice->supplier_legal_name ?: $invoice->supplier_name }}</div>
                @if($invoice->supplier_legal_name && $invoice->supplier_legal_name !== $invoice->supplier_name)
                    <div class="meta-line">{{ __('app.tax_invoice_trading_as') }}: {{ $invoice->supplier_name }}</div>
                @endif
                @if($invoice->supplier_address)
                    <div class="meta-line">{{ $invoice->supplier_address }}</div>
                @endif
                @if($invoice->supplier_phone || $invoice->supplier_email)
                    <div class="meta-line">
                        {{ $invoice->supplier_phone ? __('app.phone') . ': ' . $invoice->supplier_phone : '' }}
                        {{ ($invoice->supplier_phone && $invoice->supplier_email) ? ' | ' : '' }}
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
            <td style="width: 42%;">
                <div class="doc-title">{{ __('app.tax_invoice_title') }}</div>
                <table class="doc-meta-table">
                    <tr>
                        <td>
                            <strong>{{ __('app.tax_invoice_number') }}:</strong>
                            {{ $invoice->invoice_number ?: __('app.tax_invoice_status_draft') }}
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <strong>{{ __('app.tax_invoice_date') }}:</strong>
                            {{ $invoice->invoice_date->format($dateFormat) }}
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <strong>{{ __('app.tax_invoice_supply_date') }}:</strong>
                            {{ $invoice->supply_date->format($dateFormat) }}
                        </td>
                    </tr>
                    @if($invoice->due_date)
                        <tr>
                            <td>
                                <strong>{{ __('app.tax_invoice_due_date') }}:</strong>
                                {{ $invoice->due_date->format($dateFormat) }}
                            </td>
                        </tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    <table class="two-col">
        <tr>
            <td class="card">
                <div class="section-label">{{ __('app.tax_invoice_bill_to') }}</div>
                <div class="buyer-name">{{ $invoice->customer_name }}</div>
                @if($invoice->customer_billing_address)
                    <div class="meta-line">{{ $invoice->customer_billing_address }}</div>
                @endif
                @if($invoice->customer_tin)
                    <div class="meta-line"><strong>TIN:</strong> {{ $invoice->customer_tin }}</div>
                @endif
                @if($invoice->customer_vat_number)
                    <div class="meta-line"><strong>VAT Reg. No.:</strong> {{ $invoice->customer_vat_number }}</div>
                @endif
                @if($invoice->customer_phone || $invoice->customer_email)
                    <div class="meta-line">
                        {{ $invoice->customer_phone ?: '' }}
                        {{ ($invoice->customer_phone && $invoice->customer_email) ? ' | ' : '' }}
                        {{ $invoice->customer_email ?: '' }}
                    </div>
                @endif
            </td>
            <td class="spacer"></td>
            <td class="card">
                <div class="section-label">{{ __('app.tax_invoice_details') }}</div>
                <div class="meta-line"><strong>Currency:</strong> LKR</div>
                <div class="meta-line">
                    <strong>{{ __('app.tax_invoice_pricing_mode') }}:</strong>
                    {{ $invoice->pricing_mode === 'inclusive' ? __('app.tax_invoice_vat_inclusive') : __('app.tax_invoice_vat_exclusive') }}
                </div>
                @if($invoice->payment_terms)
                    <div class="meta-line"><strong>{{ __('app.tax_invoice_payment_terms') }}:</strong> {{ $invoice->payment_terms }}</div>
                @endif
                @if($invoice->customer_shipping_address)
                    <div class="meta-line"><strong>{{ __('app.shipping_address') }}:</strong> {{ $invoice->customer_shipping_address }}</div>
                @endif
            </td>
        </tr>
    </table>

    @php
        $hasIntegralExemptDisclosure = false;
    @endphp

    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 4%;">#</th>
                <th style="width: 29%;">{{ __('app.description') }}</th>
                <th class="num" style="width: 9%;">{{ __('app.quantity') }}</th>
                <th class="num" style="width: 11%;">{{ __('app.unit_price') }}</th>
                <th class="num" style="width: 9%;">{{ __('app.discount') }}</th>
                <th class="num" style="width: 12%;">{{ __('app.tax_invoice_excl_vat') }}</th>
                <th style="width: 9%;">VAT</th>
                <th class="num" style="width: 8%;">{{ __('app.vat_amount') }}</th>
                <th class="num" style="width: 9%;">{{ __('app.line_total') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->items as $item)
                @php
                    $isDisclosedIntegral = $item->is_integral_to_taxable_supply
                        && in_array($item->vat_category, ['exempt', 'out_of_scope'], true);
                    if ($isDisclosedIntegral) {
                        $hasIntegralExemptDisclosure = true;
                    }
                    $shortVatLabel = match ($item->vat_category) {
                        'standard' => number_format((float) $item->vat_rate, 2) . '%',
                        'zero_rated' => 'Zero 0%',
                        'exempt' => 'Exempt',
                        'out_of_scope' => 'Out of Scope',
                        default => __('app.vat_cat_' . $item->vat_category),
                    };
                @endphp
                <tr>
                    <td>{{ $item->line_number }}</td>
                    <td>
                        <div class="item-desc">
                            {{ $item->description }}@if($isDisclosedIntegral) *@endif
                        </div>
                        @if($item->item_code)
                            <div class="item-sub">{{ $item->item_code }}</div>
                        @endif
                    </td>
                    <td class="num">{{ number_format((float) $item->quantity, 2) }}{{ $item->unit_of_measure ? ' ' . $item->unit_of_measure : '' }}</td>
                    <td class="num">{{ number_format((float) $item->unit_price, 2) }}</td>
                    <td class="num">{{ (float) $item->discount_amount > 0 ? number_format((float) $item->discount_amount, 2) : '—' }}</td>
                    <td class="num">{{ number_format((float) $item->net_amount, 2) }}</td>
                    <td style="white-space: nowrap;">{{ $shortVatLabel }}</td>
                    <td class="num">{{ number_format((float) $item->vat_amount, 2) }}</td>
                    <td class="num"><strong>{{ number_format((float) $item->gross_amount, 2) }}</strong></td>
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
                    <div class="info-card">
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
                    <div class="info-card">
                        <div class="section-label">{{ __('app.payment_instructions') }}</div>
                        <div>{{ $invoice->payment_instructions }}</div>
                    </div>
                @endif
                @if($invoice->terms)
                    <div class="info-card">
                        <div class="section-label">{{ __('app.terms_and_conditions') }}</div>
                        <div>{{ $invoice->terms }}</div>
                    </div>
                @endif
                @if($invoice->notes)
                    <div class="info-card">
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
                    @if((float) $invoice->discount_total > 0)
                        <tr>
                            <td class="label">{{ __('app.discount') }}</td>
                            <td class="value">- LKR {{ number_format((float) $invoice->discount_total, 2) }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td class="label">{{ __('app.tax_invoice_net_total') }}</td>
                        <td class="value">LKR {{ number_format((float) $invoice->net_total, 2) }}</td>
                    </tr>
                    @if((float) $invoice->taxable_amount > 0)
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
                        <td>{{ __('app.tax_invoice_grand_total') }}</td>
                        <td class="value">LKR {{ number_format((float) $invoice->grand_total, 2) }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="footer-note">
        {{ $business->settings?->invoice_footer_notes ?: __('app.tax_invoice_generated_by', ['app' => 'CurtissTax']) }}
    </div>
</body>
</html>
