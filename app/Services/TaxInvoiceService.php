<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Product;
use App\Models\TaxInvoice;
use App\Models\TaxInvoiceHistory;
use App\Models\TaxInvoiceItem;
use App\Models\TaxInvoiceNumberLog;
use App\Models\User;
use App\Models\VatRule;
use App\Support\DecimalMath;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TaxInvoiceService
{
    private VatCalculationService $vatCalculationService;
    private VatRuleService $vatRuleService;
    private TaxInvoiceNumberingService $numberingService;

    public function __construct(
        VatCalculationService $vatCalculationService,
        VatRuleService $vatRuleService,
        TaxInvoiceNumberingService $numberingService
    ) {
        $this->vatCalculationService = $vatCalculationService;
        $this->vatRuleService = $vatRuleService;
        $this->numberingService = $numberingService;
    }

    /**
     * Create a draft tax invoice with server-side VAT & decimal calculations.
     */
    public function createDraft(Business $business, array $data, User $actor): TaxInvoice
    {
        return DB::transaction(function () use ($business, $data, $actor) {
            $supplyDate = Carbon::parse($data['supply_date'])->toDateString();
            $invoiceDate = Carbon::parse($data['invoice_date'])->toDateString();
            $pricingMode = $this->normalizePricingMode($data['pricing_mode'] ?? TaxInvoice::PRICING_EXCLUSIVE);
            $invoiceLocale = $this->normalizeLocale($data['invoice_locale'] ?? ($business->settings?->invoice_locale ?? 'en'));
            $branchCode = $this->numberingService->validateBranchCode((string) ($data['branch_code'] ?? 'MAIN'));

            $customerSnapshot = $this->resolveCustomerSnapshot($business, $data, true);
            $supplierSnapshot = $this->buildSupplierSnapshot($business);
            $bankSnapshot = $this->buildBankSnapshot($business, $data);

            $calculated = $this->calculateLines($business, $supplyDate, $pricingMode, $data['items'] ?? []);

            $invoice = TaxInvoice::create(array_merge($supplierSnapshot, $customerSnapshot, [
                'business_id' => $business->id,
                'status' => TaxInvoice::STATUS_DRAFT,
                'invoice_number' => null,
                'branch_code' => $branchCode,
                'invoice_locale' => $invoiceLocale,
                'currency' => 'LKR',
                'invoice_date' => $invoiceDate,
                'supply_date' => $supplyDate,
                'payment_terms' => $this->nullableTrim($data['payment_terms'] ?? null),
                'due_date' => !empty($data['due_date']) ? Carbon::parse($data['due_date'])->toDateString() : null,
                'pricing_mode' => $pricingMode,
                'subtotal_before_discount' => $calculated['totals']['subtotal_before_discount'],
                'discount_total' => $calculated['totals']['discount_total'],
                'net_total' => $calculated['totals']['net_total'],
                'taxable_amount' => $calculated['totals']['taxable_amount'],
                'zero_rated_amount' => $calculated['totals']['zero_rated_amount'],
                'exempt_amount' => $calculated['totals']['exempt_amount'],
                'out_of_scope_amount' => $calculated['totals']['out_of_scope_amount'],
                'vat_total' => $calculated['totals']['vat_total'],
                'grand_total' => $calculated['totals']['grand_total'],
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'terms' => $this->nullableTrim($data['terms'] ?? ($business->settings?->invoice_terms ?? null)),
                'payment_instructions' => $this->nullableTrim($data['payment_instructions'] ?? ($business->settings?->invoice_payment_instructions ?? null)),
                'show_bank_details' => $bankSnapshot['show_bank_details'],
                'bank_details_snapshot' => $bankSnapshot['bank_details_snapshot'],
                'created_by_user_id' => $actor->id,
                'updated_by_user_id' => $actor->id,
            ]));

            $this->persistItems($invoice, $calculated['lines']);

            $this->recordHistory($invoice, 'draft_created', null, TaxInvoice::STATUS_DRAFT, $actor, null, [
                'grand_total' => $invoice->grand_total,
                'line_count' => count($calculated['lines']),
            ]);

            $this->recordAudit($business, $actor, 'tax_invoice_draft_created', $invoice, null, [
                'status' => $invoice->status,
                'customer_name' => $invoice->customer_name,
                'supply_date' => $invoice->supply_date->toDateString(),
                'grand_total' => $invoice->grand_total,
            ]);

            return $invoice->load(['items', 'histories']);
        });
    }

    /**
     * Update an existing draft tax invoice and recalculate all totals server-side.
     */
    public function updateDraft(TaxInvoice $invoice, Business $business, array $data, User $actor): TaxInvoice
    {
        return DB::transaction(function () use ($invoice, $business, $data, $actor) {
            $locked = TaxInvoice::withoutGlobalScopes()
                ->where('business_id', $business->id)
                ->lockForUpdate()
                ->findOrFail($invoice->id);

            if ($locked->status !== TaxInvoice::STATUS_DRAFT) {
                throw new DomainException('Issued tax invoices are immutable and cannot be edited.');
            }

            $oldValues = [
                'customer_name' => $locked->customer_name,
                'supply_date' => $locked->supply_date->toDateString(),
                'grand_total' => $locked->grand_total,
            ];

            $supplyDate = Carbon::parse($data['supply_date'])->toDateString();
            $invoiceDate = Carbon::parse($data['invoice_date'])->toDateString();
            $pricingMode = $this->normalizePricingMode($data['pricing_mode'] ?? $locked->pricing_mode);
            $invoiceLocale = $this->normalizeLocale($data['invoice_locale'] ?? $locked->invoice_locale);
            $branchCode = $this->numberingService->validateBranchCode((string) ($data['branch_code'] ?? $locked->branch_code ?? 'MAIN'));

            $customerSnapshot = $this->resolveCustomerSnapshot($business, $data, false, $locked->customer_id);
            $supplierSnapshot = $this->buildSupplierSnapshot($business);
            $bankSnapshot = $this->buildBankSnapshot($business, $data);

            $calculated = $this->calculateLines($business, $supplyDate, $pricingMode, $data['items'] ?? []);

            $locked->update(array_merge($supplierSnapshot, $customerSnapshot, [
                'branch_code' => $branchCode,
                'invoice_locale' => $invoiceLocale,
                'invoice_date' => $invoiceDate,
                'supply_date' => $supplyDate,
                'payment_terms' => $this->nullableTrim($data['payment_terms'] ?? null),
                'due_date' => !empty($data['due_date']) ? Carbon::parse($data['due_date'])->toDateString() : null,
                'pricing_mode' => $pricingMode,
                'subtotal_before_discount' => $calculated['totals']['subtotal_before_discount'],
                'discount_total' => $calculated['totals']['discount_total'],
                'net_total' => $calculated['totals']['net_total'],
                'taxable_amount' => $calculated['totals']['taxable_amount'],
                'zero_rated_amount' => $calculated['totals']['zero_rated_amount'],
                'exempt_amount' => $calculated['totals']['exempt_amount'],
                'out_of_scope_amount' => $calculated['totals']['out_of_scope_amount'],
                'vat_total' => $calculated['totals']['vat_total'],
                'grand_total' => $calculated['totals']['grand_total'],
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'terms' => $this->nullableTrim($data['terms'] ?? null),
                'payment_instructions' => $this->nullableTrim($data['payment_instructions'] ?? null),
                'show_bank_details' => $bankSnapshot['show_bank_details'],
                'bank_details_snapshot' => $bankSnapshot['bank_details_snapshot'],
                'updated_by_user_id' => $actor->id,
            ]));

            TaxInvoiceItem::withoutGlobalScopes()
                ->where('business_id', $business->id)
                ->where('tax_invoice_id', $locked->id)
                ->delete();

            $this->persistItems($locked, $calculated['lines']);

            $this->recordHistory($locked, 'draft_updated', TaxInvoice::STATUS_DRAFT, TaxInvoice::STATUS_DRAFT, $actor, null, [
                'grand_total' => $locked->grand_total,
                'line_count' => count($calculated['lines']),
            ]);

            $this->recordAudit($business, $actor, 'tax_invoice_draft_updated', $locked, $oldValues, [
                'customer_name' => $locked->customer_name,
                'supply_date' => $locked->supply_date->toDateString(),
                'grand_total' => $locked->grand_total,
            ]);

            return $locked->load(['items', 'histories']);
        });
    }

    /**
     * Atomically validate, recalculate, allocate statutory serial number, and issue a tax invoice.
     * Any validation or allocation failure rolls back the entire transaction cleanly.
     */
    public function issue(TaxInvoice $invoice, Business $business, User $actor): TaxInvoice
    {
        return DB::transaction(function () use ($invoice, $business, $actor) {
            $locked = TaxInvoice::withoutGlobalScopes()
                ->where('business_id', $business->id)
                ->with('items')
                ->lockForUpdate()
                ->findOrFail($invoice->id);

            if ($locked->status !== TaxInvoice::STATUS_DRAFT) {
                throw new DomainException('Only draft tax invoices can be issued.');
            }

            if ($locked->items->isEmpty()) {
                throw new DomainException('Cannot issue a tax invoice without at least one line item.');
            }

            $supplyDate = $locked->supply_date->toDateString();
            $invoiceDate = $locked->invoice_date->toDateString();

            $this->assertBusinessCanIssueTaxInvoice($business, $supplyDate);
            $this->validateBuyerForTaxInvoice($locked);

            // Re-verify all lines against the VAT compliance engine on supply_date before locking
            $lineInputs = $locked->items->map(function (TaxInvoiceItem $item) {
                return [
                    'product_id' => $item->product_id,
                    'item_type' => $item->item_type,
                    'item_code' => $item->item_code,
                    'description' => $item->description,
                    'unit_of_measure' => $item->unit_of_measure,
                    'quantity' => (string) $item->quantity,
                    'unit_price' => (string) $item->unit_price,
                    'discount_amount' => (string) $item->discount_amount,
                    'vat_category' => $item->vat_category,
                    'vat_supply_type' => $item->vat_supply_type,
                    'eligibility_confirmed' => (bool) $item->eligibility_confirmed,
                    'is_integral_to_taxable_supply' => (bool) $item->is_integral_to_taxable_supply,
                    'integral_disclosure_reason' => $item->integral_disclosure_reason,
                ];
            })->all();

            $calculated = $this->calculateLines($business, $supplyDate, $locked->pricing_mode, $lineInputs);
            $supplierSnapshot = $this->buildSupplierSnapshot($business);

            TaxInvoiceItem::withoutGlobalScopes()
                ->where('business_id', $business->id)
                ->where('tax_invoice_id', $locked->id)
                ->delete();

            $this->persistItems($locked, $calculated['lines']);

            // Allocate statutory tax invoice serial number atomically using business timezone actual issue timestamp
            $businessTimezone = $business->settings?->timezone ?: config('app.timezone', 'Asia/Colombo');
            $issuedAtLocal = Carbon::now($businessTimezone);
            $issuedAt = $issuedAtLocal->copy()->setTimezone(config('app.timezone', 'UTC'));

            $allocation = $this->numberingService->allocateNext(
                $business,
                $issuedAtLocal,
                $locked->branch_code ?: 'MAIN',
                $actor
            );

            $numberLog = TaxInvoiceNumberLog::where('business_id', $business->id)
                ->where('serial_number', $allocation['serial_number'])
                ->firstOrFail();

            $locked->update(array_merge($supplierSnapshot, [
                'status' => TaxInvoice::STATUS_ISSUED,
                'invoice_number' => $allocation['serial_number'],
                'tax_invoice_number_log_id' => $numberLog->id,
                'subtotal_before_discount' => $calculated['totals']['subtotal_before_discount'],
                'discount_total' => $calculated['totals']['discount_total'],
                'net_total' => $calculated['totals']['net_total'],
                'taxable_amount' => $calculated['totals']['taxable_amount'],
                'zero_rated_amount' => $calculated['totals']['zero_rated_amount'],
                'exempt_amount' => $calculated['totals']['exempt_amount'],
                'out_of_scope_amount' => $calculated['totals']['out_of_scope_amount'],
                'vat_total' => $calculated['totals']['vat_total'],
                'grand_total' => $calculated['totals']['grand_total'],
                'issued_at' => $issuedAt,
                'issued_by_user_id' => $actor->id,
                'updated_by_user_id' => $actor->id,
            ]));

            $this->recordHistory($locked, 'issued', TaxInvoice::STATUS_DRAFT, TaxInvoice::STATUS_ISSUED, $actor, null, [
                'invoice_number' => $allocation['serial_number'],
                'tax_invoice_number_log_id' => $numberLog->id,
                'grand_total' => $locked->grand_total,
            ]);

            $this->recordAudit($business, $actor, 'tax_invoice_issued', $locked, [
                'status' => TaxInvoice::STATUS_DRAFT,
                'invoice_number' => null,
            ], [
                'status' => TaxInvoice::STATUS_ISSUED,
                'invoice_number' => $allocation['serial_number'],
                'supply_date' => $supplyDate,
                'grand_total' => $locked->grand_total,
            ]);

            return $locked->load(['items', 'histories', 'numberLog']);
        });
    }

    /**
     * Verify business VAT registration status on supply_date and statutory supplier details.
     */
    public function assertBusinessCanIssueTaxInvoice(Business $business, string $supplyDate): void
    {
        $vatStatus = $business->vatRegistrationStatusOn($supplyDate);

        if ($vatStatus === Business::VAT_STATUS_UNKNOWN) {
            throw new DomainException(
                "Business VAT registration status on [{$supplyDate}] is unknown. Statutory tax invoice issuance is blocked until VAT history is verified."
            );
        }

        if ($vatStatus !== Business::VAT_STATUS_REGISTERED) {
            throw new DomainException(
                "Business was not VAT-registered on [{$supplyDate}] and cannot issue a statutory VAT tax invoice."
            );
        }

        $tin = trim((string) $business->tin);
        $vatNumber = trim((string) $business->vat_number);

        if ($tin === '' || !preg_match((string) config('vat.tin_regex', '/^\d{9}$/'), $tin)) {
            throw new DomainException('Business 9-digit TIN must be configured in Business Settings before issuing a statutory tax invoice.');
        }

        if ($vatNumber === '' || !preg_match((string) config('vat.vat_number_regex', '/^[A-Za-z0-9\-]{6,30}$/'), $vatNumber)) {
            throw new DomainException('Business VAT registration number must be configured in Business Settings before issuing a statutory tax invoice.');
        }

        if (trim((string) ($business->legal_name ?: $business->name)) === '' || trim((string) $business->address_line1) === '') {
            throw new DomainException('Business legal/trading name and address must be configured before issuing a statutory tax invoice.');
        }
    }

    /**
     * Validate buyer statutory details required for a Sri Lankan tax invoice.
     */
    public function validateBuyerForTaxInvoice(TaxInvoice $invoice): void
    {
        if (trim((string) $invoice->customer_name) === '') {
            throw new DomainException('Customer name is required to issue a tax invoice.');
        }

        if (trim((string) $invoice->customer_billing_address) === '') {
            throw new DomainException('Customer billing address is required on a statutory tax invoice.');
        }

        $tin = $this->nullableTrim($invoice->customer_tin);
        $vatNumber = $this->nullableTrim($invoice->customer_vat_number);

        if ($tin !== null && !preg_match((string) config('vat.tin_regex', '/^\d{9}$/'), $tin)) {
            throw new DomainException('Customer TIN must be a valid 9-digit number.');
        }

        if ($vatNumber !== null && !preg_match((string) config('vat.vat_number_regex', '/^[A-Za-z0-9\-]{6,30}$/'), $vatNumber)) {
            throw new DomainException('Customer VAT registration number format is invalid.');
        }

        if ($invoice->customer_is_vat_registered) {
            if ($tin === null) {
                throw new DomainException(
                    'A VAT-registered purchaser requires a valid 9-digit TIN on a statutory tax invoice.'
                );
            }
        }
    }

    /**
     * Server-side line & total calculation delegating all VAT rule resolution and tax math to VatCalculationService.
     */
    public function calculateLines(Business $business, string $supplyDate, string $pricingMode, array $linesInput, bool $persistCustomProducts = true): array
    {
        $isInclusive = $pricingMode === TaxInvoice::PRICING_INCLUSIVE;
        $calculatedLines = [];

        $subtotalBeforeDiscount = '0.00';
        $discountTotal = '0.00';
        $netTotal = '0.00';
        $taxableAmount = '0.00';
        $zeroRatedAmount = '0.00';
        $exemptAmount = '0.00';
        $outOfScopeAmount = '0.00';
        $vatTotal = '0.00';
        $grandTotal = '0.00';

        if (empty($linesInput)) {
            return [
                'lines' => [],
                'totals' => [
                    'subtotal_before_discount' => $subtotalBeforeDiscount,
                    'discount_total' => $discountTotal,
                    'net_total' => $netTotal,
                    'taxable_amount' => $taxableAmount,
                    'zero_rated_amount' => $zeroRatedAmount,
                    'exempt_amount' => $exemptAmount,
                    'out_of_scope_amount' => $outOfScopeAmount,
                    'vat_total' => $vatTotal,
                    'grand_total' => $grandTotal,
                ],
            ];
        }

        $taxableLineCount = 0;
        $integralDisclosureCount = 0;

        foreach (array_values($linesInput) as $idx => $raw) {
            $product = null;
            if (!empty($raw['product_id'])) {
                $product = Product::withoutGlobalScopes()
                    ->where('business_id', $business->id)
                    ->where('id', (int) $raw['product_id'])
                    ->first();

                if (!$product) {
                    throw new DomainException('Selected product or service does not belong to this business.');
                }
            }

            $description = trim((string) ($raw['description'] ?? ($product?->description ?: $product?->name ?: '')));
            if ($description === '') {
                throw new InvalidArgumentException('Line ' . ($idx + 1) . ' requires a description.');
            }

            $quantity = DecimalMath::normalize((string) ($raw['quantity'] ?? '1'));
            $unitPrice = DecimalMath::normalize((string) ($raw['unit_price'] ?? ($product?->selling_price ?? '0')));
            $discountAmount = DecimalMath::roundHalfUp(DecimalMath::normalize((string) ($raw['discount_amount'] ?? '0')), 2);

            if (DecimalMath::comp($quantity, '0', 4) <= 0) {
                throw new InvalidArgumentException('Line ' . ($idx + 1) . ' quantity must be greater than zero.');
            }
            if (DecimalMath::comp($unitPrice, '0', 4) < 0 || DecimalMath::comp($discountAmount, '0', 2) < 0) {
                throw new InvalidArgumentException('Line ' . ($idx + 1) . ' unit price and discount must be non-negative.');
            }

            $lineBeforeDiscount = DecimalMath::roundHalfUp(DecimalMath::mul($unitPrice, $quantity, 8), 2);
            if (DecimalMath::comp($discountAmount, $lineBeforeDiscount, 2) > 0) {
                throw new InvalidArgumentException('Line ' . ($idx + 1) . ' discount cannot exceed the line amount.');
            }

            $discountedLineTotal = DecimalMath::sub($lineBeforeDiscount, $discountAmount, 2);

            $category = (string) ($raw['vat_category'] ?? ($product?->vat_category ?? VatRule::CATEGORY_STANDARD));
            $supplyType = $this->nullableTrim($raw['vat_supply_type'] ?? ($product?->vat_supply_type ?? null));
            $eligibilityConfirmed = (bool) ($raw['eligibility_confirmed'] ?? false);
            $isIntegralToTaxable = (bool) ($raw['is_integral_to_taxable_supply'] ?? false);
            $integralReason = $this->nullableTrim($raw['integral_disclosure_reason'] ?? null);

            if ($category === VatRule::CATEGORY_FINANCIAL_SERVICES) {
                throw new DomainException(
                    'Financial-services VAT (Section 25C) cannot be applied as ordinary invoice-line VAT.'
                );
            }

            if (in_array($category, [VatRule::CATEGORY_STANDARD, VatRule::CATEGORY_ZERO_RATED], true)) {
                $taxableLineCount++;
            }

            if (in_array($category, [VatRule::CATEGORY_EXEMPT, VatRule::CATEGORY_OUT_OF_SCOPE], true)) {
                if (!$eligibilityConfirmed || !$isIntegralToTaxable) {
                    throw new DomainException(
                        'Exempt or out-of-scope supplies cannot be included as ordinary tax invoice lines; they may only be separately disclosed when confirmed as directly related or integral to a taxable supply (Circular SEC/2026/E/03).'
                    );
                }
                if ($integralReason === null || mb_strlen($integralReason) < 5) {
                    throw new DomainException(
                        'A meaningful disclosure reason (minimum 5 characters) is required when disclosing an exempt or out-of-scope supply integral to a taxable supply (Circular SEC/2026/E/03).'
                    );
                }
                $integralDisclosureCount++;
            }

            // Delegate VAT rule selection and tax math to VatCalculationService (no hardcoded rates)
            $vatCalc = $this->vatCalculationService->calculateLine([
                'amount' => $discountedLineTotal,
                'quantity' => '1',
                'category' => $category,
                'supply_type' => $supplyType,
                'eligibility_confirmed' => $eligibilityConfirmed,
                'is_vat_inclusive' => $isInclusive,
            ], $business, $supplyDate);

            $subtotalBeforeDiscount = DecimalMath::add($subtotalBeforeDiscount, $lineBeforeDiscount, 2);
            $discountTotal = DecimalMath::add($discountTotal, $discountAmount, 2);
            $netTotal = DecimalMath::add($netTotal, $vatCalc['net_amount'], 2);
            $vatTotal = DecimalMath::add($vatTotal, $vatCalc['vat_amount'], 2);
            $grandTotal = DecimalMath::add($grandTotal, $vatCalc['gross_amount'], 2);

            if ($vatCalc['category'] === VatRule::CATEGORY_STANDARD) {
                $taxableAmount = DecimalMath::add($taxableAmount, $vatCalc['net_amount'], 2);
            } elseif ($vatCalc['category'] === VatRule::CATEGORY_ZERO_RATED) {
                $zeroRatedAmount = DecimalMath::add($zeroRatedAmount, $vatCalc['net_amount'], 2);
            } elseif ($vatCalc['category'] === VatRule::CATEGORY_EXEMPT) {
                $exemptAmount = DecimalMath::add($exemptAmount, $vatCalc['net_amount'], 2);
            } elseif ($vatCalc['category'] === VatRule::CATEGORY_OUT_OF_SCOPE) {
                $outOfScopeAmount = DecimalMath::add($outOfScopeAmount, $vatCalc['net_amount'], 2);
            }

            $itemType = in_array(($raw['item_type'] ?? $product?->item_type), ['product', 'service'], true)
                ? ($raw['item_type'] ?? $product?->item_type)
                : 'product';
            $unitOfMeasure = $this->nullableTrim($raw['unit_of_measure'] ?? ($product?->unit_of_measure ?? null));

            // Auto-save custom product line into company inventory for future reuse
            if ($product === null && $persistCustomProducts) {
                $product = Product::withoutGlobalScopes()
                    ->where('business_id', $business->id)
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($description)])
                    ->first();

                if ($product === null) {
                    $nextProdNum = Product::withoutGlobalScopes()->where('business_id', $business->id)->count() + 1;
                    $customCode = $this->nullableTrim($raw['item_code'] ?? null);
                    if ($customCode === null) {
                        do {
                            $candidateCode = 'PRD-' . str_pad((string) $nextProdNum, 4, '0', STR_PAD_LEFT);
                            $codeExists = Product::withoutGlobalScopes()
                                ->where('business_id', $business->id)
                                ->where('code', $candidateCode)
                                ->exists();
                            $nextProdNum++;
                        } while ($codeExists);
                        $customCode = $candidateCode;
                    }

                    $product = Product::create([
                        'business_id' => $business->id,
                        'item_type' => $itemType,
                        'code' => $customCode,
                        'name' => mb_substr($description, 0, 255),
                        'description' => $description,
                        'unit_of_measure' => $unitOfMeasure ?? 'pcs',
                        'selling_price' => DecimalMath::roundHalfUp($unitPrice, 2),
                        'vat_rule_id' => $vatCalc['rule_id'],
                        'vat_category' => $vatCalc['category'],
                        'vat_supply_type' => $vatCalc['supply_type'],
                        'is_active' => true,
                        'created_by_user_id' => auth()->id(),
                        'updated_by_user_id' => auth()->id(),
                    ]);

                    AuditLog::log('product_created', $product, null, $product->only([
                        'code', 'item_type', 'name', 'selling_price', 'vat_category', 'vat_supply_type', 'is_active',
                    ]));
                }
            }

            $calculatedLines[] = [
                'line_number' => $idx + 1,
                'product_id' => $product?->id,
                'item_type' => $itemType,
                'item_code' => $this->nullableTrim($raw['item_code'] ?? ($product?->code ?? null)),
                'description' => $description,
                'unit_of_measure' => $unitOfMeasure,
                'quantity' => DecimalMath::roundHalfUp($quantity, 4),
                'unit_price' => DecimalMath::roundHalfUp($unitPrice, 2),
                'discount_amount' => $discountAmount,
                'is_vat_inclusive' => $isInclusive,
                'vat_rule_id' => $vatCalc['rule_id'],
                'vat_rule_code' => $vatCalc['rule_code'],
                'vat_category' => $vatCalc['category'],
                'vat_supply_type' => $vatCalc['supply_type'],
                'vat_rate' => $vatCalc['rate'],
                'vat_legal_reference' => $vatCalc['legal_reference'],
                'eligibility_confirmed' => $eligibilityConfirmed,
                'is_integral_to_taxable_supply' => $isIntegralToTaxable,
                'integral_disclosure_reason' => $integralReason,
                'net_amount' => $vatCalc['net_amount'],
                'vat_amount' => $vatCalc['vat_amount'],
                'gross_amount' => $vatCalc['gross_amount'],
            ];
        }

        if ($integralDisclosureCount > 0 && $taxableLineCount === 0) {
            throw new DomainException(
                'A statutory tax invoice must include at least one taxable supply; exempt or out-of-scope supplies cannot be issued standalone (Circular SEC/2026/E/03).'
            );
        }

        return [
            'lines' => $calculatedLines,
            'totals' => [
                'subtotal_before_discount' => $subtotalBeforeDiscount,
                'discount_total' => $discountTotal,
                'net_total' => $netTotal,
                'taxable_amount' => $taxableAmount,
                'zero_rated_amount' => $zeroRatedAmount,
                'exempt_amount' => $exemptAmount,
                'out_of_scope_amount' => $outOfScopeAmount,
                'vat_total' => $vatTotal,
                'grand_total' => $grandTotal,
            ],
        ];
    }

    private function persistItems(TaxInvoice $invoice, array $lines): void
    {
        foreach ($lines as $line) {
            TaxInvoiceItem::create(array_merge($line, [
                'business_id' => $invoice->business_id,
                'tax_invoice_id' => $invoice->id,
            ]));
        }
    }

    private function resolveCustomerSnapshot(Business $business, array $data, bool $isCreating, ?int $existingCustomerId = null): array
    {
        $customerId = !empty($data['customer_id']) ? (int) $data['customer_id'] : null;
        $customer = null;

        if ($customerId !== null) {
            $customer = Customer::withoutGlobalScopes()
                ->where('business_id', $business->id)
                ->where('id', $customerId)
                ->first();

            if (!$customer) {
                throw new DomainException('Selected customer does not belong to this business.');
            }

            if (!$customer->is_active && ($isCreating || $customerId !== $existingCustomerId)) {
                throw new DomainException('Inactive customers cannot be newly assigned to a tax invoice.');
            }
        }

        $name = $this->nullableTrim($data['customer_name'] ?? ($customer?->name ?? null));
        if ($name === null) {
            throw new InvalidArgumentException('Customer name is required.');
        }

        $tin = $this->nullableTrim($data['customer_tin'] ?? ($customer?->tin ?? null));
        if ($tin !== null && !preg_match((string) config('vat.tin_regex', '/^\d{9}$/'), $tin)) {
            throw new InvalidArgumentException('Customer TIN must be a valid 9-digit number.');
        }

        $vatNumber = $this->nullableTrim($data['customer_vat_number'] ?? ($customer?->vat_number ?? null));
        if ($vatNumber !== null && !preg_match((string) config('vat.vat_number_regex', '/^[A-Za-z0-9\-]{6,30}$/'), $vatNumber)) {
            throw new InvalidArgumentException('Customer VAT registration number format is invalid.');
        }

        $billingAddress = $this->nullableTrim($data['customer_billing_address'] ?? null);
        if ($billingAddress === null && $customer) {
            $billingAddress = $this->formatCustomerAddress($customer, 'billing');
        }

        $shippingAddress = $this->nullableTrim($data['customer_shipping_address'] ?? null);
        if ($shippingAddress === null && $customer && $customer->has_shipping_address) {
            $shippingAddress = $this->formatCustomerAddress($customer, 'shipping');
        }

        $customerType = $data['customer_type'] ?? ($customer?->customer_type ?? Customer::TYPE_BUSINESS);
        if (!in_array($customerType, [Customer::TYPE_INDIVIDUAL, Customer::TYPE_BUSINESS], true)) {
            $customerType = Customer::TYPE_BUSINESS;
        }

        $isVatRegistered = array_key_exists('customer_is_vat_registered', $data)
            ? (bool) $data['customer_is_vat_registered']
            : (bool) ($customer?->is_vat_registered ?? false);
        $contactPerson = $this->nullableTrim($data['customer_contact_person'] ?? ($customer?->contact_person ?? null));
        $phone = $this->nullableTrim($data['customer_phone'] ?? ($customer?->phone ?? null));
        $email = $this->nullableTrim($data['customer_email'] ?? ($customer?->email ?? null));
        $customerCode = $this->nullableTrim($data['customer_code'] ?? ($customer?->customer_code ?? null));

        // Automatically save manual customer into the business's customer directory
        if ($customer === null) {
            if ($tin !== null) {
                $customer = Customer::withoutGlobalScopes()
                    ->where('business_id', $business->id)
                    ->where('tin', $tin)
                    ->first();
            }

            if ($customer === null) {
                $nextCodeNum = Customer::withoutGlobalScopes()->where('business_id', $business->id)->count() + 1;
                if ($customerCode === null) {
                    do {
                        $candidateCode = 'CUST-' . str_pad((string) $nextCodeNum, 4, '0', STR_PAD_LEFT);
                        $exists = Customer::withoutGlobalScopes()
                            ->where('business_id', $business->id)
                            ->where('customer_code', $candidateCode)
                            ->exists();
                        $nextCodeNum++;
                    } while ($exists);
                    $customerCode = $candidateCode;
                }

                $customer = Customer::create([
                    'business_id' => $business->id,
                    'customer_type' => $customerType,
                    'customer_code' => $customerCode,
                    'name' => $name,
                    'contact_person' => $contactPerson,
                    'tin' => $tin,
                    'is_vat_registered' => $isVatRegistered,
                    'vat_number' => $isVatRegistered ? $vatNumber : null,
                    'phone' => $phone,
                    'email' => $email,
                    'billing_address_line1' => $billingAddress,
                    'country' => 'LK',
                    'is_active' => true,
                    'created_by_user_id' => auth()->id(),
                    'updated_by_user_id' => auth()->id(),
                ]);

                AuditLog::log('customer_created', $customer, null, $customer->only([
                    'customer_code', 'customer_type', 'name', 'tin', 'is_vat_registered', 'vat_number', 'is_active',
                ]));
            }
        }

        return [
            'customer_id' => $customer->id,
            'customer_type' => $customerType,
            'customer_name' => $name,
            'customer_code' => $customerCode ?? $customer->customer_code,
            'customer_tin' => $tin,
            'customer_is_vat_registered' => $isVatRegistered,
            'customer_vat_number' => $vatNumber,
            'customer_contact_person' => $contactPerson,
            'customer_phone' => $phone,
            'customer_email' => $email,
            'customer_billing_address' => $billingAddress,
            'customer_shipping_address' => $shippingAddress,
        ];
    }

    private function buildSupplierSnapshot(Business $business): array
    {
        $addressParts = array_filter([
            $business->address_line1,
            $business->address_line2,
            $business->city,
            $business->district,
            $business->postal_code,
        ], fn ($part) => trim((string) $part) !== '');

        return [
            'supplier_name' => $business->name,
            'supplier_legal_name' => $business->legal_name ?: $business->name,
            'supplier_registration_number' => $business->registration_number,
            'supplier_tin' => $this->nullableTrim($business->tin),
            'supplier_vat_number' => $this->nullableTrim($business->vat_number),
            'supplier_address' => implode(', ', $addressParts) ?: null,
            'supplier_phone' => $business->phone,
            'supplier_email' => $business->email,
        ];
    }

    private function buildBankSnapshot(Business $business, array $data): array
    {
        $settings = $business->settings;
        $showBank = array_key_exists('show_bank_details', $data)
            ? (bool) $data['show_bank_details']
            : (bool) ($settings?->show_bank_details ?? false);

        if (!$showBank || !$settings) {
            return [
                'show_bank_details' => false,
                'bank_details_snapshot' => null,
            ];
        }

        return [
            'show_bank_details' => true,
            'bank_details_snapshot' => [
                'bank_name' => $settings->bank_name,
                'bank_branch' => $settings->bank_branch,
                'bank_account_name' => $settings->bank_account_name,
                'bank_account_number' => $settings->bank_account_number,
                'bank_swift_code' => $settings->bank_swift_code,
            ],
        ];
    }

    private function formatCustomerAddress(Customer $customer, string $type): ?string
    {
        if ($type === 'shipping') {
            $parts = array_filter([
                $customer->shipping_address_line1,
                $customer->shipping_address_line2,
                $customer->shipping_city,
                $customer->shipping_district,
                $customer->shipping_country,
            ], fn ($p) => trim((string) $p) !== '');
        } else {
            $parts = array_filter([
                $customer->billing_address_line1,
                $customer->billing_address_line2,
                $customer->city,
                $customer->district,
                $customer->country,
            ], fn ($p) => trim((string) $p) !== '');
        }

        return !empty($parts) ? implode(', ', $parts) : null;
    }

    private function normalizePricingMode(string $mode): string
    {
        if (!in_array($mode, [TaxInvoice::PRICING_EXCLUSIVE, TaxInvoice::PRICING_INCLUSIVE], true)) {
            throw new InvalidArgumentException("Invalid pricing mode [{$mode}].");
        }

        return $mode;
    }

    private function normalizeLocale(string $locale): string
    {
        return in_array($locale, ['en', 'si', 'ta'], true) ? $locale : 'en';
    }

    private function nullableTrim($value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function recordHistory(
        TaxInvoice $invoice,
        string $event,
        ?string $fromStatus,
        string $toStatus,
        User $actor,
        ?string $notes = null,
        ?array $metadata = null
    ): void {
        TaxInvoiceHistory::create([
            'business_id' => $invoice->business_id,
            'tax_invoice_id' => $invoice->id,
            'event' => $event,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'performed_by_user_id' => $actor->id,
            'notes' => $notes,
            'metadata' => $metadata,
            'created_at' => now(),
        ]);
    }

    private function recordAudit(
        Business $business,
        User $actor,
        string $event,
        TaxInvoice $invoice,
        ?array $oldValues,
        array $newValues
    ): void {
        AuditLog::create([
            'business_id' => $business->id,
            'user_id' => $actor->id,
            'event' => $event,
            'auditable_type' => TaxInvoice::class,
            'auditable_id' => $invoice->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
        ]);
    }
}
