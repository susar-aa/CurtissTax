<?php

namespace Database\Seeders;

use App\Models\VatRule;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class VatRuleSeeder extends Seeder
{
    /**
     * Seed verified Sri Lankan VAT rules.
     * Note on historical coverage:
     * - Standard goods & services rates are seeded from 2022-09-01 (15%, then 18% from 2024-01-01).
     * - Financial services rates are seeded from 2024-01-01 (18%, then 20.5% from 2026-07-01).
     * - Earlier pre-2022 standard rates are not seeded.
     */
    public function run()
    {
        // Remove generic Stage 5 placeholder rules if present
        DB::table('vat_rules')
            ->where('supply_type', 'all')
            ->delete();

        $rules = [
            [
                'code' => 'SL_STD_2022',
                'name' => 'Sri Lanka Standard VAT (2022–2023)',
                'category' => VatRule::CATEGORY_STANDARD,
                'supply_type' => 'goods_and_services',
                'rate' => '15.00',
                'effective_from' => '2022-09-01',
                'effective_to' => '2023-12-31',
                'legal_reference' => 'Value Added Tax (Amendment) Act, No. 44 of 2022',
                'description' => 'Historical standard VAT rate of 15% applicable to ordinary goods and services prior to January 1, 2024.',
                'qualifying_conditions' => 'Taxable supply of goods or services in Sri Lanka by a VAT-registered person.',
                'requires_evidence' => false,
                'evidence_type' => null,
                'is_active' => true,
            ],
            [
                'code' => 'SL_STD_2024',
                'name' => 'Sri Lanka Standard VAT (General Goods & Services)',
                'category' => VatRule::CATEGORY_STANDARD,
                'supply_type' => 'goods_and_services',
                'rate' => '18.00',
                'effective_from' => '2024-01-01',
                'effective_to' => null,
                'legal_reference' => 'VAT (Amendment) Act, No. 32 of 2023; VAT Act No. 14 of 2002 (2025 Consolidated); VAT (Amendment) Act No. 14 of 2026',
                'description' => 'Standard 18% VAT rate on taxable supplies of ordinary goods and services effective from January 1, 2024.',
                'qualifying_conditions' => 'Taxable supply of goods or services in Sri Lanka by a VAT-registered person.',
                'requires_evidence' => false,
                'evidence_type' => null,
                'is_active' => true,
            ],
            [
                'code' => 'SL_FIN_2024',
                'name' => 'Financial Services VAT (2024–June 2026)',
                'category' => VatRule::CATEGORY_FINANCIAL_SERVICES,
                'supply_type' => 'financial_services',
                'rate' => '18.00',
                'effective_from' => '2024-01-01',
                'effective_to' => '2026-06-30',
                'legal_reference' => 'Value Added Tax Act, No. 14 of 2002 (Section 25C, Chapter IIIA, 2025 Consolidated)',
                'description' => 'Historical 18% VAT rate on value addition of financial services prior to July 1, 2026. Computed via addition method, not line-item invoicing.',
                'qualifying_conditions' => 'Supply of financial services by specified financial institutions under Section 25C.',
                'requires_evidence' => true,
                'evidence_type' => 'Audited accounts and Section 25C schedules (Emoluments, Economic Depreciation, Turnover Classification)',
                'is_active' => true,
            ],
            [
                'code' => 'SL_FIN_2026',
                'name' => 'Financial Services VAT (Effective July 1, 2026)',
                'category' => VatRule::CATEGORY_FINANCIAL_SERVICES,
                'supply_type' => 'financial_services',
                'rate' => '20.50',
                'effective_from' => '2026-07-01',
                'effective_to' => null,
                'legal_reference' => 'Value Added Tax (Amendment) Act, No. 14 of 2026 (Section 25C, effective July 1, 2026)',
                'description' => 'Consolidated 20.5% VAT rate on financial services value addition (replacing 18% VAT + 2.5% SSCL). Not applicable to ordinary goods/services.',
                'qualifying_conditions' => 'Supply of financial services by specified financial institutions under Section 25C.',
                'requires_evidence' => true,
                'evidence_type' => 'Audited accounts and Section 25C schedules (Emoluments, Economic Depreciation, Turnover Classification)',
                'is_active' => true,
            ],
            [
                'code' => 'SL_ZERO_EXPORTS_2002',
                'name' => 'Zero-Rated Direct Exports & Qualifying Services',
                'category' => VatRule::CATEGORY_ZERO_RATED,
                'supply_type' => 'direct_exports_and_qualifying_services',
                'rate' => '0.00',
                'effective_from' => '2002-08-01',
                'effective_to' => null,
                'legal_reference' => 'Value Added Tax Act, No. 14 of 2002, Section 7',
                'description' => '0% VAT on direct exports of goods and qualifying services consumed outside Sri Lanka.',
                'qualifying_conditions' => 'Goods exported directly outside Sri Lanka or qualifying services consumed abroad with payment received in foreign currency through a licensed commercial bank.',
                'requires_evidence' => true,
                'evidence_type' => 'Customs export declaration (CUSDEC) / foreign currency bank remittance advice',
                'is_active' => true,
            ],
            [
                'code' => 'SL_ZERO_GARMENT_BUYING_OFFICE_2025',
                'name' => 'Zero-Rated Garment Buying Office Services',
                'category' => VatRule::CATEGORY_ZERO_RATED,
                'supply_type' => 'garment_buying_office_services',
                'rate' => '0.00',
                'effective_from' => '2025-10-01',
                'effective_to' => null,
                'legal_reference' => 'Value Added Tax (Amendment) Act, No. 14 of 2026 (amending Section 7 of VAT Act No. 14 of 2002, effective October 1, 2025)',
                'description' => '0% VAT on qualifying intermediary services provided by registered garment buying offices to overseas buyers.',
                'qualifying_conditions' => 'Supplier registered as a garment buying office under Industrial Promotion Act No. 46 of 1990; services supplied to a buyer located outside Sri Lanka; payment received in foreign currency.',
                'requires_evidence' => true,
                'evidence_type' => 'Industrial Promotion Act No. 46 of 1990 registration, overseas buyer documentation, and foreign-currency payment evidence',
                'is_active' => true,
            ],
            [
                'code' => 'SL_EXEMPT_FIRST_SCHEDULE_2002',
                'name' => 'Exempt Supplies (First Schedule)',
                'category' => VatRule::CATEGORY_EXEMPT,
                'supply_type' => 'exempt_first_schedule',
                'rate' => '0.00',
                'effective_from' => '2002-08-01',
                'effective_to' => null,
                'legal_reference' => 'Value Added Tax Act, No. 14 of 2002, First Schedule',
                'description' => 'Supplies specifically listed as exempt in the First Schedule of the VAT Act. Not subject to output VAT.',
                'qualifying_conditions' => 'Supply must fall explicitly within an item listed in the First Schedule of VAT Act No. 14 of 2002.',
                'requires_evidence' => false,
                'evidence_type' => null,
                'is_active' => true,
            ],
            [
                'code' => 'SL_OUT_OF_SCOPE_2002',
                'name' => 'Out-of-Scope Transactions',
                'category' => VatRule::CATEGORY_OUT_OF_SCOPE,
                'supply_type' => 'non_vat_scope',
                'rate' => '0.00',
                'effective_from' => '2002-08-01',
                'effective_to' => null,
                'legal_reference' => 'Value Added Tax Act, No. 14 of 2002, Section 2',
                'description' => 'Transactions outside the statutory or territorial scope of Sri Lankan VAT.',
                'qualifying_conditions' => 'Transaction does not constitute a taxable supply in Sri Lanka under Section 2.',
                'requires_evidence' => false,
                'evidence_type' => null,
                'is_active' => true,
            ],
        ];

        foreach ($rules as $rule) {
            if (!VatRule::where('code', $rule['code'])->exists()) {
                VatRule::create($rule);
            }
        }
    }
}
