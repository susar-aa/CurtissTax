<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class TaxInvoicePreflightCommand extends Command
{
    protected $signature = 'curtiss:preflight-tax-invoices';

    protected $description = 'Verify invoice schema, composite FKs, indexes, triggers, privileges, PDF fonts, and runtime permissions.';

    public const REQUIRED_TABLES_AND_COLUMNS = [
        'tax_invoices' => [
            'id', 'uuid', 'business_id', 'branch_id', 'customer_id',
            'tax_invoice_number_log_id', 'status', 'invoice_number',
            'invoice_date', 'supply_date', 'issued_at',
        ],
        'tax_invoice_items' => [
            'id', 'business_id', 'tax_invoice_id', 'product_id', 'vat_rule_id',
            'is_integral_to_taxable_supply', 'integral_disclosure_reason',
            'net_amount', 'vat_amount', 'gross_amount',
        ],
        'tax_invoice_histories' => [
            'id', 'business_id', 'tax_invoice_id', 'event', 'to_status',
        ],
    ];

    public const REQUIRED_FOREIGN_KEYS = [
        'tax_invoices' => [
            'tax_invoices_biz_branch_fk',
            'tax_invoices_biz_customer_fk',
            'tax_invoices_biz_numlog_fk',
        ],
        'tax_invoice_items' => [
            'tax_invoice_items_biz_inv_fk',
            'tax_invoice_items_biz_prod_fk',
            'tax_invoice_items_vat_rule_id_foreign',
        ],
        'tax_invoice_histories' => [
            'tax_inv_hist_biz_inv_fk',
        ],
    ];

    public const REQUIRED_INDEXES = [
        'branches' => ['branches_biz_id_uq'],
        'customers' => ['customers_biz_id_uq'],
        'products' => ['products_biz_id_uq'],
        'tax_invoice_number_logs' => ['tax_inv_num_logs_biz_id_uq'],
        'tax_invoices' => ['tax_invoices_biz_id_uq', 'tax_invoices_biz_number_uq'],
    ];

    public const REQUIRED_TRIGGERS = [
        'tax_invoices_no_update_issued',
        'tax_invoices_no_delete_issued',
        'tax_invoice_items_no_insert_issued',
        'tax_invoice_items_no_update_issued',
        'tax_invoice_items_no_delete_issued',
        'tax_invoice_histories_no_update',
        'tax_invoice_histories_no_delete_issued',
    ];

    public const REQUIRED_FONTS = [
        'AbhayaLibre-Regular.ttf',
        'AbhayaLibre-Bold.ttf',
        'HindMadurai-Regular.ttf',
        'HindMadurai-Bold.ttf',
    ];

    public function handle(): int
    {
        $allPassed = true;
        $this->info('CurtissTax Stage 7.2.1 Deployment Preflight Check');

        // 1. Inspect database grants to distinguish missing privileges from missing schema objects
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
            $this->warn('[WARN] Could not inspect SHOW GRANTS: ' . $e->getMessage());
        }

        // 2. Verify required tables and columns
        $missingSchema = [];
        foreach (self::REQUIRED_TABLES_AND_COLUMNS as $table => $columns) {
            if (!Schema::hasTable($table)) {
                $missingSchema[] = "table:{$table}";
                continue;
            }
            foreach ($columns as $col) {
                if (!Schema::hasColumn($table, $col)) {
                    $missingSchema[] = "{$table}.{$col}";
                }
            }
        }

        if (empty($missingSchema)) {
            $this->line('[OK] All required invoice tables and columns exist.');
        } else {
            $allPassed = false;
            $this->error('[FAIL] Missing schema objects: ' . implode(', ', $missingSchema));
        }

        // 3. Verify composite foreign keys and supporting unique/index keys
        try {
            $dbName = DB::getDatabaseName();
            $existingFks = collect(DB::select(
                "SELECT TABLE_NAME, CONSTRAINT_NAME
                 FROM information_schema.TABLE_CONSTRAINTS
                 WHERE CONSTRAINT_SCHEMA = ? AND CONSTRAINT_TYPE = 'FOREIGN KEY'",
                [$dbName]
            ))->groupBy('TABLE_NAME')->map(fn ($rows) => $rows->pluck('CONSTRAINT_NAME')->all());

            $missingFks = [];
            foreach (self::REQUIRED_FOREIGN_KEYS as $table => $fks) {
                $tableFks = $existingFks->get($table, []);
                foreach ($fks as $fk) {
                    if (!in_array($fk, $tableFks, true)) {
                        $missingFks[] = "{$table}.{$fk}";
                    }
                }
            }

            if (empty($missingFks)) {
                $this->line('[OK] All 7 composite/tenant-safe foreign keys are present.');
            } else {
                $allPassed = false;
                $this->error('[FAIL] Missing required foreign keys: ' . implode(', ', $missingFks));
            }

            $existingIndexes = collect(DB::select(
                "SELECT TABLE_NAME, INDEX_NAME
                 FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = ?",
                [$dbName]
            ))->groupBy('TABLE_NAME')->map(fn ($rows) => $rows->pluck('INDEX_NAME')->unique()->all());

            $missingIndexes = [];
            foreach (self::REQUIRED_INDEXES as $table => $indexes) {
                $tableIndexes = $existingIndexes->get($table, []);
                foreach ($indexes as $idx) {
                    if (!in_array($idx, $tableIndexes, true)) {
                        $missingIndexes[] = "{$table}.{$idx}";
                    }
                }
            }

            if (empty($missingIndexes)) {
                $this->line('[OK] All supporting composite unique/index keys are present.');
            } else {
                $allPassed = false;
                $this->error('[FAIL] Missing supporting indexes: ' . implode(', ', $missingIndexes));
            }
        } catch (Throwable $e) {
            $allPassed = false;
            $this->error('[FAIL] Could not verify constraints/indexes: ' . $e->getMessage());
        }

        // 4. Verify all 7 database immutability triggers
        try {
            $triggers = collect(DB::select('SHOW TRIGGERS'))->pluck('Trigger')->all();
            $missingTriggers = array_values(array_diff(self::REQUIRED_TRIGGERS, $triggers));

            if (empty($missingTriggers)) {
                $this->line('[OK] All 7 database immutability triggers are installed.');
            } else {
                $allPassed = false;
                $cause = ($hasTriggerGrant === false)
                    ? 'Missing DB TRIGGER privilege on the database user.'
                    : 'Missing trigger schema objects (check php artisan migrate:status).';
                $this->error('[FAIL] NOT FULLY PROTECTED: Missing triggers: ' . implode(', ', $missingTriggers));
                $this->warn('       Cause: ' . $cause);
            }
        } catch (Throwable $e) {
            $allPassed = false;
            $this->error('[FAIL] Could not inspect database triggers: ' . $e->getMessage());
        }

        // 5. Font files (readable) & runtime cache/storage directories (writable)
        $fontDir = rtrim((string) config('pdf.font_dir', storage_path('fonts')), DIRECTORY_SEPARATOR);
        $fontCache = rtrim((string) config('pdf.font_cache', storage_path('fonts/cache')), DIRECTORY_SEPARATOR);

        $missingFonts = [];
        foreach (self::REQUIRED_FONTS as $font) {
            $path = $fontDir . DIRECTORY_SEPARATOR . $font;
            if (!is_file($path) || !is_readable($path)) {
                $missingFonts[] = $font;
            }
        }

        if (empty($missingFonts)) {
            $this->line('[OK] All required Sinhala/Tamil OTL fonts are readable in ' . $fontDir);
        } else {
            $allPassed = false;
            $this->error('[FAIL] Missing or unreadable PDF font files in ' . $fontDir . ': ' . implode(', ', $missingFonts));
        }

        $writableDirs = [
            storage_path('framework/cache'),
            storage_path('framework/sessions'),
            storage_path('framework/views'),
            storage_path('logs'),
            $fontCache,
            base_path('bootstrap/cache'),
        ];

        foreach ($writableDirs as $dir) {
            if (is_dir($dir) && is_writable($dir)) {
                $this->line('[OK] Writable: ' . $dir);
            } else {
                $allPassed = false;
                $this->error('[FAIL] Runtime directory missing or not writable: ' . $dir);
            }
        }

        if (!$allPassed) {
            $this->error('Preflight status: NOT READY FOR PRODUCTION.');
            return self::FAILURE;
        }

        $this->info('Preflight status: ALL CHECKS PASSED.');
        return self::SUCCESS;
    }
}
