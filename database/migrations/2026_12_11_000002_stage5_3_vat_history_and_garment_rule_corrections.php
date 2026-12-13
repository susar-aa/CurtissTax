<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        // 1. Correct Stage 5.2 backfilled snapshots where vat_registered_at was missing:
        // Use actual migration execution date (never businesses.created_at or DATE(created_at)).
        $migrationDate = date('Y-m-d');
        DB::table('business_vat_histories')
            ->where('reason', 'Initial business VAT status backfill')
            ->whereNull('vat_registered_at')
            ->update([
                'effective_from' => $migrationDate,
                'reason' => 'Initial status snapshot (historical effective date unknown)',
            ]);

        // 2. Update garment buying-office conditions to remove unsupported commercial-bank restriction
        DB::table('vat_rules')
            ->where('code', 'SL_ZERO_GARMENT_BUYING_OFFICE_2025')
            ->update([
                'legal_reference' => 'Value Added Tax (Amendment) Act, No. 14 of 2026 (amending Section 7 of VAT Act No. 14 of 2002, effective October 1, 2025)',
                'qualifying_conditions' => 'Supplier registered as a garment buying office under Industrial Promotion Act No. 46 of 1990; services supplied to a buyer located outside Sri Lanka; payment received in foreign currency.',
                'evidence_type' => 'Industrial Promotion Act No. 46 of 1990 registration, overseas buyer documentation, and foreign-currency payment evidence',
                'updated_at' => now(),
            ]);
    }

    public function down()
    {
        // Non-destructive: preserve corrected history snapshots and statutory conditions
    }
};
