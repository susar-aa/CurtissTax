<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="UTF-8">
    <title>{{ $invoice->invoice_number ?: ('DRAFT-' . $invoice->id) }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm 14mm 21mm 14mm;
            footer: html_invoiceFooter;
        }

        body {
            font-family: {{ $fontFamily }};
            font-size: 9pt;
            line-height: 1.45;
            color: #243044;
            background: #FFFFFF;
            margin: 0;
            padding: 0;
        }

        table { border-collapse: collapse; }
        .text-right { text-align: right; }
        .muted { color: #6B7280; }
        .nowrap { white-space: nowrap; }

        .draft-banner {
            background: #FFF7ED;
            border: 1px solid #FDBA74;
            color: #9A3412;
            font-size: 8pt;
            font-weight: bold;
            letter-spacing: .4px;
            padding: 7px 12px;
            text-align: center;
            margin-bottom: 16px;
        }

        /* Header */
        .header {
            width: 100%;
            margin-bottom: 22px;
        }
        .header td { vertical-align: top; }
        .brand-cell { width: 62%; padding-right: 20px; }
        .title-cell { width: 38%; text-align: right; }
        .brand-table { width: 100%; }
        .brand-table td { vertical-align: middle; }
        .brand-copy { padding-left: 0; }
        .supplier-name {
            color: #172033;
            font-size: 16pt;
            font-weight: bold;
            line-height: 1.15;
            margin-bottom: 4px;
        }
        .supplier-meta {
            color: #64748B;
            font-size: 8pt;
            line-height: 1.5;
        }
        .supplier-tax {
            color: #334155;
            font-size: 8pt;
            margin-top: 5px;
        }
        .eyebrow {
            color: #64748B;
            font-size: 7pt;
            font-weight: bold;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            margin-bottom: 5px;
        }
        .document-title {
            color: #172033;
            font-size: 21pt;
            font-weight: bold;
            letter-spacing: .2px;
            line-height: 1.05;
            margin-bottom: 9px;
        }
        .invoice-number {
            color: #0F766E;
            font-size: 10.5pt;
            font-weight: bold;
            word-break: break-all;
        }
        .header-rule {
            width: 100%;
            border-top: 3px solid #0F766E;
            margin-top: 17px;
        }

        /* Information cards */
        .info-grid {
            width: 100%;
            margin-bottom: 20px;
        }
        .info-card {
            vertical-align: top;
            background: #F8FAFC;
            border: 1px solid #E5EAF0;
            padding: 12px 13px;
        }
        .info-card + .info-card { border-left: 0; }
        .card-label {
            color: #64748B;
            font-size: 7pt;
            font-weight: bold;
            letter-spacing: .85px;
            text-transform: uppercase;
            margin-bottom: 7px;
        }
        .customer-name {
            color: #172033;
            font-size: 10pt;
            font-weight: bold;
            margin-bottom: 4px;
        }
        .info-line {
            color: #475569;
            font-size: 8pt;
            line-height: 1.5;
            word-wrap: break-word;
        }
        .details-table { width: 100%; }
        .details-table td {
            font-size: 8pt;
            padding: 2px 0;
            vertical-align: top;
        }
        .details-table .label { color: #64748B; }
        .details-table .value {
            color: #172033;
            font-weight: bold;
            text-align: right;
            padding-left: 8px;
            white-space: nowrap;
        }

        /* Items */
        .section-heading {
            color: #172033;
            font-size: 8pt;
            font-weight: bold;
            letter-spacing: .9px;
            text-transform: uppercase;
            margin-bottom: 7px;
        }
        .items-table {
            width: 100%;
            table-layout: fixed;
            margin-bottom: 15px;
        }
        .items-table thead { display: table-header-group; }
        .items-table th {
            background: #172033;
            color: #FFFFFF;
            font-size: 7pt;
            font-weight: bold;
            letter-spacing: .35px;
            padding: 8px 6px;
            text-align: left;
            text-transform: uppercase;
            white-space: nowrap;
        }
        .items-table th:first-child { border-radius: 4px 0 0 4px; }
        .items-table th:last-child { border-radius: 0 4px 4px 0; }
        .items-table th.num,
        .items-table td.num { text-align: right; }
        .items-table tbody tr { page-break-inside: avoid; break-inside: avoid; }
        .items-table td {
            border-bottom: 1px solid #E5EAF0;
            color: #334155;
            font-size: 8.1pt;
            padding: 9px 6px;
            vertical-align: top;
            word-wrap: break-word;
        }
        .items-table tbody tr:nth-child(even) td { background: #FBFCFD; }
        .item-description { color: #172033; font-weight: bold; }
        .item-code { color: #94A3B8; font-size: 7.2pt; margin-top: 2px; }
        .vat-label { color: #64748B; }
        .integral-footnote {
            border-left: 2px solid #0F766E;
            color: #64748B;
            font-size: 7.5pt;
            margin: 2px 0 16px;
            padding-left: 8px;
        }

        /* Notes and totals */
        .summary-table {
            width: 100%;
            page-break-inside: avoid;
            break-inside: avoid;
            margin-top: 7px;
        }
        .notes-cell { width: 54%; padding-right: 24px; vertical-align: top; }
        .totals-cell { width: 46%; vertical-align: top; }
        .note-block {
            color: #475569;
            font-size: 8pt;
            line-height: 1.5;
            margin-bottom: 13px;
            word-wrap: break-word;
        }
        .note-title {
            color: #172033;
            font-size: 7pt;
            font-weight: bold;
            letter-spacing: .85px;
            text-transform: uppercase;
            margin-bottom: 4px;
        }
        .totals-box {
            width: 100%;
            border: 1px solid #CBD5E1;
            background: #FFFFFF;
            padding: 4px 12px 6px;
        }
        .totals-table { width: 100%; }
        .totals-table td {
            border-bottom: 1px solid #E5EAF0;
            font-size: 8.4pt;
            padding: 6px 0;
        }
        .totals-table td.label { color: #475569; }
        .totals-table td.value {
            color: #172033;
            font-weight: bold;
            text-align: right;
            white-space: nowrap;
        }
        .totals-table tr.grand td,
        .totals-table tr.grand td.value {
            background: #FFFFFF;
            border-top: 2px solid #172033;
            border-bottom: 3px double #172033;
            color: #172033;
            font-size: 10.8pt;
            font-weight: bold;
            padding: 9px 0;
        }

        /* Signatures */
        .signature-table {
            width: 100%;
            margin-top: 34px;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .signature-table td { vertical-align: bottom; }
        .sig-space { height: 28px; }
        .sig-line {
            border-top: 1px solid #94A3B8;
            color: #64748B;
            font-size: 7.8pt;
            padding-top: 6px;
            text-align: center;
        }

        /* Fixed PDF footer */
        .page-footer {
            border-top: 1px solid #E5EAF0;
            color: #94A3B8;
            font-size: 7.2pt;
            padding-top: 7px;
            width: 100%;
        }
        .developer-credit { color: #64748B; }
        .developer-credit strong { color: #0F766E; }
    </style>
</head>
<body>
    @php
        $cleanSupplierAddress = $invoice->supplier_address
            ? implode(', ', array_unique(array_filter(array_map('trim', explode(',', $invoice->supplier_address)))))
            : '';
        $currency = $invoice->currency ?: 'LKR';
        $hasIntegralExemptDisclosure = false;
        $hasDiscount = (float) $invoice->discount_total > 0;
        $hasNonStandardBreakdown = (float) $invoice->zero_rated_amount > 0
            || (float) $invoice->exempt_amount > 0
            || (float) $invoice->out_of_scope_amount > 0;
    @endphp

    <htmlpagefooter name="invoiceFooter">
        <table class="page-footer">
            <tr>
                <td style="width: 72%; text-align: left;">
                    <span class="developer-credit">{{ $business->settings?->invoice_footer_notes ?: __('app.tax_invoice_generated_by', ['app' => 'CurtissTax']) }}</span>
                    <br>
                    <strong>Powered by Curtiss</strong> · www.taxinvoice.trycurtiss.com
                </td>
                <td style="width: 28%; text-align: right; white-space: nowrap; vertical-align: bottom;">
                    Page {PAGENO} / {nbpg}
                </td>
            </tr>
        </table>
    </htmlpagefooter>

    @if($invoice->isDraft())
        <div class="draft-banner">{{ __('app.tax_invoice_pdf_draft_notice') }}</div>
    @endif

    <table class="header">
        <tr>
            <td class="brand-cell">
                <table class="brand-table">
                    <tr>
                        <td class="brand-copy">
                            <div class="supplier-name">{{ $invoice->supplier_legal_name ?: $invoice->supplier_name }}</div>
                            @if($invoice->supplier_legal_name && $invoice->supplier_legal_name !== $invoice->supplier_name)
                                <div class="supplier-meta">{{ __('app.tax_invoice_trading_as') }}: {{ $invoice->supplier_name }}</div>
                            @endif
                            @if($cleanSupplierAddress)
                                <div class="supplier-meta">{{ $cleanSupplierAddress }}</div>
                            @endif
                            @if($invoice->supplier_phone || $invoice->supplier_email)
                                <div class="supplier-meta">
                                    {{ $invoice->supplier_phone ? 'Tel: ' . $invoice->supplier_phone : '' }}
                                    {{ ($invoice->supplier_phone && $invoice->supplier_email) ? '  ·  ' : '' }}
                                    {{ $invoice->supplier_email ? 'Email: ' . $invoice->supplier_email : '' }}
                                </div>
                            @endif
                            @if($invoice->supplier_tin || $invoice->supplier_vat_number)
                                <div class="supplier-tax">
                                    @if($invoice->supplier_tin)<strong>TIN:</strong> {{ $invoice->supplier_tin }}@endif
                                    @if($invoice->supplier_tin && $invoice->supplier_vat_number) &nbsp;·&nbsp; @endif
                                    @if($invoice->supplier_vat_number)<strong>VAT Reg. No.:</strong> {{ $invoice->supplier_vat_number }}@endif
                                </div>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
            <td class="title-cell">
                <div class="eyebrow">{{ __('app.sample_original_buyer') }}</div>
                <div class="document-title">{{ __('app.tax_invoice_title') }}</div>
                <div class="eyebrow">{{ __('app.tax_invoice_number') }}</div>
                <div class="invoice-number">{{ $invoice->invoice_number ?: __('app.tax_invoice_status_draft') }}</div>
            </td>
        </tr>
        <tr><td colspan="2"><div class="header-rule"></div></td></tr>
    </table>

    <table class="info-grid">
        <tr>
            <td class="info-card" style="width: 41%;">
                <div class="card-label">{{ __('app.tax_invoice_bill_to') }}</div>
                <div class="customer-name">{{ $invoice->customer_name }}</div>
                @if($invoice->customer_billing_address)
                    <div class="info-line">{{ $invoice->customer_billing_address }}</div>
                @endif
                @if($invoice->customer_tin || $invoice->customer_vat_number)
                    <div class="info-line" style="margin-top: 4px; color: #172033;">
                        @if($invoice->customer_tin)<strong>TIN:</strong> {{ $invoice->customer_tin }}@endif
                        @if($invoice->customer_tin && $invoice->customer_vat_number) &nbsp;·&nbsp; @endif
                        @if($invoice->customer_vat_number)<strong>VAT:</strong> {{ $invoice->customer_vat_number }}@endif
                    </div>
                @endif
                @if($invoice->customer_phone || $invoice->customer_email)
                    <div class="info-line" style="margin-top: 3px;">
                        {{ $invoice->customer_phone ? 'Tel: ' . $invoice->customer_phone : '' }}
                        {{ ($invoice->customer_phone && $invoice->customer_email) ? ' · ' : '' }}
                        {{ $invoice->customer_email ?: '' }}
                    </div>
                @endif
            </td>
            <td class="info-card" style="width: 27%;">
                <div class="card-label">{{ $invoice->customer_shipping_address ? __('app.shipping_address') : __('app.tax_invoice_details') }}</div>
                @if($invoice->customer_shipping_address)
                    <div class="info-line" style="color: #172033; font-weight: bold; margin-bottom: 5px;">{{ $invoice->customer_shipping_address }}</div>
                @endif
                <div class="info-line"><strong>{{ __('app.tax_invoice_pricing_mode') }}:</strong> {{ $invoice->pricing_mode === 'inclusive' ? __('app.tax_invoice_vat_inclusive') : __('app.tax_invoice_vat_exclusive') }}</div>
                @if($invoice->payment_terms)
                    <div class="info-line" style="margin-top: 3px;"><strong>{{ __('app.tax_invoice_payment_terms') }}:</strong> {{ $invoice->payment_terms }}</div>
                @endif
            </td>
            <td class="info-card" style="width: 32%;">
                <div class="card-label">{{ __('app.tax_invoice_details') }}</div>
                <table class="details-table">
                    <tr><td class="label">{{ __('app.tax_invoice_date') }}</td><td class="value">{{ $invoice->invoice_date->format($dateFormat) }}</td></tr>
                    <tr><td class="label">{{ __('app.tax_invoice_supply_date') }}</td><td class="value">{{ $invoice->supply_date->format($dateFormat) }}</td></tr>
                    @if($invoice->due_date)
                        <tr><td class="label">{{ __('app.tax_invoice_due_date') }}</td><td class="value">{{ $invoice->due_date->format($dateFormat) }}</td></tr>
                    @endif
                    <tr><td class="label">Currency</td><td class="value">{{ $currency }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="section-heading">{{ __('app.description') }}</div>
    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 4%;">#</th>
                <th style="width: {{ $hasDiscount ? '27%' : '34%' }};">{{ __('app.description') }}</th>
                <th class="num" style="width: {{ $hasDiscount ? '9%' : '10%' }};">{{ __('app.quantity') }}</th>
                <th class="num" style="width: {{ $hasDiscount ? '11%' : '12%' }};">{{ __('app.unit_price') }}</th>
                @if($hasDiscount)<th class="num" style="width: 9%;">{{ __('app.discount') }}</th>@endif
                <th class="num" style="width: 11%;">Excl. VAT</th>
                <th class="num" style="width: 8%;">VAT</th>
                <th class="num" style="width: 9%;">VAT Amt</th>
                <th class="num" style="width: 11%;">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->items as $item)
                @php
                    $isDisclosedIntegral = $item->is_integral_to_taxable_supply && in_array($item->vat_category, ['exempt', 'out_of_scope'], true);
                    if ($isDisclosedIntegral) $hasIntegralExemptDisclosure = true;
                    $vatLabel = match ($item->vat_category) {
                        'standard' => number_format((float) $item->vat_rate, 0) . '% Std',
                        'zero_rated' => '0% Zero',
                        'exempt' => 'Exempt',
                        'out_of_scope' => 'N/A',
                        default => __('app.vat_cat_' . $item->vat_category),
                    };
                    $qtyFormatted = rtrim(rtrim(number_format((float) $item->quantity, 4, '.', ','), '0'), '.');
                @endphp
                <tr>
                    <td class="muted">{{ $item->line_number }}</td>
                    <td>
                        <div class="item-description">{{ $item->description }}@if($isDisclosedIntegral) *@endif</div>
                        @if($item->item_code)<div class="item-code">{{ $item->item_code }}</div>@endif
                    </td>
                    <td class="num nowrap">{{ $qtyFormatted }}{{ $item->unit_of_measure ? ' ' . $item->unit_of_measure : '' }}</td>
                    <td class="num nowrap">{{ number_format((float) $item->unit_price, 2) }}</td>
                    @if($hasDiscount)<td class="num nowrap">{{ (float) $item->discount_amount > 0 ? number_format((float) $item->discount_amount, 2) : '—' }}</td>@endif
                    <td class="num nowrap">{{ number_format((float) $item->net_amount, 2) }}</td>
                    <td class="num vat-label nowrap">{{ $vatLabel }}</td>
                    <td class="num nowrap">{{ number_format((float) $item->vat_amount, 2) }}</td>
                    <td class="num nowrap"><strong>{{ number_format((float) $item->gross_amount, 2) }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if($hasIntegralExemptDisclosure)
        <div class="integral-footnote">* {{ __('app.tax_invoice_integral_disclosure_badge') }}</div>
    @endif

    <table class="summary-table">
        <tr>
            <td class="notes-cell">
                @if($invoice->show_bank_details && !empty($invoice->bank_details_snapshot))
                    @php $bank = $invoice->bank_details_snapshot; @endphp
                    <div class="note-block">
                        <div class="note-title">{{ __('app.bank_details') }}</div>
                        <strong>{{ $bank['bank_name'] ?? '' }}</strong>{{ !empty($bank['bank_branch']) ? ' — ' . $bank['bank_branch'] : '' }}<br>
                        @if(!empty($bank['bank_account_name'])){{ __('app.account_name') }}: {{ $bank['bank_account_name'] }}<br>@endif
                        @if(!empty($bank['bank_account_number'])){{ __('app.account_number') }}: {{ $bank['bank_account_number'] }}@endif
                        @if(!empty($bank['bank_swift_code'])) &nbsp;·&nbsp; SWIFT: {{ $bank['bank_swift_code'] }}@endif
                    </div>
                @endif
                @if($invoice->payment_instructions)
                    <div class="note-block"><div class="note-title">{{ __('app.payment_instructions') }}</div>{{ $invoice->payment_instructions }}</div>
                @endif
                @if($invoice->terms)
                    <div class="note-block"><div class="note-title">{{ __('app.terms_and_conditions') }}</div>{{ $invoice->terms }}</div>
                @endif
                @if($invoice->notes)
                    <div class="note-block"><div class="note-title">{{ __('app.notes') }}</div>{{ $invoice->notes }}</div>
                @endif
            </td>
            <td class="totals-cell">
                <div class="totals-box">
                    <table class="totals-table">
                        <tr><td class="label">{{ __('app.tax_invoice_subtotal') }}</td><td class="value">{{ $currency }} {{ number_format((float) $invoice->subtotal_before_discount, 2) }}</td></tr>
                        @if($hasDiscount)<tr><td class="label">{{ __('app.discount') }}</td><td class="value">- {{ $currency }} {{ number_format((float) $invoice->discount_total, 2) }}</td></tr>@endif
                        @if($hasDiscount || $hasNonStandardBreakdown)<tr><td class="label">{{ __('app.tax_invoice_net_total') }}</td><td class="value">{{ $currency }} {{ number_format((float) $invoice->net_total, 2) }}</td></tr>@endif
                        @if($hasNonStandardBreakdown && (float) $invoice->taxable_amount > 0)<tr><td class="label">{{ __('app.tax_invoice_taxable_amount') }}</td><td class="value">{{ $currency }} {{ number_format((float) $invoice->taxable_amount, 2) }}</td></tr>@endif
                        @if((float) $invoice->zero_rated_amount > 0)<tr><td class="label">{{ __('app.vat_cat_zero_rated') }}</td><td class="value">{{ $currency }} {{ number_format((float) $invoice->zero_rated_amount, 2) }}</td></tr>@endif
                        @if((float) $invoice->exempt_amount > 0)<tr><td class="label">{{ __('app.vat_cat_exempt') }}</td><td class="value">{{ $currency }} {{ number_format((float) $invoice->exempt_amount, 2) }}</td></tr>@endif
                        @if((float) $invoice->out_of_scope_amount > 0)<tr><td class="label">{{ __('app.vat_cat_out_of_scope') }}</td><td class="value">{{ $currency }} {{ number_format((float) $invoice->out_of_scope_amount, 2) }}</td></tr>@endif
                        <tr><td class="label">{{ __('app.vat_amount') }}</td><td class="value">{{ $currency }} {{ number_format((float) $invoice->vat_total, 2) }}</td></tr>
                        <tr class="grand"><td style="color: #172033;">{{ __('app.tax_invoice_grand_total') }}</td><td class="value" style="color: #172033;">{{ $currency }} {{ number_format((float) $invoice->grand_total, 2) }}</td></tr>
                    </table>
                </div>
            </td>
        </tr>
    </table>

    <table class="signature-table">
        <tr>
            <td style="width: 34%;"><div class="sig-space"></div><div class="sig-line">Customer Acknowledgement</div></td>
            <td style="width: 30%;"></td>
            <td style="width: 36%;"><div class="sig-space"></div><div class="sig-line">Authorized Signature / Company Stamp</div></td>
        </tr>
    </table>
</body>
</html>
