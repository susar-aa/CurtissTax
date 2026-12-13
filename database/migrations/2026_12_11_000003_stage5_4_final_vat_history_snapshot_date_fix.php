<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        $migrationDate = date('Y-m-d');

        // 1. Ensure every existing business has an initial history record without duplicates
        $businesses = DB::table('businesses')->select([
            'id',
            'is_vat_registered',
            'tin',
            'vat_number',
            'vat_registered_at',
            'created_by_user_id',
        ])->get();

        foreach ($businesses as $biz) {
            $hasHistory = DB::table('business_vat_histories')
                ->where('business_id', $biz->id)
                ->whereNotNull('effective_from')
                ->exists();

            if (!$hasHistory) {
                $effectiveFrom = $biz->vat_registered_at ?: $migrationDate;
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

        // 2. Correct any legacy unverified backfill rows to use the actual migration execution date
        DB::table('business_vat_histories')
            ->where('reason', 'Initial business VAT status backfill')
            ->whereNull('vat_registered_at')
            ->update([
                'effective_from' => $migrationDate,
                'reason' => 'Initial status snapshot (historical effective date unknown)',
            ]);
    }

    public function down()
    {
        // Non-destructive: preserve verified and snapshot VAT history
    }
};
