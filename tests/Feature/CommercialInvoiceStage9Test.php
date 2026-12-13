<?php

namespace Tests\Feature;

use App\Models\BusinessMembership;
use App\Models\CommercialInvoice;
use App\Models\CommercialInvoiceItem;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Role;
use App\Models\TaxInvoiceNumberLog;
use App\Models\User;
use App\Services\BusinessRegistrationService;
use App\Services\CommercialInvoicePdfService;
use App\Services\CommercialInvoiceService;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Tests\TestCase;

class CommercialInvoiceStage9Test extends TestCase
{
    private function registerBusiness(string $prefix = 'CommInv'): array
    {
        return app(BusinessRegistrationService::class)->register([
            'name' => $prefix . ' Owner',
            'email' => strtolower($prefix) . '.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => $prefix . ' Traders ' . uniqid(),
        ]);
    }

    public function test_decimal_calculations_independent_numbering_and_snapshots(): void
    {
        $reg = $this->registerBusiness('CalcSnap');
        $owner = $reg['user'];
        $biz = $reg['business'];
        $biz->settings->update([
            'invoice_prefix' => 'CM-',
            'invoice_next_number' => 2001,
            'invoice_number_padding' => 4,
            'show_bank_details' => true,
            'bank_name' => 'Sampath Bank',
            'bank_branch' => 'Colombo 03',
            'bank_account_name' => 'CalcSnap Pvt Ltd',
            'bank_account_number' => '1234567890',
        ]);

        $customer = Customer::create([
            'business_id' => $biz->id,
            'customer_type' => 'business',
            'name' => 'Original Buyer Ltd',
            'customer_code' => 'CUST-01',
            'billing_address_line1' => '10 Galle Road, Colombo',
            'is_active' => true,
        ]);

        $product = Product::create([
            'business_id' => $biz->id,
            'type' => 'product',
            'code' => 'PRD-01',
            'name' => 'Consulting Package',
            'unit_of_measure' => 'hrs',
            'selling_price' => 1500.55,
            'vat_category' => 'standard',
            'vat_supply_type' => 'goods_services',
            'is_active' => true,
        ]);

        $taxLogsBefore = TaxInvoiceNumberLog::where('business_id', $biz->id)->count();

        // Create & issue via HTTP
        $this->actingAs($owner)
            ->post(route('app.commercial-invoices.store'), [
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'invoice_date' => '2026-12-12',
                'invoice_locale' => 'en',
                'invoice_discount_amount' => '100.00',
                'show_bank_details' => 1,
                'action' => 'issue',
                'items' => [
                    [
                        'product_id' => $product->id,
                        'description' => $product->name,
                        'quantity' => '3',
                        'unit_price' => '1500.55',
                        'discount_amount' => '50.00',
                    ],
                ],
            ])
            ->assertRedirect();

        $invoice = CommercialInvoice::where('business_id', $biz->id)->latest('id')->firstOrFail();

        // 3 * 1500.55 = 4501.65; - 50.00 line disc = 4451.65; - 100.00 inv disc = 4351.65
        $this->assertSame('issued', $invoice->status);
        $this->assertSame('CM-2001', $invoice->invoice_number);
        $this->assertSame('4501.65', (string) $invoice->subtotal_before_discount);
        $this->assertSame('50.00', (string) $invoice->line_discount_total);
        $this->assertSame('100.00', (string) $invoice->invoice_discount_amount);
        $this->assertSame('150.00', (string) $invoice->discount_total);
        $this->assertSame('4351.65', (string) $invoice->grand_total);
        $this->assertSame('Sampath Bank', $invoice->bank_details_snapshot['bank_name']);

        // Statutory Tax Invoice numbering log must be untouched
        $this->assertSame($taxLogsBefore, TaxInvoiceNumberLog::where('business_id', $biz->id)->count());

        // Edit master records -> issued invoice snapshots must remain unchanged
        $customer->update(['name' => 'Renamed Buyer Ltd', 'billing_address_line1' => '99 New Address']);
        $product->update(['name' => 'Renamed Product', 'selling_price' => 9999.00]);
        $biz->settings->update(['bank_name' => 'Other Bank']);

        $invoice->refresh();
        $item = $invoice->items()->firstOrFail();
        $this->assertSame('Original Buyer Ltd', $invoice->customer_name);
        $this->assertSame('10 Galle Road, Colombo, LK', $invoice->customer_billing_address);
        $this->assertSame('Consulting Package', $item->description);
        $this->assertSame('1500.55', (string) $item->unit_price);
        $this->assertSame('Sampath Bank', $invoice->bank_details_snapshot['bank_name']);
    }

