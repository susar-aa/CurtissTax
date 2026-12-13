<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        // 1. Backfill initial immutable VAT registration history for existing businesses
        $businesses = DB::table('businesses')->select([
            'id',
            'is_vat_registered',
            'tin',
            'vat_number',
            'vat_registered_at',
            'created_by_user_id',
            'created_at',
        ])->get();

        foreach ($businesses as $biz) {
            $hasHistory = DB::table('business_vat_histories')
                ->where('business_id', $biz->id)
                ->whereNotNull('effective_from')
                ->exists();

            if (!$hasHistory) {
                // Only use vat_registered_at when verified; otherwise use snapshot date (not business created_at)
                $effectiveFrom = $biz->vat_registered_at ?: date('Y-m-d');
                $reason = $biz->vat_registered_at
                    ? 'Initial verified VAT registration backfill'
                    : 'Initial status snapshot (historical effective date unknown)';

                DB::table('business_vat_histories')->insert([
                    'business_id' => $biz->id,
                    'is_vat_registered' => (bool) $biz->is_vat_registered,
                    'tin' => $biz->tin,
                    'vat_number' => $biz->vat_number,
                    'vat_registered_at' => $biz->vat_registered_at,
                    'effective_from' => $effectiveFrom,
                    'effective_to' => null,
                    'changed_by_user_id' => $biz->created_by_user_id,
                    'reason' => $reason,
                    'created_at' => now(),
                ]);
            }
        }

        // 2. Correct garment buying-office legal reference (remove misattributed SEC/PN/VAT/2026-03)
        DB::table('vat_rules')
            ->where('code', 'SL_ZERO_GARMENT_BUYING_OFFICE_2025')
            ->update([
                'legal_reference' => 'Value Added Tax (Amendment) Act, No. 14 of 2026 (amending Section 7 of VAT Act No. 14 of 2002, retroactive from October 1, 2025)',
                'qualifying_conditions' => 'Supplier registered as a garment buying office under Industrial Promotion Act No. 46 of 1990; buyer located outside Sri Lanka; payment received in foreign currency through a licensed commercial bank.',
                'evidence_type' => 'Industrial Promotion Act No. 46 of 1990 registration, overseas buyer contract, and licensed commercial bank foreign-currency remittance proof',
                'updated_at' => now(),
            ]);
    }

    public function down()
    {
        // Non-destructive: preserve backfilled VAT history and corrected legal reference
    }
};
