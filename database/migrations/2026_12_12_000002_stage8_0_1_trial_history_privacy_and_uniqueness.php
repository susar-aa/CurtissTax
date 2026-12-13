<?php

use App\Models\TrialHistory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // Ensure dedicated TRIAL_ELIGIBILITY_KEY is configured and valid before hashing existing rows
        $activeKey = TrialHistory::activeKey();

        Schema::table('trial_histories', function (Blueprint $table) {
            $table->char('tin_hash', 64)->nullable()->after('email_hash');
            $table->char('reg_no_hash', 64)->nullable()->after('tin_hash');
        });

        // Convert every existing trial-history record into deterministic HMAC identifiers before dropping plaintext columns
        DB::table('trial_histories')
            ->select(['id', 'normalized_email', 'business_tin', 'business_registration_number'])
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($activeKey) {
                foreach ($rows as $row) {
                    if ($row->normalized_email === null || trim((string) $row->normalized_email) === '') {
                        throw new RuntimeException("Trial history row [{$row->id}] is missing normalized_email; cannot safely migrate without data loss.");
                    }

                    $emailHash = TrialHistory::hashEmail((string) $row->normalized_email, $activeKey);
                    $tinHash = TrialHistory::hashTin($row->business_tin, $activeKey);
                    $regHash = TrialHistory::hashRegNumber($row->business_registration_number, $activeKey);

                    DB::table('trial_histories')
                        ->where('id', $row->id)
                        ->update([
                            'email_hash' => $emailHash,
                            'tin_hash' => $tinHash,
                            'reg_no_hash' => $regHash,
                        ]);
                }
            });

        // Fail loudly on duplicate hashes instead of silently deleting or nulling existing eligibility records
        $dupEmails = DB::select("SELECT email_hash, GROUP_CONCAT(id ORDER BY id) AS ids FROM trial_histories GROUP BY email_hash HAVING COUNT(*) > 1");
        if (!empty($dupEmails)) {
            $conflicts = implode('; ', array_map(fn ($r) => "ids=[{$r->ids}]", $dupEmails));
            throw new RuntimeException("Duplicate email_hash values detected in trial_histories ({$conflicts}). Resolve conflicts before enforcing unique constraint.");
        }

        $dupTins = DB::select("SELECT tin_hash, GROUP_CONCAT(id ORDER BY id) AS ids FROM trial_histories WHERE tin_hash IS NOT NULL GROUP BY tin_hash HAVING COUNT(*) > 1");
        if (!empty($dupTins)) {
            $conflicts = implode('; ', array_map(fn ($r) => "ids=[{$r->ids}]", $dupTins));
            throw new RuntimeException("Duplicate tin_hash values detected in trial_histories ({$conflicts}). Resolve conflicts before enforcing unique constraint.");
        }

        $dupRegs = DB::select("SELECT reg_no_hash, GROUP_CONCAT(id ORDER BY id) AS ids FROM trial_histories WHERE reg_no_hash IS NOT NULL GROUP BY reg_no_hash HAVING COUNT(*) > 1");
        if (!empty($dupRegs)) {
            $conflicts = implode('; ', array_map(fn ($r) => "ids=[{$r->ids}]", $dupRegs));
            throw new RuntimeException("Duplicate reg_no_hash values detected in trial_histories ({$conflicts}). Resolve conflicts before enforcing unique constraint.");
        }

        Schema::table('trial_histories', function (Blueprint $table) {
            $table->dropIndex('trial_histories_email_hash_idx');
            $table->dropIndex('trial_histories_tin_idx');
            $table->dropIndex('trial_histories_reg_no_idx');

            $table->dropColumn([
                'normalized_email',
                'business_tin',
                'business_registration_number',
            ]);

            $table->unique('email_hash', 'trial_histories_email_hash_uq');
            $table->unique('tin_hash', 'trial_histories_tin_hash_uq');
            $table->unique('reg_no_hash', 'trial_histories_reg_no_hash_uq');
        });
    }

    public function down()
    {
        // Note: one-way HMAC hashes cannot reconstruct original plaintext email/TIN/BRN on rollback.
        // Restore from pre-migration backup if plaintext recovery is ever required.
        Schema::table('trial_histories', function (Blueprint $table) {
            $table->dropUnique('trial_histories_email_hash_uq');
            $table->dropUnique('trial_histories_tin_hash_uq');
            $table->dropUnique('trial_histories_reg_no_hash_uq');

            $table->string('normalized_email', 255)->default('')->after('email_hash');
            $table->string('business_tin', 30)->nullable()->after('normalized_email');
            $table->string('business_registration_number', 100)->nullable()->after('business_tin');

            $table->index('email_hash', 'trial_histories_email_hash_idx');
            $table->index('business_tin', 'trial_histories_tin_idx');
            $table->index('business_registration_number', 'trial_histories_reg_no_idx');

            $table->dropColumn(['tin_hash', 'reg_no_hash']);
        });
    }
};