    public function test_sequential_and_collision_safe_numbering_across_multiple_issues(): void
    {
        $reg = $this->registerBusiness('SeqNum');
        $owner = $reg['user'];
        $biz = $reg['business'];
        $biz->settings->update([
            'invoice_prefix' => 'CI-',
            'invoice_next_number' => 10,
            'invoice_number_padding' => 4,
        ]);

        $service = app(CommercialInvoiceService::class);
        $draft1 = $service->createDraft($biz, $owner, [
            'customer_name' => 'Buyer 1',
            'invoice_date' => '2026-12-12',
            'items' => [['description' => 'Service A', 'quantity' => 1, 'unit_price' => 500]],
        ]);
        $draft2 = $service->createDraft($biz, $owner, [
            'customer_name' => 'Buyer 2',
            'invoice_date' => '2026-12-12',
            'items' => [['description' => 'Service B', 'quantity' => 2, 'unit_price' => 250]],
        ]);

        $issued1 = $service->issue($draft1, $biz, $owner);
        $issued2 = $service->issue($draft2, $biz, $owner);

        $this->assertSame('CI-0010', $issued1->invoice_number);
        $this->assertSame('CI-0011', $issued2->invoice_number);
        $this->assertSame(12, $biz->settings->fresh()->invoice_next_number);

        // Unique constraint prevents duplicate invoice numbers within same business
        $this->expectException(QueryException::class);
        DB::table('commercial_invoices')->insert([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'business_id' => $biz->id,
            'status' => 'issued',
            'invoice_number' => 'CI-0010',
            'invoice_locale' => 'en',
            'currency' => 'LKR',
            'invoice_date' => '2026-12-12',
            'seller_name' => $biz->name,
            'customer_type' => 'business',
            'customer_name' => 'Dup',
            'grand_total' => 100,
        ]);
    }

