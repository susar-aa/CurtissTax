<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SubscriptionPreflightCommand extends Command
{
    protected $signature = 'curtiss:preflight-subscriptions';

    protected $description = 'Verify subscription schema, non-cascading FKs, immutability triggers, notification deduplication index, and database privileges.';

    public const REQUIRED_COLUMNS = [
        'id',
        'business_id',
        'admin_user_id',
        'admin_name_snapshot',
        'admin_email_snapshot',
        'subscription_plan_id',
        'business_subscription_id',
        'action_type',
        'reason',
        'previous_state',
        'new_state',
        'performed_at',
        'created_at',
    ];

    public const EXPECTED_FOREIGN_KEY_DELETE_RULES = [
        'business_subscriptions' => [
            'business_subscriptions_business_id_foreign' => 'RESTRICT',
            'business_subscriptions_plan_id_foreign' => 'RESTRICT',
        ],
        'subscription_payment_requests' => [
            'subscription_payment_requests_business_id_foreign' => 'RESTRICT',
            'subscription_payment_requests_subscription_plan_id_foreign' => 'RESTRICT',
            'subscription_payment_requests_platform_bank_account_id_foreign' => 'RESTRICT',
        ],
        'subscription_payment_receipts' => [
            'subscription_payment_receipts_business_id_foreign' => 'RESTRICT',
            'sub_pay_receipts_biz_req_fk' => 'RESTRICT',
            'subscription_payment_receipts_uploaded_by_user_id_foreign' => 'SET NULL',
        ],
        'subscription_manual_adjustments' => [
            'subscription_manual_adjustments_business_id_foreign' => 'RESTRICT',
            'subscription_manual_adjustments_admin_user_id_foreign' => 'SET NULL',
            'subscription_manual_adjustments_subscription_plan_id_foreign' => 'RESTRICT',
            'subscription_manual_adjustments_business_subscription_id_foreign' => 'RESTRICT',
        ],
        'subscription_notification_events' => [
            'sub_notif_evt_biz_fk' => 'RESTRICT',
            'sub_notif_evt_sub_fk' => 'RESTRICT',
        ],
    ];

    public const REQUIRED_TRIGGERS = [
        'subscription_manual_adjustments' => [
            'subscription_manual_adjustments_no_update',
            'subscription_manual_adjustments_no_delete',
        ],
        'subscription_payment_receipts' => [
            'subscription_payment_receipts_no_update',
            'subscription_payment_receipts_no_delete',
        ],
    ];

    public function handle(): int
    {
        $allPassed = true;
        $this->info('CurtissTax Stage 8.7 Subscription System Preflight Check');

        // 1. Inspect database grants for TRIGGER privilege
        $hasTriggerGrant = null;
        try {
            $grants = collect(DB::select('SHOW GRANTS FOR CURRENT_USER()'))
                ->map(fn ($row) => implode(' ', array_values((array) $row)))
                ->implode("\n");
            $upperGrants = strtoupper($grants);
            $hasTriggerGrant = str_contains($upperGrants, 'ALL PRIVILEGES') || str_contains($upperGrants, 'TRIGGER');

            if ($hasTriggerGrant) {
                $this->line('[OK] Database user holds TRIGGER privilege (or ALL PRIVILEGES).');
            } else {
                $this->warn('[WARN] Database user grants do not explicitly show TRIGGER privilege.');
            }
        } catch (Throwable $e) {
            $this->warn('[WARN] Could not inspect SHOW GRANTS FOR CURRENT_USER(): ' . $e->getMessage());
        }

        // 2. Verify manual adjustment columns & notification dedupe index
        if (!Schema::hasTable('subscription_manual_adjustments')) {
            $this->error('[FAIL] Table subscription_manual_adjustments is missing.');
            $allPassed = false;
        } else {
            $missingCols = array_values(array_filter(
                self::REQUIRED_COLUMNS,
                fn (string $col) => !Schema::hasColumn('subscription_manual_adjustments', $col)
            ));

            if (empty($missingCols)) {
                $this->line('[OK] Table subscription_manual_adjustments has all required columns.');
            } else {
                $this->error('[FAIL] Table subscription_manual_adjustments is missing columns: ' . implode(', ', $missingCols));
                $allPassed = false;
            }
        }

        $dbName = DB::getDatabaseName();

        $notifIndexExists = DB::table('information_schema.STATISTICS')
            ->where('TABLE_SCHEMA', $dbName)
            ->where('TABLE_NAME', 'subscription_notification_events')
            ->where('INDEX_NAME', 'sub_notif_evt_dedupe_uq')
            ->exists();

        if ($notifIndexExists) {
            $this->line('[OK] Index sub_notif_evt_dedupe_uq is present on subscription_notification_events.');
        } else {
            $this->error('[FAIL] Index sub_notif_evt_dedupe_uq is missing on subscription_notification_events.');
            $allPassed = false;
        }

        // 3. Verify foreign key delete rules across all subscription/financial tables
        foreach (self::EXPECTED_FOREIGN_KEY_DELETE_RULES as $tableName => $fkMap) {
            $fkRows = DB::table('information_schema.REFERENTIAL_CONSTRAINTS')
                ->select('CONSTRAINT_NAME', 'DELETE_RULE')
                ->where('CONSTRAINT_SCHEMA', $dbName)
                ->where('TABLE_NAME', $tableName)
                ->get()
                ->keyBy('CONSTRAINT_NAME');

            foreach ($fkMap as $fkName => $expectedRule) {
                $row = $fkRows->get($fkName);
                if (!$row) {
                    $this->error("[FAIL] Foreign key {$fkName} is missing on {$tableName}.");
                    $allPassed = false;
                    continue;
                }

                if (strtoupper((string) $row->DELETE_RULE) !== $expectedRule) {
                    $this->error("[FAIL] Foreign key {$fkName} on {$tableName} has DELETE_RULE={$row->DELETE_RULE}; expected {$expectedRule}.");
                    $allPassed = false;
                } else {
                    $this->line("[OK] {$tableName}.{$fkName} has DELETE_RULE={$expectedRule}.");
                }
            }
        }

        // 4. Verify database immutability triggers
        foreach (self::REQUIRED_TRIGGERS as $tableName => $triggers) {
            $existingTriggers = DB::table('information_schema.TRIGGERS')
                ->where('TRIGGER_SCHEMA', $dbName)
                ->where('EVENT_OBJECT_TABLE', $tableName)
                ->pluck('TRIGGER_NAME')
                ->all();

            foreach ($triggers as $triggerName) {
                if (in_array($triggerName, $existingTriggers, true)) {
                    $this->line("[OK] Trigger {$triggerName} on {$tableName} is active.");
                } else {
                    if ($hasTriggerGrant === false) {
                        $this->error("[FAIL] Trigger {$triggerName} is missing (database user lacks TRIGGER privilege).");
                    } else {
                        $this->error("[FAIL] Trigger {$triggerName} on {$tableName} is missing.");
                    }
                    $allPassed = false;
                }
            }
        }

        if (!$allPassed) {
            $this->error('Preflight FAILED: subscription system protections are incomplete.');
            return self::FAILURE;
        }

        $this->info('Preflight PASSED: all subscription system protections are verified.');
        return self::SUCCESS;
    }
}
