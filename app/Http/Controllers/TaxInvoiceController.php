<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Customer;
use App\Models\Product;
use App\Models\TaxInvoice;
use App\Models\VatRule;
use App\Services\TaxInvoicePdfService;
use App\Services\TaxInvoiceService;
use DomainException;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class TaxInvoiceController extends Controller
{
    private TaxInvoiceService $invoiceService;
    private TaxInvoicePdfService $pdfService;

    public function __construct(TaxInvoiceService $invoiceService, TaxInvoicePdfService $pdfService)
    {
        $this->invoiceService = $invoiceService;
        $this->pdfService = $pdfService;
    }

    public function index(Request $request)
    {
        $business = app('current_business');
        if (!auth()->user()->hasPermission('invoices.view', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $query = TaxInvoice::where('business_id', $business->id)
            ->select([
                'id',
                'uuid',
                'business_id',
                'customer_id',
                'status',
                'invoice_number',
                'invoice_locale',
                'invoice_date',
                'supply_date',
                'due_date',
                'customer_name',
                'customer_tin',
                'net_total',
                'vat_total',
                'grand_total',
                'issued_at',
                'created_at',
            ]);

        if ($request->filled('search')) {
            $term = trim((string) $request->query('search'));
            $query->where(function ($q) use ($term) {
                $q->where('invoice_number', 'like', "{$term}%")
                    ->orWhere('customer_name', 'like', "{$term}%")
                    ->orWhere('customer_tin', 'like', "{$term}%")
                    ->orWhere('customer_code', 'like', "{$term}%")
                    ->orWhere('customer_vat_number', 'like', "{$term}%");
            });
        }

        if ($request->filled('status') && in_array($request->query('status'), [TaxInvoice::STATUS_DRAFT, TaxInvoice::STATUS_ISSUED], true)) {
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

        return view('invoices.index', [
            'business' => $business,
            'invoices' => $invoices,
            'customers' => $customers,
            'canManage' => auth()->user()->hasPermission('invoices.manage', $business->id),
        ]);
    }

    public function create()
    {
        $business = app('current_business');
        if (!auth()->user()->hasPermission('invoices.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        return view('invoices.form', $this->formViewData($business, null));
    }

    public function store(Request $request)
    {
        $business = app('current_business');
        if (!auth()->user()->hasPermission('invoices.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $validated = $this->validateInvoiceRequest($request);

        try {
            $invoice = $this->invoiceService->createDraft($business, $validated, auth()->user());
        } catch (DomainException|InvalidArgumentException|RuntimeException $e) {
            return back()->withInput()->withErrors(['invoice' => $e->getMessage()]);
        }

        return redirect()
            ->route('app.tax-invoices.show', $invoice)
            ->with('status', __('app.tax_invoice_draft_created'));
    }

    public function show(TaxInvoice $taxInvoice)
    {
        $business = app('current_business');
        if (!auth()->user()->hasPermission('invoices.view', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        if ((int) $taxInvoice->business_id !== (int) $business->id) {
            abort(404);
        }

        $taxInvoice->load(['items', 'histories.performer', 'customer', 'issuer', 'creator', 'numberLog']);
        $vatStatusOnSupply = $business->vatRegistrationStatusOn($taxInvoice->supply_date);

        return view('invoices.show', [
            'business' => $business,
            'invoice' => $taxInvoice,
            'vatStatusOnSupply' => $vatStatusOnSupply,
            'canManage' => auth()->user()->hasPermission('invoices.manage', $business->id),
        ]);
    }

    public function edit(TaxInvoice $taxInvoice)
    {
        $business = app('current_business');
        if (!auth()->user()->hasPermission('invoices.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        if ((int) $taxInvoice->business_id !== (int) $business->id) {
            abort(404);
        }

        if (!$taxInvoice->isDraft()) {
            return redirect()
                ->route('app.tax-invoices.show', $taxInvoice)
                ->withErrors(['invoice' => __('app.tax_invoice_issued_immutable')]);
        }

        $taxInvoice->load('items');

        return view('invoices.form', $this->formViewData($business, $taxInvoice));
    }

    public function update(Request $request, TaxInvoice $taxInvoice)
    {
        $business = app('current_business');
        if (!auth()->user()->hasPermission('invoices.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        if ((int) $taxInvoice->business_id !== (int) $business->id) {
            abort(404);
        }

        $validated = $this->validateInvoiceRequest($request);

        try {
            $updated = $this->invoiceService->updateDraft($taxInvoice, $business, $validated, auth()->user());
        } catch (DomainException|InvalidArgumentException|RuntimeException $e) {
            return back()->withInput()->withErrors(['invoice' => $e->getMessage()]);
        }

        return redirect()
            ->route('app.tax-invoices.show', $updated)
            ->with('status', __('app.tax_invoice_draft_updated'));
    }

    public function issue(TaxInvoice $taxInvoice)
    {
        $business = app('current_business');
        if (!auth()->user()->hasPermission('invoices.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        if ((int) $taxInvoice->business_id !== (int) $business->id) {
            abort(404);
        }

        try {
            $issued = $this->invoiceService->issue($taxInvoice, $business, auth()->user());
        } catch (DomainException|InvalidArgumentException|RuntimeException $e) {
            return redirect()
                ->route('app.tax-invoices.show', $taxInvoice)
                ->withErrors(['invoice' => $e->getMessage()]);
        }

        return redirect()
            ->route('app.tax-invoices.show', $issued)
            ->with('status', __('app.tax_invoice_issued_success', ['number' => $issued->invoice_number]));
    }

    public function pdf(Request $request, TaxInvoice $taxInvoice)
    {
        $business = app('current_business');
        if (!auth()->user()->hasPermission('invoices.view', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        if ((int) $taxInvoice->business_id !== (int) $business->id) {
            abort(404);
        }

        $binary = $this->pdfService->renderPdfBinary($taxInvoice, $business);
        $filename = $this->pdfService->filename($taxInvoice);
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition . '; filename="' . $filename . '"',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    private function validateInvoiceRequest(Request $request): array
    {
        return $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'customer_type' => ['nullable', 'in:individual,business'],
            'customer_name' => ['required_without:customer_id', 'nullable', 'string', 'max:255'],
            'customer_code' => ['nullable', 'string', 'max:60'],
            'customer_tin' => ['nullable', 'string', 'max:30'],
            'customer_is_vat_registered' => ['nullable', 'boolean'],
            'customer_vat_number' => ['nullable', 'string', 'max:50'],
            'customer_contact_person' => ['nullable', 'string', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
            'customer_email' => ['nullable', 'email', 'max:150'],
            'customer_billing_address' => ['nullable', 'string', 'max:1000'],
            'customer_shipping_address' => ['nullable', 'string', 'max:1000'],
            'invoice_date' => ['required', 'date'],
            'supply_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'payment_terms' => ['nullable', 'string', 'max:100'],
            'branch_code' => ['nullable', 'string', 'max:15'],
            'invoice_locale' => ['required', 'in:en,si,ta'],
            'pricing_mode' => ['required', 'in:exclusive,inclusive'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'terms' => ['nullable', 'string', 'max:3000'],
            'payment_instructions' => ['nullable', 'string', 'max:2000'],
            'show_bank_details' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.item_type' => ['nullable', 'in:product,service'],
            'items.*.item_code' => ['nullable', 'string', 'max:60'],
            'items.*.description' => ['required', 'string', 'max:500'],
            'items.*.unit_of_measure' => ['nullable', 'string', 'max:40'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['required', 'numeric', 'gte:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'gte:0'],
            'items.*.vat_category' => ['required', 'in:standard,zero_rated,exempt,out_of_scope'],
            'items.*.vat_supply_type' => ['nullable', 'string', 'max:60'],
            'items.*.eligibility_confirmed' => ['nullable', 'boolean'],
            'items.*.is_integral_to_taxable_supply' => ['nullable', 'boolean'],
            'items.*.integral_disclosure_reason' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function formViewData(Business $business, ?TaxInvoice $invoice): array
    {
        $customers = Customer::where('business_id', $business->id)
            ->where(function ($q) use ($invoice) {
                $q->where('is_active', true);
                if ($invoice && $invoice->customer_id) {
                    $q->orWhere('id', $invoice->customer_id);
                }
            })
            ->select([
                'id', 'customer_type', 'customer_code', 'name', 'tin',
                'is_vat_registered', 'vat_number', 'contact_person', 'phone', 'email',
                'billing_address_line1', 'billing_address_line2', 'city', 'district', 'country',
                'has_shipping_address', 'shipping_address_line1', 'shipping_address_line2',
                'shipping_city', 'shipping_district', 'shipping_country',
            ])
            ->orderBy('name')
            ->get();

        $products = Product::where('business_id', $business->id)
            ->where('is_active', true)
            ->select([
                'id', 'item_type', 'code', 'name', 'description', 'unit_of_measure',
                'selling_price', 'vat_category', 'vat_supply_type',
            ])
            ->orderBy('name')
            ->get();

        $vatRules = VatRule::where('is_active', true)
            ->whereIn('category', [
                VatRule::CATEGORY_STANDARD,
                VatRule::CATEGORY_ZERO_RATED,
                VatRule::CATEGORY_EXEMPT,
                VatRule::CATEGORY_OUT_OF_SCOPE,
            ])
            ->select(['id', 'code', 'name', 'category', 'supply_type', 'rate', 'effective_from', 'effective_to'])
            ->orderBy('category')
            ->orderByDesc('effective_from')
            ->get();

        return [
            'business' => $business->loadMissing('settings'),
            'invoice' => $invoice,
            'customers' => $customers,
            'products' => $products,
            'vatRules' => $vatRules,
        ];
    }
}
