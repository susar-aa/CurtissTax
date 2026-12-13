<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BusinessSetting;
use App\Models\BusinessVatHistory;
use App\Models\Customer;
use App\Models\Product;
use App\Models\TaxInvoice;
use App\Models\TaxInvoiceHistory;
use App\Models\TaxInvoiceNumberLog;
use App\Models\TaxInvoiceSequence;
use App\Models\User;
use App\Models\VatRule;
use App\Services\TaxInvoicePdfService;
use App\Services\TaxInvoiceService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Tests\TestCase;

class TaxInvoiceStage7Test extends TestCase
{
    private function createBusinessOwner(
        string $emailPrefix,
        bool $isVatRegistered = true,
        string $vatEffectiveFrom = '2025-01-01',
        string $tin = '123456789',
        string $vatNumber = '123456789-7000'
    ): array {
        $email = $emailPrefix . '.' . uniqid() . '@example.com';
        $user = User::create([
            'name' => 'Owner ' . $email,
            'email' => $email,
            'password' => Hash::make('Password123!'),
            'status' => 'active',
        ]);

        $business = Business::create([
            'name' => 'Test Trading ' . $user->id,
            'legal_name' => 'Test Trading (Pvt) Ltd ' . $user->id,
            'registration_number' => 'PV00' . $user->id,
            'tin' => $tin,
            'is_vat_registered' => $isVatRegistered,
            'vat_number' => $isVatRegistered ? $vatNumber : null,
            'vat_registered_at' => $isVatRegistered ? $vatEffectiveFrom : null,
            'address_line1' => '100 Galle Road',
            'city' => 'Colombo',
            'district' => 'Colombo',
            'status' => 'active',
            'subscription_status' => 'trial',
            'trial_starts_at' => now(),
            'trial_ends_at' => now()->addDays(14),
            'created_by_user_id' => $user->id,
        ]);

        BusinessSetting::create([
            'business_id' => $business->id,
            'default_app_locale' => 'en',
            'invoice_locale' => 'en',
            'date_format' => 'd/m/Y',
            'timezone' => 'Asia/Colombo',
            'invoice_prefix' => 'INV-',
            'invoice_next_number' => 1,
            'invoice_number_padding' => 4,
            'show_bank_details' => true,
            'bank_name' => 'Commercial Bank',
            'bank_branch' => 'Colombo 03',
            'bank_account_name' => 'Test Trading (Pvt) Ltd',
            'bank_account_number' => '1000200030',
        ]);

        BusinessVatHistory::create([
            'business_id' => $business->id,
            'is_vat_registered' => $isVatRegistered,
            'tin' => $tin,
            'vat_number' => $isVatRegistered ? $vatNumber : null,
            'effective_from' => $vatEffectiveFrom,
            'effective_to' => null,
            'reason' => 'Test setup',
            'changed_by_user_id' => $user->id,
            'created_at' => now(),
        ]);

        BusinessMembership::create([
            'business_id' => $business->id,
            'user_id' => $user->id,
            'role' => 'owner',
            'is_owner' => true,
            'status' => 'active',
        ]);

        return [$user, $business];
    }

    private function createCustomer(Business $business, User $actor, array $overrides = []): Customer
    {
        return Customer::create(array_merge([
            'business_id' => $business->id,
            'customer_type' => Customer::TYPE_BUSINESS,
            'customer_code' => 'CUST-' . uniqid(),
            'name' => 'Acme Lanka (Pvt) Ltd',
            'tin' => '987654321',
            'is_vat_registered' => true,
            'vat_number' => '987654321-7000',
            'billing_address_line1' => '45 York Street',
            'city' => 'Colombo 01',
            'district' => 'Colombo',
            'country' => 'Sri Lanka',
            'is_active' => true,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ], $overrides));
    }

    private function createProduct(Business $business, User $actor, array $overrides = []): Product
    {
        $standardRule = VatRule::where('category', VatRule::CATEGORY_STANDARD)->first();

        return Product::create(array_merge([
            'business_id' => $business->id,
            'item_type' => Product::TYPE_PRODUCT,
            'code' => 'PRD-' . uniqid(),
            'name' => 'Accounting Software License',
            'description' => 'Annual License',
            'unit_of_measure' => 'Unit',
            'selling_price' => '10000.00',
            'vat_category' => VatRule::CATEGORY_STANDARD,
            'vat_supply_type' => $standardRule->supply_type,
            'vat_rule_id' => $standardRule->id,
            'is_active' => true,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ], $overrides));
    }

