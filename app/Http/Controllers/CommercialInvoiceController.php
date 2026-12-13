<?php

namespace App\Http\Controllers;

use App\Models\CommercialInvoice;
use App\Models\Customer;
use App\Models\Product;
use App\Services\CommercialInvoicePdfService;
use App\Services\CommercialInvoiceService;
use DomainException;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class CommercialInvoiceController extends Controller
{
    public function __construct(
        private CommercialInvoiceService $invoiceService,
        private CommercialInvoicePdfService $pdfService
    ) {
    }

    public function index(Request $request)
    {
        $business = app('current_business');
        if (!auth()->user()->hasPermission('invoices.view', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $query = CommercialInvoice::where('business_id', $business->id)
            ->select([
                'id',
                'uuid',
                'business_id',
                'customer_id',
                'status',
                'invoice_number',
                'invoice_locale',
                'invoice_date',
                'due_date',
                'customer_name',
                'subtotal_before_discount',
                'discount_total',
                'grand_total',
                'issued_at',
                'cancelled_at',
                'created_at',
            ]);

        if ($request->filled('search')) {
            $term = trim((string) $request->query('search'));
            $query->where(function ($q) use ($term) {
                $q->where('invoice_number', 'like', "{$term}%")
                    ->orWhere('customer_name', 'like', "{$term}%")
                    ->orWhere('customer_code', 'like', "{$term}%");
            });
        }

        if ($request->filled('status') && in_array($request->query('status'), [
            CommercialInvoice::STATUS_DRAFT,
            CommercialInvoice::STATUS_ISSUED,
            CommercialInvoice::STATUS_CANCELLED,
        ], true)) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('customer_id')) {
            $query->where('customer_id', (int) $request->query('customer_id'));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('invoice_date', '>=', (string) $request->query('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('invoice_date', '<=', (string) $request->query('date_to'));
        }

        if ($request->filled('min_amount') && is_numeric($request->query('min_amount'))) {
            $query->where('grand_total', '>=', $request->query('min_amount'));
        }

        if ($request->filled('max_amount') && is_numeric($request->query('max_amount'))) {
            $query->where('grand_total', '<=', $request->query('max_amount'));
        }

        $invoices = $query
            ->orderByDesc('invoice_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $customers = Customer::where('business_id', $business->id)
            ->select(['id', 'name', 'customer_code'])
            ->orderBy('name')
            ->get();

        $canManage = auth()->user()->hasPermission('invoices.manage', $business->id);

        return view('commercial-invoices.index', compact('business', 'invoices', 'customers', 'canManage'));
    }

    public function create()
    {
        $business = app('current_business');
        if (!auth()->user()->hasPermission('invoices.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $business->loadMissing('settings');
        $customers = $this->activeCustomers($business->id);
        $products = $this->activeProducts($business->id);

        return view('commercial-invoices.form', [
            'business' => $business,
            'invoice' => null,
            'customers' => $customers,
            'products' => $products,
        ]);
    }

    public function store(Request $request)
    {
        $business = app('current_business');
        if (!auth()->user()->hasPermission('invoices.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $validated = $this->validateInvoiceRequest($request);

        try {
            $invoice = $this->invoiceService->createDraft($business, auth()->user(), $validated);
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['invoice' => $e->getMessage()]);
        }

        if ($request->input('action') === 'issue') {
            try {
                $invoice = $this->invoiceService->issue($invoice, $business, auth()->user());
                return redirect()->route('app.commercial-invoices.show', $invoice)
                    ->with('status', __('app.ci_issued_success', ['number' => $invoice->invoice_number]));
            } catch (DomainException|InvalidArgumentException $e) {
                return redirect()->route('app.commercial-invoices.edit', $invoice)
                    ->withErrors(['invoice' => $e->getMessage()]);
            }
        }

        return redirect()->route('app.commercial-invoices.show', $invoice)
            ->with('status', __('app.ci_draft_saved'));
    }

    public function show(CommercialInvoice $commercialInvoice)
    {
        $business = app('current_business');
        if (!auth()->user()->hasPermission('invoices.view', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        abort_if($commercialInvoice->business_id !== $business->id, 404);

        $commercialInvoice->load(['items', 'customer', 'histories.user', 'issuedBy', 'cancelledBy']);
        $canManage = auth()->user()->hasPermission('invoices.manage', $business->id);

        return view('commercial-invoices.show', [
            'business' => $business,
            'invoice' => $commercialInvoice,
            'canManage' => $canManage,
        ]);
    }

    public function edit(CommercialInvoice $commercialInvoice)
    {
        $business = app('current_business');
        if (!auth()->user()->hasPermission('invoices.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        abort_if($commercialInvoice->business_id !== $business->id, 404);

        if (!$commercialInvoice->isDraft()) {
            return redirect()->route('app.commercial-invoices.show', $commercialInvoice)
                ->withErrors(['invoice' => __('app.ci_only_draft_editable')]);
        }

        $business->loadMissing('settings');
        $commercialInvoice->load('items');
        $customers = $this->activeCustomers($business->id);
        $products = $this->activeProducts($business->id);

        return view('commercial-invoices.form', [
            'business' => $business,
            'invoice' => $commercialInvoice,
            'customers' => $customers,
            'products' => $products,
        ]);
    }

    public function update(Request $request, CommercialInvoice $commercialInvoice)
    {
        $business = app('current_business');
        if (!auth()->user()->hasPermission('invoices.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        abort_if($commercialInvoice->business_id !== $business->id, 404);

        $validated = $this->validateInvoiceRequest($request);

        try {
            $invoice = $this->invoiceService->updateDraft($commercialInvoice, $business, auth()->user(), $validated);
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['invoice' => $e->getMessage()]);
        }

        if ($request->input('action') === 'issue') {
            try {
                $invoice = $this->invoiceService->issue($invoice, $business, auth()->user());
                return redirect()->route('app.commercial-invoices.show', $invoice)
                    ->with('status', __('app.ci_issued_success', ['number' => $invoice->invoice_number]));
            } catch (DomainException|InvalidArgumentException $e) {
                return redirect()->route('app.commercial-invoices.edit', $invoice)
                    ->withErrors(['invoice' => $e->getMessage()]);
            }
        }

        return redirect()->route('app.commercial-invoices.show', $invoice)
            ->with('status', __('app.ci_draft_saved'));
    }

    public function issue(CommercialInvoice $commercialInvoice)
    {
        $business = app('current_business');
        if (!auth()->user()->hasPermission('invoices.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        abort_if($commercialInvoice->business_id !== $business->id, 404);

        try {
            $invoice = $this->invoiceService->issue($commercialInvoice, $business, auth()->user());
            return redirect()->route('app.commercial-invoices.show', $invoice)
                ->with('status', __('app.ci_issued_success', ['number' => $invoice->invoice_number]));
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }
    }

    public function cancel(Request $request, CommercialInvoice $commercialInvoice)
    {
        $business = app('current_business');
        if (!auth()->user()->hasPermission('invoices.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        abort_if($commercialInvoice->business_id !== $business->id, 404);

        $validated = $request->validate([
            'cancellation_reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        try {
            $invoice = $this->invoiceService->cancel($commercialInvoice, $business, auth()->user(), $validated['cancellation_reason']);
            return redirect()->route('app.commercial-invoices.show', $invoice)
                ->with('status', __('app.ci_cancelled_success'));
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }
    }

    public function destroy(CommercialInvoice $commercialInvoice)
    {
        $business = app('current_business');
        if (!auth()->user()->hasPermission('invoices.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        abort_if($commercialInvoice->business_id !== $business->id, 404);

        try {
            $this->invoiceService->deleteDraft($commercialInvoice, $business, auth()->user());
            return redirect()->route('app.commercial-invoices.index')
                ->with('status', __('app.ci_draft_deleted'));
        } catch (DomainException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }
    }

    public function pdf(Request $request, CommercialInvoice $commercialInvoice)
    {
        $business = app('current_business');
        if (!auth()->user()->hasPermission('invoices.view', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        abort_if($commercialInvoice->business_id !== $business->id, 404);

        try {
            $binary = $this->pdfService->renderPdfBinary($commercialInvoice, $business);
        } catch (RuntimeException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }

        $safeNumber = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($commercialInvoice->invoice_number ?: 'DRAFT-' . $commercialInvoice->id));
        $filename = "commercial-invoice-{$safeNumber}.pdf";
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    private function activeCustomers(int $businessId)
    {
        return Customer::where('business_id', $businessId)
            ->where('is_active', true)
            ->select([
                'id', 'customer_type', 'name', 'customer_code', 'contact_person',
                'phone', 'email', 'billing_address_line1', 'billing_address_line2', 'city', 'district', 'country',
                'shipping_address_line1', 'shipping_address_line2', 'shipping_city', 'shipping_district', 'shipping_country',
            ])
            ->orderBy('name')
            ->get();
    }

    private function activeProducts(int $businessId)
    {
        return Product::where('business_id', $businessId)
            ->where('is_active', true)
            ->select(['id', 'type', 'code', 'name', 'description', 'unit_of_measure', 'selling_price'])
            ->orderBy('name')
            ->get();
    }

    private function validateInvoiceRequest(Request $request): array
    {
        return $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'customer_type' => ['nullable', 'in:business,individual'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_code' => ['nullable', 'string', 'max:60'],
            'customer_contact_person' => ['nullable', 'string', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
            'customer_email' => ['nullable', 'email', 'max:150'],
            'customer_billing_address' => ['nullable', 'string', 'max:1000'],
            'customer_shipping_address' => ['nullable', 'string', 'max:1000'],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'payment_terms' => ['nullable', 'string', 'max:100'],
            'invoice_locale' => ['nullable', 'in:en,si,ta'],
            'invoice_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'terms' => ['nullable', 'string', 'max:2000'],
            'footer_notes' => ['nullable', 'string', 'max:2000'],
            'payment_instructions' => ['nullable', 'string', 'max:2000'],
            'show_bank_details' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.item_type' => ['nullable', 'in:product,service'],
            'items.*.item_code' => ['nullable', 'string', 'max:60'],
            'items.*.description' => ['required', 'string', 'max:500'],
            'items.*.unit_of_measure' => ['nullable', 'string', 'max:40'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
        ]);
    }
}