    public function test_immutability_cancellation_and_draft_deletion(): void
    {
        $reg = $this->registerBusiness('ImmutCI');
        $owner = $reg['user'];
        $biz = $reg['business'];
        $service = app(CommercialInvoiceService::class);

        $draftToDelete = $service->createDraft($biz, $owner, [
            'customer_name' => 'Temp Draft Buyer',
            'invoice_date' => '2026-12-12',
            'items' => [['description' => 'Temp Item', 'quantity' => 1, 'unit_price' => 100]],
        ]);

        // Draft can be deleted cleanly
        $this->actingAs($owner)
            ->delete(route('app.commercial-invoices.destroy', $draftToDelete))
            ->assertRedirect(route('app.commercial-invoices.index'));
        $this->assertNull(CommercialInvoice::find($draftToDelete->id));

        // Issued invoice cannot be edited, updated, or deleted via HTTP, Eloquent, or direct SQL
        $issued = $service->createDraft($biz, $owner, [
            'customer_name' => 'Issued Buyer',
            'invoice_date' => '2026-12-12',
            'items' => [['description' => 'Issued Item', 'quantity' => 2, 'unit_price' => 1000]],
        ]);
        $issued = $service->issue($issued, $biz, $owner);
        $item = $issued->items()->firstOrFail();

        $this->actingAs($owner)->get(route('app.commercial-invoices.edit', $issued))
            ->assertRedirect(route('app.commercial-invoices.show', $issued));

        try {
            $issued->update(['grand_total' => 1.00]);
            $this->fail('Expected LogicException on issued update.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', strtolower($e->getMessage()));
        }

        try {
            DB::table('commercial_invoices')->where('id', $issued->id)->update(['grand_total' => 1.00]);
            $this->fail('Expected QueryException from BEFORE UPDATE trigger.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('immutable at database level', $e->getMessage());
        }

        try {
            DB::table('commercial_invoices')->where('id', $issued->id)->delete();
            $this->fail('Expected QueryException from BEFORE DELETE trigger.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('cannot be deleted at database level', $e->getMessage());
        }

        try {
            DB::table('commercial_invoice_items')->where('id', $item->id)->update(['unit_price' => 1.00]);
            $this->fail('Expected QueryException from item BEFORE UPDATE trigger.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('non-draft commercial invoice', $e->getMessage());
        }

        // Controlled cancellation works while preserving financial totals
        $this->actingAs($owner)
            ->post(route('app.commercial-invoices.cancel', $issued), [
                'cancellation_reason' => 'Customer cancelled order before dispatch',
            ])
            ->assertRedirect(route('app.commercial-invoices.show', $issued));

        $issued->refresh();
        $this->assertSame('cancelled', $issued->status);
        $this->assertSame('2000.00', (string) $issued->grand_total);

        // Cancelled invoice is also immutable at DB level
        $this->expectException(QueryException::class);
        DB::table('commercial_invoices')->where('id', $issued->id)->update(['status' => 'draft']);
    }

    public function test_permissions_idor_and_multilingual_pdf_without_tax_invoice_labels(): void
    {
        $regA = $this->registerBusiness('TenantA');
        $ownerA = $regA['user'];
        $bizA = $regA['business'];

        $regB = $this->registerBusiness('TenantB');
        $ownerB = $regB['user'];

        $service = app(CommercialInvoiceService::class);
        $invA = $service->createDraft($bizA, $ownerA, [
            'customer_name' => 'Tenant A Buyer',
            'invoice_date' => '2026-12-12',
            'invoice_locale' => 'si',
            'items' => [['description' => 'වාණිජ සේවාව', 'quantity' => 1, 'unit_price' => 2500]],
        ]);
        $invA = $service->issue($invA, $bizA, $ownerA);

        // Tenant B blocked (404) on all endpoints
        $this->actingAs($ownerB)->get(route('app.commercial-invoices.show', $invA))->assertStatus(404);
        $this->actingAs($ownerB)->get(route('app.commercial-invoices.pdf', $invA))->assertStatus(404);
        $this->actingAs($ownerB)->post(route('app.commercial-invoices.cancel', $invA), ['cancellation_reason' => 'IDOR'])->assertStatus(404);

        // Staff without invoices.view / invoices.manage blocked (403)
        $staffRole = Role::where('slug', 'staff')->firstOrFail();
        $staff = User::create([
            'name' => 'Staff NoInv',
            'email' => 'staff.noinv.' . uniqid() . '@example.com',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
        ]);
        BusinessMembership::create([
            'business_id' => $bizA->id,
            'user_id' => $staff->id,
            'role_id' => $staffRole->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $this->actingAs($staff)->get(route('app.commercial-invoices.index'))->assertStatus(200);
        $this->actingAs($staff)->get(route('app.commercial-invoices.create'))->assertStatus(403);
        $this->actingAs($staff)->post(route('app.commercial-invoices.store'), [])->assertStatus(403);
        $this->actingAs($staff)->post(route('app.commercial-invoices.cancel', $invA), ['cancellation_reason' => 'No perm'])->assertStatus(403);

        // PDF generation works and HTML contains COMMERCIAL INVOICE (not TAX INVOICE)
        $pdfResponse = $this->actingAs($ownerA)->get(route('app.commercial-invoices.pdf', $invA));
        $pdfResponse->assertStatus(200);
        $this->assertSame('application/pdf', $pdfResponse->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $pdfResponse->getContent());

        $binary = app(CommercialInvoicePdfService::class)->renderPdfBinary($invA, $bizA);
        $this->assertStringStartsWith('%PDF-', $binary);

        $html = view('commercial-invoices.pdf', [
            'invoice' => $invA,
            'business' => $bizA,
            'dateFormat' => 'Y-m-d',
            'locale' => 'en',
            'fontFamily' => 'dejavusans',
        ])->render();
        $this->assertStringContainsString('COMMERCIAL INVOICE', $html);
        $this->assertStringNotContainsString('TAX INVOICE', $html);
    }
}