    public function test_draft_creation_editing_discount_exclusive_and_inclusive_calculations(): void
    {
        [$owner, $business] = $this->createBusinessOwner('inv1@example.com');
        $customer = $this->createCustomer($business, $owner);
        $product = $this->createProduct($business, $owner);

        // VAT-exclusive draft with discount: 2 * 1000.00 - 200.00 = 1800.00 net -> 18% VAT = 324.00 -> gross 2124.00
        $res = $this->actingAs($owner)->post(route('app.tax-invoices.store'), [
            'customer_id' => $customer->id,
            'invoice_date' => '2026-10-15',
            'supply_date' => '2026-10-15',
            'invoice_locale' => 'en',
            'pricing_mode' => 'exclusive',
            'items' => [
                [
                    'product_id' => $product->id,
                    'description' => 'Annual License',
                    'quantity' => '2',
                    'unit_price' => '1000.00',
                    'discount_amount' => '200.00',
                    'vat_category' => 'standard',
                    'vat_supply_type' => 'goods_and_services',
                    'eligibility_confirmed' => '1',
                ],
            ],
        ]);

        $invoice = TaxInvoice::withoutGlobalScopes()->where('business_id', $business->id)->firstOrFail();
        $res->assertRedirect(route('app.tax-invoices.show', $invoice));

        $this->assertEquals('draft', $invoice->status);
        $this->assertNull($invoice->invoice_number);
        $this->assertEquals('2000.00', $invoice->subtotal_before_discount);
        $this->assertEquals('200.00', $invoice->discount_total);
        $this->assertEquals('1800.00', $invoice->net_total);
        $this->assertEquals('324.00', $invoice->vat_total);
        $this->assertEquals('2124.00', $invoice->grand_total);
        $this->assertEquals(0, TaxInvoiceNumberLog::where('business_id', $business->id)->count());

        // Edit draft to VAT-inclusive: gross 1180.00 -> net 1000.00, VAT 180.00 + zero-rated line 500.00
        $editRes = $this->actingAs($owner)->put(route('app.tax-invoices.update', $invoice), [
            'customer_id' => $customer->id,
            'invoice_date' => '2026-10-15',
            'supply_date' => '2026-10-15',
            'invoice_locale' => 'en',
            'pricing_mode' => 'inclusive',
            'items' => [
                [
                    'description' => 'Inclusive Item',
                    'quantity' => '1',
                    'unit_price' => '1180.00',
                    'discount_amount' => '0.00',
                    'vat_category' => 'standard',
                    'vat_supply_type' => 'goods_and_services',
                    'eligibility_confirmed' => '1',
                ],
                [
                    'description' => 'Direct Export Goods',
                    'quantity' => '1',
                    'unit_price' => '500.00',
                    'discount_amount' => '0.00',
                    'vat_category' => 'zero_rated',
                    'vat_supply_type' => 'direct_exports_and_qualifying_services',
                    'eligibility_confirmed' => '1',
                ],
            ],
        ]);

        $editRes->assertRedirect(route('app.tax-invoices.show', $invoice));
        $invoice->refresh();

        $this->assertEquals('1500.00', $invoice->net_total);
        $this->assertEquals('1000.00', $invoice->taxable_amount);
        $this->assertEquals('500.00', $invoice->zero_rated_amount);
        $this->assertEquals('180.00', $invoice->vat_total);
        $this->assertEquals('1680.00', $invoice->grand_total);
    }

