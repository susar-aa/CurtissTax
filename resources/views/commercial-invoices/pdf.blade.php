<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: {{ $fontFamily }}; font-size: 10pt; color: #111827; line-height: 1.45; }
        .header-table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        .title { font-size: 18pt; font-weight: bold; letter-spacing: 0.5px; color: #111827; }
        .muted { color: #6b7280; font-size: 8.5pt; }
        .badge-cancelled { display: inline-block; padding: 3px 8px; background: #fee2e2; color: #991b1b; font-weight: bold; font-size: 8.5pt; border: 1px solid #ef4444; }
        .box-table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .box { border: 1px solid #d1d5db; padding: 10px; vertical-align: top; width: 50%; }
        .items-table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .items-table th { background: #f3f4f6; border-bottom: 1px solid #9ca3af; padding: 7px 6px; text-align: left; font-size: 8.5pt; text-transform: uppercase; }
        .items-table td { border-bottom: 1px solid #e5e7eb; padding: 7px 6px; font-size: 9pt; }
        .right { text-align: right; }
        .totals-table { width: 42%; margin-left: auto; border-collapse: collapse; }
        .totals-table td { padding: 4px 6px; font-size: 9.5pt; }
        .grand-row td { border-top: 1.5px solid #111827; font-weight: bold; font-size: 10.5pt; padding-top: 6px; }
        .footer { margin-top: 22px; border-top: 1px solid #e5e7eb; padding-top: 10px; font-size: 8.5pt; color: #4b5563; }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td style="vertical-align: top;">
                <div class="title">{{ __('app.ci_doc_heading') }}</div>
                <div class="muted">{{ $invoice->invoice_number ?? 'DRAFT-' . $invoice->id }}</div>
                @if($invoice->isCancelled())
                    <div style="margin-top: 6px;"><span class="badge-cancelled">CANCELLED</span></div>
                @endif
            </td>
            <td style="vertical-align: top; text-align: right;">
                <strong>{{ $invoice->seller_name }}</strong><br>
                @if($invoice->seller_address)<span class="muted">{{ $invoice->seller_address }}</span><br>@endif
                @if($invoice->seller_phone || $invoice->seller_email)
                    <span class="muted">{{ $invoice->seller_phone }} {{ $invoice->seller_email ? '· ' . $invoice->seller_email : '' }}</span>
                @endif
            </td>
        </tr>
    </table>

    <table class="box-table">
        <tr>
            <td class="box">
                <div class="muted" style="text-transform: uppercase; font-weight: bold; margin-bottom: 4px;">Billed To</div>
                <strong>{{ $invoice->customer_name }}</strong><br>
                @if($invoice->customer_billing_address){{ $invoice->customer_billing_address }}<br>@endif
                @if($invoice->customer_phone || $invoice->customer_email)
                    <span class="muted">{{ $invoice->customer_phone }} {{ $invoice->customer_email ? '· ' . $invoice->customer_email : '' }}</span>
                @endif
            </td>
            <td class="box">
                <div class="muted" style="text-transform: uppercase; font-weight: bold; margin-bottom: 4px;">Invoice Details</div>
                <div><strong>Date:</strong> {{ $invoice->invoice_date?->format($dateFormat) }}</div>
                @if($invoice->due_date)<div><strong>Due Date:</strong> {{ $invoice->due_date?->format($dateFormat) }}</div>@endif
                @if($invoice->payment_terms)<div><strong>Terms:</strong> {{ $invoice->payment_terms }}</div>@endif
                <div><strong>Currency:</strong> LKR</div>
            </td>
        </tr>
    </table>

    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 6%;">#</th>
                <th style="width: 44%;">Description</th>
                <th class="right" style="width: 12%;">Qty</th>
                <th class="right" style="width: 14%;">Unit Price</th>
                <th class="right" style="width: 12%;">Discount</th>
                <th class="right" style="width: 12%;">Amount (LKR)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->items as $item)
                <tr>
                    <td>{{ $item->line_number }}</td>
                    <td>{{ $item->description }}</td>
                    <td class="right">{{ number_format((float) $item->quantity, 2) }}</td>
                    <td class="right">{{ number_format((float) $item->unit_price, 2) }}</td>
                    <td class="right">{{ number_format((float) $item->discount_amount, 2) }}</td>
                    <td class="right">{{ number_format((float) $item->line_total, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals-table">
        <tr>
            <td class="muted">Subtotal</td>
            <td class="right">LKR {{ number_format((float) $invoice->subtotal_before_discount, 2) }}</td>
        </tr>
        <tr>
            <td class="muted">Total Discount</td>
            <td class="right">- LKR {{ number_format((float) $invoice->discount_total, 2) }}</td>
        </tr>
        <tr class="grand-row">
            <td>Grand Total</td>
            <td class="right">LKR {{ number_format((float) $invoice->grand_total, 2) }}</td>
        </tr>
    </table>

    @if($invoice->show_bank_details && !empty($invoice->bank_details_snapshot))
        <div class="footer">
            <strong>Bank Details:</strong>
            {{ $invoice->bank_details_snapshot['bank_name'] ?? '' }}
            ({{ $invoice->bank_details_snapshot['bank_branch'] ?? '' }}) ·
            A/C Name: {{ $invoice->bank_details_snapshot['bank_account_name'] ?? '' }} ·
            A/C No: {{ $invoice->bank_details_snapshot['bank_account_number'] ?? '' }}
        </div>
    @endif

    @if($invoice->payment_instructions || $invoice->footer_notes)
        <div class="footer">
            @if($invoice->payment_instructions)<div><strong>Payment Instructions:</strong> {{ $invoice->payment_instructions }}</div>@endif
            @if($invoice->footer_notes)<div style="margin-top: 4px;">{{ $invoice->footer_notes }}</div>@endif
        </div>
    @endif
</body>
</html>
