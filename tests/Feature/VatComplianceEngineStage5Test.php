<?php

namespace Tests\Feature;

use App\Models\BusinessVatHistory;
use App\Models\TaxInvoiceNumberLog;
use App\Models\TaxInvoiceSequence;
use App\Models\User;
use App\Models\VatRule;
use App\Services\BusinessRegistrationService;
use App\Services\TaxInvoiceNumberingService;
use App\Services\VatCalculationService;
use App\Services\VatRuleService;
use App\Support\DecimalMath;
use Carbon\Carbon;
use DomainException;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class VatComplianceEngineStage5Test extends TestCase
{
    public function test_standard_zero_exempt_and_out_of_scope_exclusive_and_inclusive_calculations(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'VAT Biz Owner',
            'email' => 'vat.calc.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'VAT Calc Lanka Ltd',
        ]);

        $business = $res['business'];
        $business->update(['is_vat_registered' => true, 'tin' => '100000123', 'vat_number' => '100000123-7000']);
        BusinessVatHistory::create(['business_id' => $business->id, 'is_vat_registered' => true, 'tin' => '100000123', 'vat_number' => '100000123-7000', 'effective_from' => '2020-01-01', 'reason' => 'Test setup']);

        $calc = app(VatCalculationService::class);

        $result = $calc->calculateTransaction([
            ['amount' => '1000.00', 'quantity' => '1', 'category' => VatRule::CATEGORY_STANDARD, 'is_vat_inclusive' => false],
            ['amount' => '1000.00', 'quantity' => '1', 'category' => VatRule::CATEGORY_STANDARD, 'is_vat_inclusive' => true],
            ['amount' => '500.00', 'quantity' => '1', 'category' => VatRule::CATEGORY_ZERO_RATED, 'supply_type' => 'direct_exports_and_qualifying_services', 'is_vat_inclusive' => false],
            ['amount' => '250.00', 'quantity' => '1', 'category' => VatRule::CATEGORY_EXEMPT, 'supply_type' => 'exempt_first_schedule', 'is_vat_inclusive' => false],
            ['amount' => '100.00', 'quantity' => '1', 'category' => VatRule::CATEGORY_OUT_OF_SCOPE, 'is_vat_inclusive' => false],
        ], $business, '2026-10-15');

        $this->assertEquals('18.00', $result['lines'][0]['rate']);
        $this->assertEquals('180.00', $result['lines'][0]['vat_amount']);
        $this->assertEquals('1180.00', $result['lines'][0]['gross_amount']);

        $this->assertEquals('847.46', $result['lines'][1]['net_amount']);
        $this->assertEquals('152.54', $result['lines'][1]['vat_amount']);
        $this->assertEquals('1000.00', $result['lines'][1]['gross_amount']);

        $this->assertEquals('0.00', $result['lines'][2]['vat_amount']);
        $this->assertTrue($result['lines'][2]['requires_evidence']);
        $this->assertEquals('0.00', $result['lines'][3]['vat_amount']);
        $this->assertEquals('0.00', $result['lines'][4]['vat_amount']);

        $this->assertEquals('2697.46', $result['totals']['net_amount']);
        $this->assertEquals('1847.46', $result['totals']['taxable_amount']);
        $this->assertEquals('500.00', $result['totals']['zero_rated_amount']);
        $this->assertEquals('250.00', $result['totals']['exempt_amount']);
        $this->assertEquals('100.00', $result['totals']['out_of_scope_amount']);
        $this->assertEquals('332.54', $result['totals']['vat_amount']);
        $this->assertEquals('3030.00', $result['totals']['gross_amount']);
    }

    public function test_financial_services_vat_is_kept_separate_and_rejected_for_line_item_invoices(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Date Boundary Owner',
            'email' => 'vat.dates.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Boundary Finance Ltd',
        ]);

        $business = $res['business'];
        $business->update(['is_vat_registered' => true]);
        BusinessVatHistory::create(['business_id' => $business->id, 'is_vat_registered' => true, 'effective_from' => '2020-01-01', 'reason' => 'Test setup']);

        $ruleService = app(VatRuleService::class);
        $calc = app(VatCalculationService::class);

        // Historical Standard VAT 15% on 2023-06-15
        $std2023 = $calc->calculateLine(['amount' => '1000.00', 'category' => VatRule::CATEGORY_STANDARD], $business, '2023-06-15');
        $this->assertEquals('15.00', $std2023['rate']);
        $this->assertEquals('150.00', $std2023['vat_amount']);

        // Ordinary Standard VAT on 2026-07-01 remains 18% (NOT 20.5%)
        $stdAfter = $calc->calculateLine(['amount' => '1000.00', 'category' => VatRule::CATEGORY_STANDARD], $business, '2026-07-01');
        $this->assertEquals('18.00', $stdAfter['rate']);
        $this->assertEquals('180.00', $stdAfter['vat_amount']);

        // Financial Services rules resolve separately via VatRuleService (18% on 2026-06-30, 20.5% on 2026-07-01)
        $this->assertEquals('18.00', $ruleService->resolveRule(VatRule::CATEGORY_FINANCIAL_SERVICES, '2026-06-30')->rate);
        $this->assertEquals('20.50', $ruleService->resolveRule(VatRule::CATEGORY_FINANCIAL_SERVICES, '2026-07-01')->rate);

        // Financial-services VAT cannot be calculated as an ordinary invoice-line tax
        $this->expectException(DomainException::class);
        $calc->calculateLine(['amount' => '1000.00', 'category' => VatRule::CATEGORY_FINANCIAL_SERVICES], $business, '2026-07-01');
    }

    public function test_zero_rated_and_exempt_require_explicit_qualifying_classification_and_garment_buying_office_effective_date(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Garment Buying Owner',
            'email' => 'garment.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Apparel Buying Office Ltd',
        ]);

        $business = $res['business'];
        $business->update(['is_vat_registered' => true]);
        BusinessVatHistory::create(['business_id' => $business->id, 'is_vat_registered' => true, 'effective_from' => '2020-01-01', 'reason' => 'Test setup']);

        $calc = app(VatCalculationService::class);
        $ruleService = app(VatRuleService::class);

        // Garment buying office rule effective retroactively from 2025-10-01
        $garmentRule = $ruleService->resolveRule(VatRule::CATEGORY_ZERO_RATED, '2025-10-01', 'garment_buying_office_services');
        $this->assertEquals('SL_ZERO_GARMENT_BUYING_OFFICE_2025', $garmentRule->code);
        $this->assertTrue($garmentRule->requires_evidence);

        // Not effective prior to 2025-10-01
        $caughtPre = false;
        try {
            $ruleService->resolveRule(VatRule::CATEGORY_ZERO_RATED, '2025-09-30', 'garment_buying_office_services');
        } catch (RuntimeException $e) {
            $caughtPre = true;
        }
        $this->assertTrue($caughtPre);

        // Zero-rated without explicit supply_type or eligibility_confirmed must fail
        $this->expectException(InvalidArgumentException::class);
        $calc->calculateLine(['amount' => '1000.00', 'category' => VatRule::CATEGORY_ZERO_RATED], $business, '2026-10-15');
    }

    public function test_decimal_half_up_rounding_precision(): void
    {
        $this->assertEquals('100.13', DecimalMath::roundHalfUp('100.125', 2));
        $this->assertEquals('100.12', DecimalMath::roundHalfUp('100.124', 2));
        $this->assertEquals('0.01', DecimalMath::roundHalfUp('0.005', 2));
        $this->assertEquals('1180.00', DecimalMath::add('1000.00', '180.00', 2));
        $this->assertEquals('847.46', DecimalMath::roundHalfUp(DecimalMath::div('100000', '118', 8), 2));
    }

    public function test_non_vat_registered_business_cannot_charge_vat_or_allocate_tax_invoice_numbers(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Non VAT Owner',
            'email' => 'nonvat.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Non VAT Traders',
        ]);

        $business = $res['business'];
        $calc = app(VatCalculationService::class);

        $this->expectException(DomainException::class);
        $calc->calculateLine(['amount' => '1000.00', 'category' => VatRule::CATEGORY_STANDARD], $business, '2026-10-15');
    }

    public function test_statutory_tax_invoice_numbering_format_validation_and_sequence_integrity(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Numbering Owner',
            'email' => 'num.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Gazette Format Ltd',
        ]);

        $business = $res['business'];
        $owner = $res['user'];
        $business->update(['is_vat_registered' => true]);
        BusinessVatHistory::create(['business_id' => $business->id, 'is_vat_registered' => true, 'effective_from' => '2020-01-01', 'reason' => 'Test setup']);

        $numbering = app(TaxInvoiceNumberingService::class);

        // Gazette 2481/22 page 3 example: 26JUL_BR03_1
        $first = $numbering->allocateNext($business, '2026-07-15', 'BR03', $owner);
        $this->assertEquals('26JUL_BR03_1', $first['serial_number']);

        // Continuous across months by default
        $second = $numbering->allocateNext($business, '2026-08-02', 'BR03', $owner);
        $this->assertEquals('26AUG_BR03_2', $second['serial_number']);

        // Invalid branch code (spaces or >15 chars) rejected
        $caughtInvalidBranch = false;
        try {
            $numbering->validateBranchCode('BR 03');
        } catch (InvalidArgumentException $e) {
            $caughtInvalidBranch = true;
        }
        $this->assertTrue($caughtInvalidBranch);

        // Invalid serial format rejected
        $caughtInvalidSerial = false;
        try {
            $numbering->assertValidFormattedSerial('26JUL BR03 1');
        } catch (InvalidArgumentException $e) {
            $caughtInvalidSerial = true;
        }
        $this->assertTrue($caughtInvalidSerial);

        // Issued number logs are immutable (cannot be deleted)
        $log = TaxInvoiceNumberLog::where('business_id', $business->id)->first();
        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_historical_vat_rules_are_immutable_and_cannot_be_deleted_or_silently_edited(): void
    {
        $rule = VatRule::where('code', 'SL_STD_2024')->firstOrFail();

        $caughtUpdate = false;
        try {
            $rule->update(['rate' => '19.00']);
        } catch (LogicException $e) {
            $caughtUpdate = true;
        }
        $this->assertTrue($caughtUpdate);

        $this->expectException(LogicException::class);
        $rule->delete();
    }

    public function test_business_vat_registration_history_effective_dates_and_deregistration(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'VAT History Owner',
            'email' => 'vathist.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'VAT History Co',
        ]);

        $owner = $res['user'];
        $business = $res['business'];

        // Register for VAT effective 2026-07-01 with non-7000 certificate format
        $this->actingAs($owner)->post('/app/settings', [
            'name' => 'VAT History Co',
            'tin' => '102938475',
            'is_vat_registered' => '1',
            'vat_number' => 'VAT-102938475-A',
            'vat_registered_at' => '2026-07-01',
            'default_app_locale' => 'en',
            'invoice_locale' => 'en',
            'financial_year_start_month' => 4,
            'financial_year_start_day' => 1,
            'date_format' => 'Y-m-d',
            'timezone' => 'Asia/Colombo',
            'invoice_prefix' => 'INV-',
            'invoice_next_number' => 1001,
            'invoice_number_padding' => 4,
        ])->assertRedirect(route('app.settings.index'));

        $business->refresh();
        $this->assertFalse($business->wasVatRegisteredOn('2026-06-30'));
        $this->assertTrue($business->wasVatRegisteredOn('2026-07-01'));

        // Deregister effective 2026-10-01
        $this->actingAs($owner)->post('/app/settings', [
            'name' => 'VAT History Co',
            'tin' => '102938475',
            'is_vat_registered' => '0',
            'vat_number' => '',
            'vat_registered_at' => '2026-10-01',
            'default_app_locale' => 'en',
            'invoice_locale' => 'en',
            'financial_year_start_month' => 4,
            'financial_year_start_day' => 1,
            'date_format' => 'Y-m-d',
            'timezone' => 'Asia/Colombo',
            'invoice_prefix' => 'INV-',
            'invoice_next_number' => 1001,
            'invoice_number_padding' => 4,
        ])->assertRedirect(route('app.settings.index'));

        $business->refresh();
        $this->assertTrue($business->wasVatRegisteredOn('2026-09-15'));
        $this->assertFalse($business->wasVatRegisteredOn('2026-10-01'));

        // Historical VAT calculation on 2026-09-15 succeeds, while 2026-10-01 is blocked
        $calc = app(VatCalculationService::class);
        $this->assertEquals('180.00', $calc->calculateLine(['amount' => '1000.00', 'category' => VatRule::CATEGORY_STANDARD], $business, '2026-09-15')['vat_amount']);

        $this->expectException(DomainException::class);
        $calc->calculateLine(['amount' => '1000.00', 'category' => VatRule::CATEGORY_STANDARD], $business, '2026-10-01');
    }

    public function test_super_admin_vat_rules_management_overlap_prevention_and_permissions(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $regular = $regService->register([
            'name' => 'Regular User',
            'email' => 'regular.vat.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Regular Biz',
        ]);

        $this->actingAs($regular['user'])->get('/admin/vat-rules')->assertStatus(403);

        $superAdmin = User::create([
            'name' => 'Super Admin VAT',
            'email' => 'sa.vat.' . uniqid() . '@curtisstax.test',
            'password' => bcrypt('AdminPass123!'),
            'is_super_admin' => true,
            'status' => 'active',
        ]);

        $this->actingAs($superAdmin)->get('/admin/vat-rules')
            ->assertStatus(200)
            ->assertSee('SL_STD_2024')
            ->assertSee('SL_FIN_2026')
            ->assertSee('SL_ZERO_GARMENT_BUYING_OFFICE_2025');

        // Overlapping active rule for (standard, goods_and_services) fails
        $this->actingAs($superAdmin)->post('/admin/vat-rules', [
            'code' => 'SL_STD_OVERLAP_' . uniqid(),
            'name' => 'Overlapping Standard VAT',
            'category' => 'standard',
            'supply_type' => 'goods_and_services',
            'rate' => '19.00',
            'effective_from' => '2026-01-01',
            'legal_reference' => 'Test Overlap',
            'is_active' => '1',
        ])->assertSessionHasErrors(['effective_from']);
    }

    public function test_stage5_2_garment_buying_office_legal_reference_is_accurate(): void
    {
        $rule = VatRule::where('code', 'SL_ZERO_GARMENT_BUYING_OFFICE_2025')->firstOrFail();
        $this->assertStringNotContainsString('SEC/PN/VAT/2026-03', $rule->legal_reference);
        $this->assertStringContainsString('14 of 2026', $rule->legal_reference);
        $this->assertStringNotContainsString('licensed commercial bank', $rule->qualifying_conditions);
        $this->assertStringContainsString('foreign currency', $rule->qualifying_conditions);
    }

    public function test_stage5_2_disabled_historical_rule_still_resolves_for_past_supply_date(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Hist Lookup Owner',
            'email' => 'histlookup.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Hist Lookup Co',
        ]);

        $business = $res['business'];
        $business->update(['is_vat_registered' => true]);
        BusinessVatHistory::create(['business_id' => $business->id, 'is_vat_registered' => true, 'effective_from' => '2020-01-01', 'reason' => 'Test setup']);

        $admin = User::create([
            'name' => 'SA Toggle',
            'email' => 'sa.toggle.' . uniqid() . '@curtisstax.test',
            'password' => bcrypt('AdminPass123!'),
            'is_super_admin' => true,
            'status' => 'active',
        ]);

        $ruleService = app(VatRuleService::class);
        $calc = app(VatCalculationService::class);

        $std2022 = VatRule::where('code', 'SL_STD_2022')->firstOrFail();
        $ruleService->toggleStatus($std2022, $admin); // disable historical 15% rule

        try {
            // Historical calculation on 2023-06-15 must still resolve 15% (not current 18%)
            $histCalc = $calc->calculateLine(['amount' => '1000.00', 'category' => VatRule::CATEGORY_STANDARD], $business, '2023-06-15');
            $this->assertEquals('15.00', $histCalc['rate']);
            $this->assertEquals('150.00', $histCalc['vat_amount']);
        } finally {
            // Re-enable for clean state
            $ruleService->toggleStatus($std2022->fresh(), $admin);
        }
    }

    public function test_stage5_2_reregistration_and_vat_history_immutability(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Rereg Owner',
            'email' => 'rereg.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Reregistration Co',
        ]);

        $owner = $res['user'];
        $business = $res['business'];

        // 1. Register effective 2026-01-01
        $this->actingAs($owner)->post('/app/settings', [
            'name' => 'Reregistration Co',
            'tin' => '102938475',
            'is_vat_registered' => '1',
            'vat_number' => '102938475-7000',
            'vat_registered_at' => '2026-01-01',
            'default_app_locale' => 'en',
            'invoice_locale' => 'en',
            'financial_year_start_month' => 4,
            'financial_year_start_day' => 1,
            'date_format' => 'Y-m-d',
            'timezone' => 'Asia/Colombo',
            'invoice_prefix' => 'INV-',
            'invoice_next_number' => 1001,
            'invoice_number_padding' => 4,
        ])->assertRedirect(route('app.settings.index'));

        // 2. Deregister effective 2026-05-01
        $this->actingAs($owner)->post('/app/settings', [
            'name' => 'Reregistration Co',
            'tin' => '102938475',
            'is_vat_registered' => '0',
            'vat_number' => '',
            'vat_registered_at' => '2026-05-01',
            'default_app_locale' => 'en',
            'invoice_locale' => 'en',
            'financial_year_start_month' => 4,
            'financial_year_start_day' => 1,
            'date_format' => 'Y-m-d',
            'timezone' => 'Asia/Colombo',
            'invoice_prefix' => 'INV-',
            'invoice_next_number' => 1001,
            'invoice_number_padding' => 4,
        ])->assertRedirect(route('app.settings.index'));

        // 3. Re-register effective 2026-08-01
        $this->actingAs($owner)->post('/app/settings', [
            'name' => 'Reregistration Co',
            'tin' => '102938475',
            'is_vat_registered' => '1',
            'vat_number' => '102938475-7001',
            'vat_registered_at' => '2026-08-01',
            'default_app_locale' => 'en',
            'invoice_locale' => 'en',
            'financial_year_start_month' => 4,
            'financial_year_start_day' => 1,
            'date_format' => 'Y-m-d',
            'timezone' => 'Asia/Colombo',
            'invoice_prefix' => 'INV-',
            'invoice_next_number' => 1001,
            'invoice_number_padding' => 4,
        ])->assertRedirect(route('app.settings.index'));

        $business->refresh();
        $this->assertTrue($business->wasVatRegisteredOn('2026-04-30'));
        $this->assertFalse($business->wasVatRegisteredOn('2026-05-01'));
        $this->assertFalse($business->wasVatRegisteredOn('2026-07-31'));
        $this->assertTrue($business->wasVatRegisteredOn('2026-08-01'));

        // Verify BusinessVatHistory cannot be overwritten or deleted
        $history = BusinessVatHistory::where('business_id', $business->id)->firstOrFail();
        $caughtEdit = false;
        try {
            $history->update(['vat_number' => 'TAMPERED']);
        } catch (LogicException $e) {
            $caughtEdit = true;
        }
        $this->assertTrue($caughtEdit);

        $this->expectException(LogicException::class);
        $history->delete();
    }

    public function test_stage5_2_bcmath_and_pure_php_fallback_produce_identical_results(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Parity Owner',
            'email' => 'parity.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Decimal Parity Co',
        ]);

        $business = $res['business'];
        $business->update(['is_vat_registered' => true]);
        BusinessVatHistory::create(['business_id' => $business->id, 'is_vat_registered' => true, 'effective_from' => '2020-01-01', 'reason' => 'Test setup']);
        $calc = app(VatCalculationService::class);

        $fixtures = [
            ['amount' => '1000.00', 'quantity' => '1', 'category' => VatRule::CATEGORY_STANDARD, 'is_vat_inclusive' => false],
            ['amount' => '1000.00', 'quantity' => '1', 'category' => VatRule::CATEGORY_STANDARD, 'is_vat_inclusive' => true],
            ['amount' => '1234.5678', 'quantity' => '3.333', 'category' => VatRule::CATEGORY_STANDARD, 'is_vat_inclusive' => false],
            ['amount' => '9999999.99', 'quantity' => '2', 'category' => VatRule::CATEGORY_STANDARD, 'is_vat_inclusive' => true],
            ['amount' => '100.125', 'quantity' => '1', 'category' => VatRule::CATEGORY_STANDARD, 'is_vat_inclusive' => false],
        ];

        DecimalMath::setForcePurePhpFallback(false);
        $bcResult = $calc->calculateTransaction($fixtures, $business, '2026-10-15');

        try {
            DecimalMath::setForcePurePhpFallback(true);
            $phpResult = $calc->calculateTransaction($fixtures, $business, '2026-10-15');
        } finally {
            DecimalMath::setForcePurePhpFallback(false);
        }

        $this->assertEquals($bcResult['totals'], $phpResult['totals']);
        $this->assertEquals($bcResult['lines'], $phpResult['lines']);
    }

    public function test_stage5_3_unknown_historical_status_for_existing_vat_and_non_vat_businesses(): void
    {
        // 1. Existing VAT-registered business without known registration date (snapshot on 2026-12-11)
        $snapBiz = \App\Models\Business::create([
            'name' => 'Legacy Snapshot VAT Co',
            'is_vat_registered' => true,
            'vat_registered_at' => null,
            'status' => 'active',
        ]);
        BusinessVatHistory::create([
            'business_id' => $snapBiz->id,
            'is_vat_registered' => true,
            'effective_from' => '2026-12-11',
            'effective_to' => null,
            'reason' => 'Initial status snapshot (historical effective date unknown)',
        ]);

        $this->assertEquals(\App\Models\Business::VAT_STATUS_UNKNOWN, $snapBiz->vatRegistrationStatusOn('2026-12-10'));
        $this->assertEquals(\App\Models\Business::VAT_STATUS_REGISTERED, $snapBiz->vatRegistrationStatusOn('2026-12-11'));

        // Unknown historical status blocks statutory tax-invoice issuance
        $numbering = app(TaxInvoiceNumberingService::class);
        $caughtNum = false;
        try {
            $numbering->allocateNext($snapBiz, '2026-12-10', 'MAIN');
        } catch (DomainException $e) {
            $caughtNum = true;
            $this->assertStringContainsString('unknown', strtolower($e->getMessage()));
        }
        $this->assertTrue($caughtNum);

        // 2. Existing non-registered business with unknown historical status prior to snapshot
        $nonVatSnap = \App\Models\Business::create([
            'name' => 'Legacy Non-VAT Co',
            'is_vat_registered' => false,
            'vat_registered_at' => null,
            'status' => 'active',
        ]);
        BusinessVatHistory::create([
            'business_id' => $nonVatSnap->id,
            'is_vat_registered' => false,
            'effective_from' => '2026-12-11',
            'effective_to' => null,
            'reason' => 'Initial status snapshot (historical effective date unknown)',
        ]);

        $this->assertEquals(\App\Models\Business::VAT_STATUS_UNKNOWN, $nonVatSnap->vatRegistrationStatusOn('2026-12-10'));
        $this->assertEquals(\App\Models\Business::VAT_STATUS_UNREGISTERED, $nonVatSnap->vatRegistrationStatusOn('2026-12-11'));
    }

    public function test_stage5_3_ordinary_registration_thresholds_documentation_matches_act_14_of_2026(): void
    {
        $thresholds = config('vat.ordinary_thresholds');
        $this->assertEquals('2026-07-01', $thresholds['effective_from']);
        $this->assertEquals(9000000, $thresholds['quarterly_lkr']);
        $this->assertEquals(36000000, $thresholds['annual_lkr']);
        $this->assertStringContainsString('14 of 2026', $thresholds['legal_reference']);
        $this->assertStringContainsString('Section 10', $thresholds['legal_reference']);
    }

    public function test_stage5_4_business_created_years_before_snapshot_returns_unknown_before_snapshot_and_verified_dates_preserved(): void
    {
        $migrationDate = date('Y-m-d');
        $dayBeforeSnapshot = Carbon::parse($migrationDate)->subDay()->toDateString();
        $dayAfterSnapshot = Carbon::parse($migrationDate)->addDay()->toDateString();

        // 1. Business created in 2020 without vat_registered_at, snapshot recorded on migration date
        $oldVatBiz = \App\Models\Business::create([
            'name' => 'Old 2020 VAT Co',
            'is_vat_registered' => true,
            'vat_registered_at' => null,
            'status' => 'active',
        ]);
        \Illuminate\Support\Facades\DB::table('businesses')
            ->where('id', $oldVatBiz->id)
            ->update(['created_at' => '2020-01-15 00:00:00']);

        // 2. Business created in 2021 WITH verified vat_registered_at = 2024-03-01
        $verifiedBiz = \App\Models\Business::create([
            'name' => 'Verified 2024 VAT Co',
            'is_vat_registered' => true,
            'vat_registered_at' => '2024-03-01',
            'status' => 'active',
        ]);
        \Illuminate\Support\Facades\DB::table('businesses')
            ->where('id', $verifiedBiz->id)
            ->update(['created_at' => '2021-06-01 00:00:00']);

        // 3. Non-VAT business created in 2019 without vat_registered_at
        $oldNonVatBiz = \App\Models\Business::create([
            'name' => 'Old 2019 Non-VAT Co',
            'is_vat_registered' => false,
            'vat_registered_at' => null,
            'status' => 'active',
        ]);
        \Illuminate\Support\Facades\DB::table('businesses')
            ->where('id', $oldNonVatBiz->id)
            ->update(['created_at' => '2019-05-01 00:00:00']);

        // Run Stage 5.4 migration logic twice to verify idempotency (no duplicate records)
        $migration = require base_path('database/migrations/2026_12_11_000003_stage5_4_final_vat_history_snapshot_date_fix.php');
        $migration->up();
        $migration->up();

        $this->assertEquals(1, BusinessVatHistory::where('business_id', $oldVatBiz->id)->count());
        $this->assertEquals(1, BusinessVatHistory::where('business_id', $verifiedBiz->id)->count());
        $this->assertEquals(1, BusinessVatHistory::where('business_id', $oldNonVatBiz->id)->count());

        // Old VAT business without verified date: snapshot uses migrationDate (NOT 2020-01-15)
        $this->assertEquals(\App\Models\Business::VAT_STATUS_UNKNOWN, $oldVatBiz->vatRegistrationStatusOn('2020-06-01'));
        $this->assertEquals(\App\Models\Business::VAT_STATUS_UNKNOWN, $oldVatBiz->vatRegistrationStatusOn($dayBeforeSnapshot));
        $this->assertEquals(\App\Models\Business::VAT_STATUS_REGISTERED, $oldVatBiz->vatRegistrationStatusOn($migrationDate));
        $this->assertEquals(\App\Models\Business::VAT_STATUS_REGISTERED, $oldVatBiz->vatRegistrationStatusOn($dayAfterSnapshot));

        // Verified VAT business preserves vat_registered_at = 2024-03-01
        $this->assertEquals(\App\Models\Business::VAT_STATUS_UNKNOWN, $verifiedBiz->vatRegistrationStatusOn('2024-02-29'));
        $this->assertEquals(\App\Models\Business::VAT_STATUS_REGISTERED, $verifiedBiz->vatRegistrationStatusOn('2024-03-01'));

        // Old non-VAT business: unknown before snapshot, unregistered on/after snapshot (never inferred)
        $this->assertEquals(\App\Models\Business::VAT_STATUS_UNKNOWN, $oldNonVatBiz->vatRegistrationStatusOn('2019-06-01'));
        $this->assertEquals(\App\Models\Business::VAT_STATUS_UNKNOWN, $oldNonVatBiz->vatRegistrationStatusOn($dayBeforeSnapshot));
        $this->assertEquals(\App\Models\Business::VAT_STATUS_UNREGISTERED, $oldNonVatBiz->vatRegistrationStatusOn($migrationDate));

        // Both VAT calculation and statutory numbering reject unknown historical supply/invoice dates
        $calc = app(VatCalculationService::class);
        $caughtCalc = false;
        try {
            $calc->calculateLine(['amount' => '1000.00', 'category' => VatRule::CATEGORY_STANDARD], $oldVatBiz, $dayBeforeSnapshot);
        } catch (DomainException $e) {
            $caughtCalc = true;
            $this->assertStringContainsString('unknown', strtolower($e->getMessage()));
        }
        $this->assertTrue($caughtCalc);

        $numbering = app(TaxInvoiceNumberingService::class);
        $caughtNum = false;
        try {
            $numbering->allocateNext($oldVatBiz, $dayBeforeSnapshot, 'MAIN');
        } catch (DomainException $e) {
            $caughtNum = true;
            $this->assertStringContainsString('unknown', strtolower($e->getMessage()));
        }
        $this->assertTrue($caughtNum);

        // On snapshot date, calculation & numbering succeed for registered business
        $this->assertEquals('180.00', $calc->calculateLine(['amount' => '1000.00', 'category' => VatRule::CATEGORY_STANDARD], $oldVatBiz, $migrationDate)['vat_amount']);
        $alloc = $numbering->allocateNext($oldVatBiz, $migrationDate, 'MAIN');
        $this->assertNotEmpty($alloc['serial_number']);
    }
}