    public function test_exempt_out_of_scope_and_financial_services_rejection(): void
    {
        [$owner, $business] = $this->createBusinessOwner('inv2@example.com');
        $customer = $this->createCustomer($business, $owner);
        $service = app(TaxInvoiceService::class);

        // Standalone exempt/out-of-scope without a taxable supply must be rejected (Circular SEC/2026/E/03)
        try {
            $service->createDraft($business, [
                'customer_id' => $customer->id,
                'invoice_date' => '2026-10-15',
                'supply_date' => '2026-10-15',
                'pricing_mode' => 'exclusive',
                'items' => [
                    [
                        'description' => 'Standalone Exempt Item',
                        'quantity' => '1',
                        'unit_price' => '300.00',
                        'vat_category' => VatRule::CATEGORY_EXEMPT,
                        'vat_supply_type' => 'exempt_first_schedule',
                        'eligibility_confirmed' => true,
                        'is_integral_to_taxable_supply' => true,
                        'integral_disclosure_reason' => 'Testing standalone rejection',
                    ],
                ],
            ], $owner);
            $this->fail('Expected DomainException for standalone exempt supply on tax invoice.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('at least one taxable supply', strtolower($e->getMessage()));
        }

        // Non-integral exempt supply alongside taxable supply must also be rejected
        try {
            $service->createDraft($business, [
                'customer_id' => $customer->id,
                'invoice_date' => '2026-10-15',
                'supply_date' => '2026-10-15',
                'pricing_mode' => 'exclusive',
                'items' => [
                    [
                        'description' => 'Taxable Main Supply',
                        'quantity' => '1',
                        'unit_price' => '1000.00',
                        'vat_category' => VatRule::CATEGORY_STANDARD,
                        'vat_supply_type' => 'goods_and_services',
                    ],
                    [
                        'description' => 'Unrelated Exempt Item',
                        'quantity' => '1',
                        'unit_price' => '300.00',
                        'vat_category' => VatRule::CATEGORY_EXEMPT,
                        'vat_supply_type' => 'exempt_first_schedule',
                        'eligibility_confirmed' => true,
                        'is_integral_to_taxable_supply' => false,
                    ],
                ],
            ], $owner);
            $this->fail('Expected DomainException for non-integral exempt supply.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('integral to a taxable supply', strtolower($e->getMessage()));
        }

        // Integral exempt + out-of-scope disclosed alongside a taxable supply succeeds
        $draft = $service->createDraft($business, [
            'customer_id' => $customer->id,
            'invoice_date' => '2026-10-15',
            'supply_date' => '2026-10-15',
            'pricing_mode' => 'exclusive',
            'items' => [
                [
                    'description' => 'Taxable Main Supply',
                    'quantity' => '1',
                    'unit_price' => '1000.00',
                    'vat_category' => VatRule::CATEGORY_STANDARD,
                    'vat_supply_type' => 'goods_and_services',
                ],
                [
                    'description' => 'Integral Exempt Item',
                    'quantity' => '1',
                    'unit_price' => '300.00',
                    'vat_category' => VatRule::CATEGORY_EXEMPT,
                    'vat_supply_type' => 'exempt_first_schedule',
                    'eligibility_confirmed' => true,
                    'is_integral_to_taxable_supply' => true,
                    'integral_disclosure_reason' => 'Integral packaging under SEC/2026/E/03',
                ],
                [
                    'description' => 'Integral Out of Scope Disbursement',
                    'quantity' => '1',
                    'unit_price' => '200.00',
                    'vat_category' => VatRule::CATEGORY_OUT_OF_SCOPE,
                    'vat_supply_type' => 'non_vat_scope',
                    'eligibility_confirmed' => true,
                    'is_integral_to_taxable_supply' => true,
                    'integral_disclosure_reason' => 'Directly related disbursement under SEC/2026/E/03',
                ],
            ],
        ], $owner);

        // Missing integral disclosure reason must be rejected
        try {
            $service->createDraft($business, [
                'customer_id' => $customer->id,
                'invoice_date' => '2026-10-15',
                'supply_date' => '2026-10-15',
                'pricing_mode' => 'exclusive',
                'items' => [
                    [
                        'description' => 'Taxable Main Supply',
                        'quantity' => '1',
                        'unit_price' => '1000.00',
                        'vat_category' => VatRule::CATEGORY_STANDARD,
                        'vat_supply_type' => 'goods_and_services',
                    ],
                    [
                        'description' => 'Integral Without Reason',
                        'quantity' => '1',
                        'unit_price' => '100.00',
                        'vat_category' => VatRule::CATEGORY_EXEMPT,
                        'vat_supply_type' => 'exempt_first_schedule',
                        'eligibility_confirmed' => true,
                        'is_integral_to_taxable_supply' => true,
                        'integral_disclosure_reason' => '',
                    ],
                ],
            ], $owner);
            $this->fail('Expected DomainException when integral disclosure reason is missing.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('meaningful disclosure reason', strtolower($e->getMessage()));
        }

        $this->assertEquals('1000.00', $draft->taxable_amount);
        $this->assertEquals('300.00', $draft->exempt_amount);
        $this->assertEquals('200.00', $draft->out_of_scope_amount);
        $this->assertEquals('180.00', $draft->vat_total);
        $this->assertEquals('1680.00', $draft->grand_total);

        // Financial-services VAT must be rejected
        $this->expectException(DomainException::class);
        $service->calculateLines($business, '2026-10-15', 'exclusive', [
            [
                'description' => 'Bank Fee',
                'quantity' => '1',
                'unit_price' => '1000.00',
                'vat_category' => VatRule::CATEGORY_FINANCIAL_SERVICES,
            ],
        ]);
    }

    public function test_blocks_issuance_when_business_vat_status_is_unknown_or_unregistered(): void
    {
        [$owner, $business] = $this->createBusinessOwner('inv3@example.com', true, '2026-06-01');
        $customer = $this->createCustomer($business, $owner);
        $service = app(TaxInvoiceService::class);

        // Unknown historical status before 2026-06-01 blocks standard VAT calculation
        try {
            $service->calculateLines($business, '2025-12-01', 'exclusive', [
                [
                    'description' => 'Old supply',
                    'quantity' => '1',
                    'unit_price' => '100.00',
                    'vat_category' => VatRule::CATEGORY_STANDARD,
                    'vat_supply_type' => 'goods_and_services',
                ],
            ]);
            $this->fail('Expected DomainException for unknown VAT status.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('unknown', strtolower($e->getMessage()));
        }

        // Unregistered business cannot issue a statutory tax invoice
        [$owner2, $unregBiz] = $this->createBusinessOwner('unreg@example.com', false, '2026-01-01');
        $this->expectException(DomainException::class);
        $service->assertBusinessCanIssueTaxInvoice($unregBiz, '2026-10-15');
    }

    public function test_failed_issuance_rolls_back_and_enforces_buyer_statutory_details(): void
    {
        [$owner, $business] = $this->createBusinessOwner('inv4@example.com');
        $service = app(TaxInvoiceService::class);

        // VAT-registered buyer missing VAT number & billing address
        $draft = $service->createDraft($business, [
            'customer_name' => 'Incomplete VAT Buyer',
            'customer_is_vat_registered' => true,
            'customer_tin' => '987654321',
            'customer_vat_number' => null,
            'customer_billing_address' => null,
            'invoice_date' => '2026-10-15',
            'supply_date' => '2026-10-15',
            'pricing_mode' => 'exclusive',
            'items' => [
                [
                    'description' => 'Consulting',
                    'quantity' => '1',
                    'unit_price' => '1000.00',
                    'vat_category' => VatRule::CATEGORY_STANDARD,
                    'vat_supply_type' => 'goods_and_services',
                ],
            ],
        ], $owner);

        try {
            $service->issue($draft, $business, $owner);
            $this->fail('Expected DomainException for incomplete buyer statutory details.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('billing address', strtolower($e->getMessage()));
        }

        $draft->refresh();
        $this->assertEquals('draft', $draft->status);
        $this->assertNull($draft->invoice_number);
        $this->assertEquals(0, TaxInvoiceNumberLog::where('business_id', $business->id)->count());

        // Separate purchaser VAT number is NOT mandatory when 9-digit TIN + billing address are provided
        $validBuyerDraft = $service->createDraft($business, [
            'customer_name' => 'TIN Only VAT Buyer',
            'customer_is_vat_registered' => true,
            'customer_tin' => '987654321',
            'customer_vat_number' => null,
            'customer_billing_address' => '12 Union Place, Colombo 02',
            'invoice_date' => '2026-10-15',
            'supply_date' => '2026-10-15',
            'pricing_mode' => 'exclusive',
            'items' => [
                [
                    'description' => 'Consulting',
                    'quantity' => '1',
                    'unit_price' => '1000.00',
                    'vat_category' => VatRule::CATEGORY_STANDARD,
                    'vat_supply_type' => 'goods_and_services',
                ],
            ],
        ], $owner);

        $issued = $service->issue($validBuyerDraft, $business, $owner);
        $this->assertEquals('issued', $issued->status);
        $this->assertNotNull($issued->invoice_number);
    }

    public function test_issuance_allocates_statutory_number_locks_immutability_and_preserves_snapshots(): void
    {
        [$owner, $business] = $this->createBusinessOwner('inv5@example.com');
        $customer = $this->createCustomer($business, $owner, ['name' => 'Original Buyer Name']);
        $service = app(TaxInvoiceService::class);

        $draft = $service->createDraft($business, [
            'customer_id' => $customer->id,
            'invoice_date' => '2026-10-15',
            'supply_date' => '2026-10-15',
            'pricing_mode' => 'exclusive',
            'items' => [
                [
                    'description' => 'Service Item',
                    'quantity' => '1',
                    'unit_price' => '1000.00',
                    'vat_category' => VatRule::CATEGORY_STANDARD,
                    'vat_supply_type' => 'goods_and_services',
                ],
            ],
        ], $owner);

        $issueRes = $this->actingAs($owner)->post(route('app.tax-invoices.issue', $draft));
        $issueRes->assertRedirect(route('app.tax-invoices.show', $draft));

        $draft->refresh();
        $this->assertEquals('issued', $draft->status);
        $expectedPrefix = now()->format('y') . strtoupper(now()->format('M')) . '_MAIN_';
        $this->assertStringStartsWith($expectedPrefix, $draft->invoice_number);
        $this->assertNotNull($draft->tax_invoice_number_log_id);
        $this->assertNotNull($draft->issued_at);

        // Snapshot remains unchanged even after customer record is edited
        $customer->update(['name' => 'Renamed Buyer Name']);
        $draft->refresh();
        $this->assertEquals('Original Buyer Name', $draft->customer_name);

        // Issued invoice cannot be edited via HTTP PUT
        $editRes = $this->actingAs($owner)->put(route('app.tax-invoices.update', $draft), [
            'customer_name' => 'Tampered',
            'invoice_date' => '2026-10-15',
            'supply_date' => '2026-10-15',
            'invoice_locale' => 'en',
            'pricing_mode' => 'exclusive',
            'items' => [
                [
                    'description' => 'Tampered',
                    'quantity' => '1',
                    'unit_price' => '1.00',
                    'vat_category' => 'standard',
                ],
            ],
        ]);
        $editRes->assertSessionHasErrors('invoice');

        // Issued invoice cannot be updated or deleted at model level
        try {
            $draft->update(['notes' => 'Hacked']);
            $this->fail('Expected LogicException when updating issued invoice.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', strtolower($e->getMessage()));
        }

        try {
            $draft->delete();
            $this->fail('Expected LogicException when deleting issued invoice.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('cannot be deleted', strtolower($e->getMessage()));
        }

        $this->assertTrue(AuditLog::where('business_id', $business->id)->where('event', 'tax_invoice_issued')->exists());
    }

    public function test_tenant_isolation_permissions_search_filters_and_pagination(): void
    {
        [$ownerA, $bizA] = $this->createBusinessOwner('a@example.com');
        [$ownerB, $bizB] = $this->createBusinessOwner('b@example.com');

        $custA = $this->createCustomer($bizA, $ownerA, ['name' => 'Alpha Corp']);
        $custB = $this->createCustomer($bizB, $ownerB, ['name' => 'Beta Corp']);
        $prodB = $this->createProduct($bizB, $ownerB);

        $service = app(TaxInvoiceService::class);
        $invA = $service->createDraft($bizA, [
            'customer_id' => $custA->id,
            'invoice_date' => '2026-10-15',
            'supply_date' => '2026-10-15',
            'pricing_mode' => 'exclusive',
            'items' => [
                [
                    'description' => 'Alpha Line',
                    'quantity' => '1',
                    'unit_price' => '500.00',
                    'vat_category' => VatRule::CATEGORY_STANDARD,
                    'vat_supply_type' => 'goods_and_services',
                ],
            ],
        ], $ownerA);

        // Business B cannot view, edit, issue, or download PDF of Business A's invoice (IDOR -> 404)
        $this->actingAs($ownerB)->get(route('app.tax-invoices.show', $invA))->assertStatus(404);
        $this->actingAs($ownerB)->get(route('app.tax-invoices.edit', $invA))->assertStatus(404);
        $this->actingAs($ownerB)->post(route('app.tax-invoices.issue', $invA))->assertStatus(404);
        $this->actingAs($ownerB)->get(route('app.tax-invoices.pdf', $invA))->assertStatus(404);

        // Business A cannot attach Business B's customer or product
        $this->actingAs($ownerA)->post(route('app.tax-invoices.store'), [
            'customer_id' => $custB->id,
            'invoice_date' => '2026-10-15',
            'supply_date' => '2026-10-15',
            'invoice_locale' => 'en',
            'pricing_mode' => 'exclusive',
            'items' => [
                [
                    'product_id' => $prodB->id,
                    'description' => 'Cross-tenant item',
                    'quantity' => '1',
                    'unit_price' => '100.00',
                    'vat_category' => 'standard',
                ],
            ],
        ])->assertSessionHasErrors('invoice');

        // Viewer without invoices.manage gets 403 on create/store/issue
        $viewer = User::create([
            'name' => 'Viewer',
            'email' => 'viewer.' . uniqid() . '@example.com',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
        ]);
        BusinessMembership::create([
            'business_id' => $bizA->id,
            'user_id' => $viewer->id,
            'role' => 'staff',
            'is_owner' => false,
            'status' => 'active',
            'permissions' => ['invoices.view'],
        ]);

        $this->actingAs($viewer)->get(route('app.tax-invoices.index'))->assertOk();
        $this->actingAs($viewer)->get(route('app.tax-invoices.create'))->assertStatus(403);
        $this->actingAs($viewer)->post(route('app.tax-invoices.issue', $invA))->assertStatus(403);

        // Search & filters
        $this->actingAs($ownerA)->get(route('app.tax-invoices.index', ['search' => 'Alpha', 'status' => 'draft']))
            ->assertOk()
            ->assertSee('Alpha Corp');
    }

    public function test_pdf_generation_in_english_sinhala_and_tamil_embeds_unicode_fonts(): void
    {
        [$owner, $business] = $this->createBusinessOwner('pdf@example.com');
        $customer = $this->createCustomer($business, $owner, [
            'name' => 'ලංකා වෙළඳ ආයතනය / இலங்கை வர்த்தக நிறுவனம்',
        ]);

        $service = app(TaxInvoiceService::class);
        $pdfService = app(TaxInvoicePdfService::class);

        foreach (['en' => 'Consulting Services', 'si' => 'උපදේශන සේවා', 'ta' => 'ஆலோசனை சேவைகள்'] as $locale => $desc) {
            $invoice = $service->createDraft($business, [
                'customer_id' => $customer->id,
                'invoice_date' => '2026-10-15',
                'supply_date' => '2026-10-15',
                'invoice_locale' => $locale,
                'pricing_mode' => 'exclusive',
                'items' => [
                    [
                        'description' => $desc,
                        'quantity' => '1',
                        'unit_price' => '2500.00',
                        'vat_category' => VatRule::CATEGORY_STANDARD,
                        'vat_supply_type' => 'goods_and_services',
                    ],
                ],
            ], $owner);

            $issued = $service->issue($invoice, $business, $owner);
            $binary = $pdfService->renderPdfBinary($issued, $business);

            $this->assertStringStartsWith('%PDF-', $binary);
            $this->assertGreaterThan(5000, strlen($binary), "Generated PDF for locale [{$locale}] is unexpectedly small.");

            if ($locale === 'si') {
                $this->assertStringContainsString('AbhayaLibre', $binary);
            } elseif ($locale === 'ta') {
                $this->assertStringContainsString('HindMadurai', $binary);
            }

            // Verify HTTP endpoint serves PDF cleanly
            $response = $this->actingAs($owner)->get(route('app.tax-invoices.pdf', $issued));
            $response->assertOk();
            $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
        }
    }

    public function test_stage7_1_database_composite_foreign_keys_and_query_builder_immutability(): void
    {
        [$ownerA, $bizA] = $this->createBusinessOwner('fk_a');
        [$ownerB, $bizB] = $this->createBusinessOwner('fk_b');

        $custA = $this->createCustomer($bizA, $ownerA);
        $custB = $this->createCustomer($bizB, $ownerB);
        $prodB = $this->createProduct($bizB, $ownerB);
        $branchB = Branch::create([
            'business_id' => $bizB->id,
            'code' => 'BRB',
            'name' => 'Branch B',
            'is_main' => true,
            'is_active' => true,
        ]);

        // Cross-business customer_id rejected by DB composite FK tax_invoices_biz_customer_fk
        try {
            DB::table('tax_invoices')->insert([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'business_id' => $bizA->id,
                'customer_id' => $custB->id,
                'status' => 'draft',
                'invoice_date' => '2026-10-15',
                'supply_date' => '2026-10-15',
                'supplier_name' => 'Test',
                'customer_name' => 'Cross',
            ]);
            $this->fail('Expected QueryException for cross-business customer_id.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('tax_invoices_biz_customer_fk', $e->getMessage());
        }

        // Cross-business branch_id rejected by DB composite FK tax_invoices_biz_branch_fk
        try {
            DB::table('tax_invoices')->insert([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'business_id' => $bizA->id,
                'branch_id' => $branchB->id,
                'customer_id' => $custA->id,
                'status' => 'draft',
                'invoice_date' => '2026-10-15',
                'supply_date' => '2026-10-15',
                'supplier_name' => 'Test',
                'customer_name' => 'Cross',
            ]);
            $this->fail('Expected QueryException for cross-business branch_id.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('tax_invoices_biz_branch_fk', $e->getMessage());
        }

        // Backdated invoice_date (2026-01-15) must allocate serial number using ACTUAL issue date (now)
        $service = app(TaxInvoiceService::class);
        $draft = $service->createDraft($bizA, [
            'customer_id' => $custA->id,
            'invoice_date' => '2026-01-15',
            'supply_date' => '2026-01-10',
            'pricing_mode' => 'exclusive',
            'items' => [
                [
                    'description' => 'Backdated Draft',
                    'quantity' => '1',
                    'unit_price' => '1000.00',
                    'vat_category' => VatRule::CATEGORY_STANDARD,
                    'vat_supply_type' => 'goods_and_services',
                ],
            ],
        ], $ownerA);

        // Cross-business product_id on tax_invoice_items rejected by DB composite FK
        $stdRule = VatRule::where('category', VatRule::CATEGORY_STANDARD)->firstOrFail();
        try {
            DB::table('tax_invoice_items')->insert([
                'business_id' => $bizA->id,
                'tax_invoice_id' => $draft->id,
                'line_number' => 99,
                'product_id' => $prodB->id,
                'description' => 'Cross product',
                'quantity' => 1,
                'unit_price' => 100,
                'vat_rule_id' => $stdRule->id,
                'vat_rule_code' => $stdRule->code,
                'vat_category' => 'standard',
                'vat_supply_type' => 'goods_and_services',
                'vat_rate' => 18.00,
                'vat_legal_reference' => $stdRule->legal_reference,
                'net_amount' => 100,
                'vat_amount' => 18,
                'gross_amount' => 118,
            ]);
            $this->fail('Expected QueryException for cross-business product_id.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('tax_invoice_items_biz_prod_fk', $e->getMessage());
        }

        $issued = $service->issue($draft, $bizA, $ownerA);
        $expectedActualIssuePrefix = now()->format('y') . strtoupper(now()->format('M')) . '_MAIN_';
        $this->assertStringStartsWith($expectedActualIssuePrefix, $issued->invoice_number);

        // DB triggers block raw query-builder updates/deletes on issued invoice, items, and history
        try {
            DB::table('tax_invoices')->where('id', $issued->id)->update(['notes' => 'DB Tamper']);
            $this->fail('Expected QueryException on raw update of issued invoice.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('immutable', strtolower($e->getMessage()));
        }

        try {
            DB::table('tax_invoices')->where('id', $issued->id)->delete();
            $this->fail('Expected QueryException on raw delete of issued invoice.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('cannot be deleted', strtolower($e->getMessage()));
        }

        try {
            DB::table('tax_invoice_items')->where('tax_invoice_id', $issued->id)->update(['unit_price' => 1.00]);
            $this->fail('Expected QueryException on raw update of issued invoice item.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('issued tax invoice', strtolower($e->getMessage()));
        }

        try {
            DB::table('tax_invoice_histories')->where('tax_invoice_id', $issued->id)->update(['event' => 'tampered']);
            $this->fail('Expected QueryException on raw update of invoice history.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('immutable', strtolower($e->getMessage()));
        }
    }

    public function test_stage7_2_preflight_triggers_history_protection_and_midnight_timezone_issuance(): void
    {
        // 1. Preflight command & all 7 triggers exist
        $this->artisan('curtiss:preflight-tax-invoices')->assertExitCode(0);

        $triggers = collect(DB::select('SHOW TRIGGERS'))->pluck('Trigger')->all();
        foreach ([
            'tax_invoices_no_update_issued',
            'tax_invoices_no_delete_issued',
            'tax_invoice_items_no_insert_issued',
            'tax_invoice_items_no_update_issued',
            'tax_invoice_items_no_delete_issued',
            'tax_invoice_histories_no_update',
            'tax_invoice_histories_no_delete_issued',
        ] as $requiredTrigger) {
            $this->assertContains($requiredTrigger, $triggers);
        }

        [$ownerA, $bizA] = $this->createBusinessOwner('s72_a');
        [$ownerB, $bizB] = $this->createBusinessOwner('s72_b');
        $custA = $this->createCustomer($bizA, $ownerA);
        $custB = $this->createCustomer($bizB, $ownerB);
        $service = app(TaxInvoiceService::class);

        // 2. Midnight UTC vs Asia/Colombo (19:00 UTC on Oct 31 = 00:30 Nov 1 in Asia/Colombo)
        Carbon::setTestNow(Carbon::parse('2026-10-31 19:00:00', 'UTC'));
        try {
            $midnightDraft = $service->createDraft($bizA, [
                'customer_id' => $custA->id,
                'invoice_date' => '2026-10-31',
                'supply_date' => '2026-10-31',
                'pricing_mode' => 'exclusive',
                'items' => [
                    [
                        'description' => 'Midnight TZ Supply',
                        'quantity' => '1',
                        'unit_price' => '1000.00',
                        'vat_category' => VatRule::CATEGORY_STANDARD,
                        'vat_supply_type' => 'goods_and_services',
                    ],
                ],
            ], $ownerA);

            $issuedMidnight = $service->issue($midnightDraft, $bizA, $ownerA);
            $this->assertStringStartsWith('26NOV_MAIN_', $issuedMidnight->invoice_number);
            $this->assertEquals(
                $issuedMidnight->issued_at->copy()->setTimezone('Asia/Colombo')->format('y')
                . strtoupper($issuedMidnight->issued_at->copy()->setTimezone('Asia/Colombo')->format('M')),
                substr($issuedMidnight->invoice_number, 0, 5)
            );
        } finally {
            Carbon::setTestNow();
        }

        // 3. DB trigger blocks raw insert into issued invoice items & delete of issued history
        $stdRule = VatRule::where('category', VatRule::CATEGORY_STANDARD)->firstOrFail();
        try {
            DB::table('tax_invoice_items')->insert([
                'business_id' => $bizA->id,
                'tax_invoice_id' => $issuedMidnight->id,
                'line_number' => 2,
                'description' => 'Injected item',
                'quantity' => 1,
                'unit_price' => 100,
                'vat_rule_id' => $stdRule->id,
                'vat_rule_code' => $stdRule->code,
                'vat_category' => 'standard',
                'vat_supply_type' => 'goods_and_services',
                'vat_rate' => 18.00,
                'vat_legal_reference' => $stdRule->legal_reference,
                'net_amount' => 100,
                'vat_amount' => 18,
                'gross_amount' => 118,
            ]);
            $this->fail('Expected QueryException on raw insert into issued invoice items.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('issued tax invoice', strtolower($e->getMessage()));
        }

        try {
            DB::table('tax_invoice_histories')->where('tax_invoice_id', $issuedMidnight->id)->delete();
            $this->fail('Expected QueryException on raw delete of issued invoice history.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('issued tax invoice', strtolower($e->getMessage()));
        }

        // 4. Unauthorized history insertion blocked at model level
        try {
            TaxInvoiceHistory::create([
                'business_id' => $bizA->id,
                'tax_invoice_id' => $issuedMidnight->id,
                'event' => 'draft_updated',
                'from_status' => 'issued',
                'to_status' => 'draft',
                'performed_by_user_id' => $ownerA->id,
                'created_at' => now(),
            ]);
            $this->fail('Expected LogicException on unauthorized history insertion for issued invoice.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('unauthorized history', strtolower($e->getMessage()));
        }

        // 5. Cross-business numbering log FK rejected at DB level
        $draftB = $service->createDraft($bizB, [
            'customer_id' => $custB->id,
            'invoice_date' => '2026-10-15',
            'supply_date' => '2026-10-15',
            'pricing_mode' => 'exclusive',
            'items' => [
                [
                    'description' => 'Biz B Supply',
                    'quantity' => '1',
                    'unit_price' => '500.00',
                    'vat_category' => VatRule::CATEGORY_STANDARD,
                    'vat_supply_type' => 'goods_and_services',
                ],
            ],
        ], $ownerB);

        try {
            DB::table('tax_invoices')->insert([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'business_id' => $bizB->id,
                'customer_id' => $custB->id,
                'tax_invoice_number_log_id' => $issuedMidnight->tax_invoice_number_log_id,
                'status' => 'draft',
                'invoice_date' => '2026-10-15',
                'supply_date' => '2026-10-15',
                'supplier_name' => 'Biz B',
                'customer_name' => 'Cust B',
            ]);
            $this->fail('Expected QueryException for cross-business tax_invoice_number_log_id.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('tax_invoices_biz_numlog_fk', $e->getMessage());
        }

        // 6. Sequential issuance produces unique, sequential numbers without duplicates
        $issuedB1 = $service->issue($draftB, $bizB, $ownerB);
        $draftB2 = $service->createDraft($bizB, [
            'customer_id' => $custB->id,
            'invoice_date' => '2026-10-15',
            'supply_date' => '2026-10-15',
            'pricing_mode' => 'exclusive',
            'items' => [
                [
                    'description' => 'Biz B Supply 2',
                    'quantity' => '1',
                    'unit_price' => '500.00',
                    'vat_category' => VatRule::CATEGORY_STANDARD,
                    'vat_supply_type' => 'goods_and_services',
                ],
            ],
        ], $ownerB);
        $issuedB2 = $service->issue($draftB2, $bizB, $ownerB);

        $this->assertNotEquals($issuedB1->invoice_number, $issuedB2->invoice_number);
        $this->assertStringEndsWith('_1', $issuedB1->invoice_number);
        $this->assertStringEndsWith('_2', $issuedB2->invoice_number);
    }
}
