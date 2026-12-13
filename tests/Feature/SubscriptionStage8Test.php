<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\BusinessSubscription;
use App\Models\SubscriptionPlan;
use App\Models\TrialHistory;
use App\Models\User;
use App\Services\BusinessRegistrationService;
use App\Services\SubscriptionService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class SubscriptionStage8Test extends TestCase
{
    public function test_seven_day_trial_creation_and_duplicate_trial_prevention_after_account_deletion(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $email = 'trial.reuse.' . uniqid() . '@example.com';
        $tin = (string) random_int(100000000, 999999999);

        $first = $regService->register([
            'name' => 'First Owner',
            'email' => $email,
            'password' => 'Password123!',
            'business_name' => 'First Trial Co',
            'tin' => $tin,
        ]);

        $user1 = $first['user'];
        $biz1 = $first['business'];

        $this->assertEquals('trial', $biz1->subscription_status);
        $this->assertEquals(7, (int) round($biz1->trial_starts_at->floatDiffInDays($biz1->trial_ends_at)));
        $this->assertTrue(TrialHistory::where('email_hash', TrialHistory::hashEmail($email))->exists());

        // Anonymize business (subscription history is retained via RESTRICT FK) and delete user account
        $biz1->update(['name' => 'Anonymized #' . $biz1->id, 'email' => null, 'status' => 'suspended']);
        $user1->delete();

        // TrialHistory persists! Re-registering with the same email must NOT grant a second 7-day trial
        $second = $regService->register([
            'name' => 'Returning Owner',
            'email' => $email,
            'password' => 'Password123!',
            'business_name' => 'Second Attempt Co',
        ]);

        $biz2 = $second['business'];
        $this->assertEquals('expired', $biz2->subscription_status);
        $this->assertFalse($biz2->isTrialActive());
        $this->assertTrue($biz2->isTrialExpired());

        // Re-registering with a NEW email but the SAME TIN must also block a second trial
        $third = $regService->register([
            'name' => 'Same TIN Owner',
            'email' => 'new.email.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => 'Same TIN Co',
            'tin' => $tin,
        ]);

        $this->assertEquals('expired', $third['business']->subscription_status);
        $this->assertFalse($third['business']->isTrialActive());
    }

    public function test_subscription_period_calculations_including_early_post_expiry_month_end_and_leap_year(): void
    {
        $service = app(SubscriptionService::class);

        $monthlyPlan = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();
        $yearlyPlan = SubscriptionPlan::where('slug', 'yearly')->firstOrFail();

        $this->assertEquals('2499.00', $monthlyPlan->effectivePrice());
        $this->assertEquals('25000.00', $yearlyPlan->effectivePrice());
        $this->assertNull($monthlyPlan->max_users);
        $this->assertNull($monthlyPlan->max_branches);

        // 1. Month-end non-leap year: Jan 31, 2026 + 1 calendar month = Feb 28, 2026
        $p1 = $service->calculatePeriod(null, $monthlyPlan, Carbon::parse('2026-01-31 10:00:00'));
        $this->assertEquals('2026-01-31 10:00:00', $p1['starts_at']->format('Y-m-d H:i:s'));
        $this->assertEquals('2026-02-28 10:00:00', $p1['ends_at']->format('Y-m-d H:i:s'));
        $this->assertEquals('initial', $p1['renewal_type']);

        // 2. Month-end leap year: Jan 31, 2024 + 1 calendar month = Feb 29, 2024
        $p2 = $service->calculatePeriod(null, $monthlyPlan, Carbon::parse('2024-01-31 10:00:00'));
        $this->assertEquals('2024-02-29 10:00:00', $p2['ends_at']->format('Y-m-d H:i:s'));

        // 3. Leap-year yearly: Feb 29, 2024 + 12 calendar months = Feb 28, 2025
        $p3 = $service->calculatePeriod(null, $yearlyPlan, Carbon::parse('2024-02-29 12:00:00'));
        $this->assertEquals('2025-02-28 12:00:00', $p3['ends_at']->format('Y-m-d H:i:s'));

        // 4. Early renewal: previous active ends 2026-06-30, approved early on 2026-06-20 -> starts 2026-06-30
        $activeSub = new BusinessSubscription([
            'status' => BusinessSubscription::STATUS_ACTIVE,
            'starts_at' => Carbon::parse('2026-05-30 09:00:00'),
            'ends_at' => Carbon::parse('2026-06-30 09:00:00'),
        ]);
        $early = $service->calculatePeriod($activeSub, $monthlyPlan, Carbon::parse('2026-06-20 14:00:00'));
        $this->assertEquals('early_renewal', $early['renewal_type']);
        $this->assertEquals('2026-06-30 09:00:00', $early['starts_at']->format('Y-m-d H:i:s'));
        $this->assertEquals('2026-07-30 09:00:00', $early['ends_at']->format('Y-m-d H:i:s'));

        // 5. Post-expiry renewal: previous ended 2026-06-30, approved on 2026-07-10 -> starts 2026-07-10
        $postExpiry = $service->calculatePeriod($activeSub, $monthlyPlan, Carbon::parse('2026-07-10 14:00:00'));
        $this->assertEquals('post_expiry_renewal', $postExpiry['renewal_type']);
        $this->assertEquals('2026-07-10 14:00:00', $postExpiry['starts_at']->format('Y-m-d H:i:s'));
        $this->assertEquals('2026-08-10 14:00:00', $postExpiry['ends_at']->format('Y-m-d H:i:s'));
    }

    public function test_super_admin_plan_management_authorization_and_price_snapshot_immutability(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $subService = app(SubscriptionService::class);

        $res = $regService->register([
            'name' => 'Snapshot Owner',
            'email' => 'snapshot.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => 'Snapshot Co',
        ]);
        $owner = $res['user'];
        $business = $res['business'];

        $monthlyPlan = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();
        $sub = $subService->activatePlan($business, $monthlyPlan, 'monthly', (float) $monthlyPlan->effectivePrice());
        $this->assertEquals('2499.00', $sub->price_snapshot);

        // Non-super-admin cannot access or modify admin plans
        $this->actingAs($owner)->get(route('admin.plans.index'))->assertStatus(403);
        $this->actingAs($owner)->put(route('admin.plans.update', $monthlyPlan), [
            'name' => 'Hacked Plan',
            'billing_period' => 'monthly',
            'price_lkr' => 1.00,
        ])->assertStatus(403);

        // Super Admin updates Monthly Plan price to LKR 2,999.00
        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'superadmin.' . uniqid() . '@example.com',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
            'is_super_admin' => true,
        ]);

        $this->actingAs($superAdmin)->get(route('admin.plans.index'))->assertOk()->assertSee('Monthly Plan');
        $this->actingAs($superAdmin)->put(route('admin.plans.update', $monthlyPlan), [
            'name' => 'Monthly Plan',
            'description' => 'Updated price',
            'billing_period' => 'monthly',
            'price_lkr' => 2999.00,
            'is_active' => '1',
        ])->assertRedirect(route('admin.plans.index'));

        // Existing subscription price_snapshot remains LKR 2,499.00!
        $sub->refresh();
        $this->assertEquals('2499.00', $sub->price_snapshot);
        $this->assertTrue(AuditLog::where('event', 'subscription_plan_updated')->where('auditable_id', $monthlyPlan->id)->exists());

        // Restore seeded price 2499.00 so other tests see canonical price
        $this->actingAs($superAdmin)->put(route('admin.plans.update', $monthlyPlan), [
            'name' => 'Monthly Plan',
            'description' => $monthlyPlan->description,
            'billing_period' => 'monthly',
            'price_lkr' => 2499.00,
            'is_active' => '1',
        ])->assertRedirect(route('admin.plans.index'));
    }

    public function test_database_constraints_prevent_duplicate_active_subscriptions_and_invalid_dates(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Constraint Owner',
            'email' => 'constraint.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => 'Constraint Co',
        ]);
        $business = $res['business'];
        $plan = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();

        // Duplicate active/trial row for same business rejected by business_subscriptions_one_active_uq
        try {
            DB::table('business_subscriptions')->insert([
                'business_id' => $business->id,
                'plan_id' => $plan->id,
                'billing_cycle' => 'monthly',
                'billing_period' => 'monthly',
                'status' => 'active',
                'starts_at' => now(),
                'ends_at' => now()->addMonth(),
                'amount_paid' => 2499.00,
                'price_snapshot' => 2499.00,
            ]);
            $this->fail('Expected QueryException for duplicate active subscription.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('business_subscriptions_one_active_uq', $e->getMessage());
        }

        // Inconsistent date range (ends_at < starts_at) rejected by business_subscriptions_date_range_chk
        try {
            DB::table('business_subscriptions')->insert([
                'business_id' => $business->id,
                'plan_id' => $plan->id,
                'billing_cycle' => 'monthly',
                'billing_period' => 'monthly',
                'status' => 'expired',
                'starts_at' => '2026-10-15 00:00:00',
                'ends_at' => '2026-10-10 00:00:00',
                'amount_paid' => 2499.00,
                'price_snapshot' => 2499.00,
            ]);
            $this->fail('Expected QueryException for ends_at < starts_at.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('business_subscriptions_date_range_chk', $e->getMessage());
        }
    }

    public function test_customer_subscription_page_and_super_admin_bypass_expired_restrictions(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $subService = app(SubscriptionService::class);

        $res = $regService->register([
            'name' => 'Access Owner',
            'email' => 'access.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => 'Access Co',
        ]);
        $owner = $res['user'];
        $business = $res['business'];

        $this->actingAs($owner)->get(route('app.subscription.index'))
            ->assertOk()
            ->assertSee('7-Day Free Trial (Active)')
            ->assertSee('2,499')
            ->assertSee('25,000');

        // Expire business -> business mutations blocked, subscription page still accessible
        $subService->expireSubscription($business);
        $this->actingAs($owner)->get(route('app.subscription.index'))
            ->assertOk()
            ->assertSee('Expired (Read-Only)');

        $this->actingAs($owner)->post(route('app.customers.store'), [
            'customer_type' => 'business',
            'name' => 'Blocked Customer',
        ])->assertRedirect(route('app.subscription.index'));

        // Super Admin is never blocked by customer subscription restrictions
        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'sa.access.' . uniqid() . '@example.com',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
            'is_super_admin' => true,
        ]);
        $this->actingAs($superAdmin)->get(route('admin.plans.index'))->assertOk();
    }

    public function test_stage8_0_1_expired_account_blocked_from_all_business_modules_including_read_only_get(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $subService = app(SubscriptionService::class);

        $res = $regService->register([
            'name' => 'Expired Full Block',
            'email' => 'expired.block.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => 'Expired Block Co',
        ]);
        $owner = $res['user'];
        $business = $res['business'];

        $subService->expireSubscription($business);

        $blockedGetRoutes = [
            '/app/dashboard',
            '/app/customers',
            '/app/products',
            '/app/product-categories',
            '/app/tax-invoices',
            '/app/settings',
            '/app/team',
            '/app/audit-logs',
            '/app/modules/quotations',
        ];

        foreach ($blockedGetRoutes as $route) {
            $this->actingAs($owner)
                ->get($route)
                ->assertRedirect(route('app.subscription.index'));
        }

        // JSON API requests receive 403
        $this->actingAs($owner)
            ->getJson('/app/dashboard')
            ->assertStatus(403)
            ->assertJson(['subscription_required' => true]);

        // Subscription page and logout remain accessible
        $this->actingAs($owner)->get(route('app.subscription.index'))->assertOk();
        $this->actingAs($owner)->post('/logout')->assertRedirect('/login');
    }

    public function test_stage8_0_1_trial_history_privacy_brn_normalization_and_concurrent_uniqueness(): void
    {
        // 1. Verify no plaintext PII columns exist on trial_histories
        $this->assertFalse(Schema::hasColumn('trial_histories', 'normalized_email'));
        $this->assertFalse(Schema::hasColumn('trial_histories', 'business_tin'));
        $this->assertFalse(Schema::hasColumn('trial_histories', 'business_registration_number'));
        $this->assertTrue(Schema::hasColumn('trial_histories', 'email_hash'));
        $this->assertTrue(Schema::hasColumn('trial_histories', 'tin_hash'));
        $this->assertTrue(Schema::hasColumn('trial_histories', 'reg_no_hash'));

        $regService = app(BusinessRegistrationService::class);
        $email = 'Privacy.Check.' . uniqid() . '@Example.com';
        $tin = (string) random_int(100000000, 999999999);
        $brn = 'PV-' . random_int(10000, 99999);

        $first = $regService->register([
            'name' => 'Privacy Owner',
            'email' => $email,
            'password' => 'Password123!',
            'business_name' => 'Privacy Co',
            'tin' => $tin,
            'registration_number' => $brn,
        ]);

        $record = TrialHistory::where('business_id', $first['business']->id)->firstOrFail();
        $this->assertEquals(64, strlen($record->email_hash));
        $this->assertEquals(64, strlen($record->tin_hash));
        $this->assertEquals(64, strlen($record->reg_no_hash));
        $this->assertStringNotContainsString(strtolower($email), json_encode($record->toArray()));
        $this->assertStringNotContainsString($tin, json_encode($record->toArray()));

        // 2. Re-registering with different email/TIN but normalized-equivalent BRN (lowercase, spaces instead of hyphen) blocks second trial
        $normalizedVariantBrn = strtolower(str_replace('-', ' ', $brn));
        $second = $regService->register([
            'name' => 'Variant BRN Owner',
            'email' => 'variant.brn.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => 'Variant BRN Co',
            'registration_number' => $normalizedVariantBrn,
        ]);
        $this->assertEquals('expired', $second['business']->subscription_status);
        $this->assertFalse($second['business']->isTrialActive());

        // 3. DB unique constraints reject concurrent duplicate TrialHistory inserts
        try {
            TrialHistory::create([
                'key_version' => TrialHistory::activeKeyVersion(),
                'email_hash' => TrialHistory::hashEmail($email),
                'tin_hash' => null,
                'reg_no_hash' => null,
                'trial_started_at' => now(),
                'trial_ends_at' => now()->addDays(7),
                'created_at' => now(),
            ]);
            $this->fail('Expected QueryException for duplicate email_hash.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('trial_histories_ver_email_uq', $e->getMessage());
        }
    }

    public function test_stage8_0_1_public_pricing_and_trilingual_7_day_trial_consistency(): void
    {
        foreach (['en', 'si', 'ta'] as $locale) {
            $this->withSession(['locale' => $locale])->get('/pricing')
                ->assertOk()
                ->assertSee('2,499')
                ->assertSee('25,000')
                ->assertDontSee('14-Day')
                ->assertDontSee('14-day')
                ->assertDontSee('දින 14')
                ->assertDontSee('14 நாள்');
        }

        $this->get('/terms')
            ->assertOk()
            ->assertSee('7-Day Free Trial')
            ->assertDontSee('14-day');
    }

    public function test_stage8_0_2_app_key_change_does_not_affect_trial_eligibility_and_invalid_trial_key_rejected(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $email = 'appkey.stable.' . uniqid() . '@example.com';

        $res = $regService->register([
            'name' => 'AppKey Owner',
            'email' => $email,
            'password' => 'Password123!',
            'business_name' => 'AppKey Stable Co',
        ]);
        $res['business']->update(['name' => 'Anonymized #' . $res['business']->id, 'email' => null, 'status' => 'suspended']);
        $res['user']->delete();

        $originalAppKey = config('app.key');
        try {
            // Rotate APP_KEY -> trial eligibility must still be enforced via TRIAL_ELIGIBILITY_KEY
            config(['app.key' => 'base64:' . base64_encode(random_bytes(32))]);

            $second = $regService->register([
                'name' => 'AppKey Return',
                'email' => $email,
                'password' => 'Password123!',
                'business_name' => 'AppKey Return Co',
            ]);
            $this->assertEquals('expired', $second['business']->subscription_status);
            $this->assertFalse($second['business']->isTrialActive());
        } finally {
            config(['app.key' => $originalAppKey]);
        }

        // Missing, short, or APP_KEY-matching TRIAL_ELIGIBILITY_KEY must throw RuntimeException
        $originalTrialKey = config('trial.key');
        try {
            foreach ([null, '', 'too-short-secret', $originalAppKey] as $badKey) {
                config(['trial.key' => $badKey]);
                try {
                    TrialHistory::activeKey();
                    $this->fail('Expected RuntimeException for invalid TRIAL_ELIGIBILITY_KEY.');
                } catch (RuntimeException $e) {
                    $this->assertNotEmpty($e->getMessage());
                }
            }
        } finally {
            config(['trial.key' => $originalTrialKey]);
        }
    }

    public function test_stage8_0_2_key_version_rotation_preserves_legacy_trial_eligibility(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $emailV1 = 'rotate.v1.' . uniqid() . '@example.com';

        $res1 = $regService->register([
            'name' => 'V1 Owner',
            'email' => $emailV1,
            'password' => 'Password123!',
            'business_name' => 'V1 Co',
        ]);
        $v1History = TrialHistory::where('business_id', $res1['business']->id)->firstOrFail();
        $this->assertEquals(1, $v1History->key_version);

        $res1['business']->update(['name' => 'Anonymized #' . $res1['business']->id, 'email' => null, 'status' => 'suspended']);
        $res1['user']->delete();

        $origKey = config('trial.key');
        $origVer = config('trial.key_version');
        $origLegacy = config('trial.legacy_keys');

        try {
            $newKeyV2 = 'base64:' . base64_encode(random_bytes(32));
            config([
                'trial.key_version' => 2,
                'trial.key' => $newKeyV2,
                'trial.legacy_keys' => [1 => $origKey],
            ]);

            // Returning V1 email is still blocked because V1 key is in legacy_keys
            $reReg = $regService->register([
                'name' => 'V1 Returning',
                'email' => $emailV1,
                'password' => 'Password123!',
                'business_name' => 'V1 Returning Co',
            ]);
            $this->assertEquals('expired', $reReg['business']->subscription_status);

            // Brand new user gets key_version = 2
            $fresh = $regService->register([
                'name' => 'V2 Fresh',
                'email' => 'rotate.v2.' . uniqid() . '@example.com',
                'password' => 'Password123!',
                'business_name' => 'V2 Co',
            ]);
            $this->assertEquals('trial', $fresh['business']->subscription_status);
            $v2History = TrialHistory::where('business_id', $fresh['business']->id)->firstOrFail();
            $this->assertEquals(2, $v2History->key_version);
        } finally {
            config([
                'trial.key' => $origKey,
                'trial.key_version' => $origVer,
                'trial.legacy_keys' => $origLegacy,
            ]);
        }
    }

    public function test_stage8_0_2_migration_converts_populated_plaintext_records_without_data_loss(): void
    {
        $migratedEmail = 'Legacy.User.' . uniqid() . '@Example.com';
        $migratedTin = (string) random_int(100000000, 999999999);
        $migratedBrn = 'PV-' . random_int(10000, 99999);

        $migDb = 'curtiss_tax_mig_802';
        $baseConn = config('database.connections.' . config('database.default'));
        config(['database.connections.mig_test' => array_merge($baseConn, ['database' => $migDb])]);

        DB::statement("DROP DATABASE IF EXISTS `{$migDb}`");
        DB::statement("CREATE DATABASE `{$migDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        try {
            // Run all migrations, then roll back step-by-step until Stage 8.0 plaintext schema is reached
            Artisan::call('migrate', ['--database' => 'mig_test', '--force' => true]);
            while (Schema::connection('mig_test')->hasColumn('trial_histories', 'tin_hash')) {
                Artisan::call('migrate:rollback', ['--database' => 'mig_test', '--step' => 1, '--force' => true]);
            }

            $insertedId = DB::connection('mig_test')->table('trial_histories')->insertGetId([
                'email_hash' => 'legacy-placeholder',
                'normalized_email' => strtolower(trim($migratedEmail)),
                'business_tin' => $migratedTin,
                'business_registration_number' => $migratedBrn,
                'trial_started_at' => now()->subDays(10),
                'trial_ends_at' => now()->subDays(3),
                'created_at' => now()->subDays(10),
            ]);

            Artisan::call('migrate', ['--database' => 'mig_test', '--force' => true]);

            $converted = DB::connection('mig_test')->table('trial_histories')->where('id', $insertedId)->first();
            $this->assertNotNull($converted);
            $this->assertEquals(1, $converted->key_version);
            $this->assertEquals(TrialHistory::hashEmail($migratedEmail), $converted->email_hash);
            $this->assertEquals(TrialHistory::hashTin($migratedTin), $converted->tin_hash);
            $this->assertEquals(TrialHistory::hashRegNumber($migratedBrn), $converted->reg_no_hash);
        } finally {
            DB::purge('mig_test');
            DB::statement("DROP DATABASE IF EXISTS `{$migDb}`");
        }
    }

    public function test_stage8_0_3_fresh_database_runs_all_migrations_cleanly(): void
    {
        $freshDb = 'curtiss_tax_fresh_803';
        $baseConn = config('database.connections.' . config('database.default'));
        $freshConn = array_merge($baseConn, ['database' => $freshDb]);

        DB::statement("DROP DATABASE IF EXISTS `{$freshDb}`");
        DB::statement("CREATE DATABASE `{$freshDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        config(['database.connections.fresh_test' => $freshConn]);

        try {
            $exit = Artisan::call('migrate', [
                '--database' => 'fresh_test',
                '--force' => true,
            ]);
            $this->assertEquals(0, $exit);

            $cols = Schema::connection('fresh_test')->getColumnListing('trial_histories');
            $this->assertContains('key_version', $cols);
            $this->assertContains('email_hash', $cols);
            $this->assertContains('tin_hash', $cols);
            $this->assertContains('reg_no_hash', $cols);
            $this->assertNotContains('normalized_email', $cols);
            $this->assertTrue(Schema::connection('fresh_test')->hasTable('tax_invoices'));
            $this->assertTrue(Schema::connection('fresh_test')->hasTable('business_subscriptions'));
        } finally {
            DB::purge('fresh_test');
            DB::statement("DROP DATABASE IF EXISTS `{$freshDb}`");
        }
    }

    public function test_stage8_0_3_existing_stage8_0_1_database_preserves_app_key_hashes_via_legacy_keys(): void
    {
        $oldAppKey = 'base64:' . base64_encode(random_bytes(32));
        $oldAppKeyRaw = base64_decode(substr($oldAppKey, 7));
        $legacyEmail = 'stage801.existing.' . uniqid() . '@example.com';

        // Simulate a record hashed under original Stage 8.0.1 (APP_KEY, key_version=1 after forward migration 000003)
        DB::table('trial_histories')->insert([
            'key_version' => 1,
            'email_hash' => hash_hmac('sha256', 'email:' . strtolower($legacyEmail), $oldAppKeyRaw),
            'tin_hash' => null,
            'reg_no_hash' => null,
            'trial_started_at' => now()->subDays(15),
            'trial_ends_at' => now()->subDays(8),
            'created_at' => now()->subDays(15),
        ]);

        $origKey = config('trial.key');
        $origVer = config('trial.key_version');
        $origLegacy = config('trial.legacy_keys');

        try {
            config([
                'trial.key_version' => 2,
                'trial.key' => 'base64:' . base64_encode(random_bytes(32)),
                'trial.legacy_keys' => [1 => $oldAppKey],
            ]);

            $regService = app(BusinessRegistrationService::class);
            $repeat = $regService->register([
                'name' => 'Stage 8.0.1 Existing User',
                'email' => $legacyEmail,
                'password' => 'Password123!',
                'business_name' => 'Existing Legacy Co',
            ]);

            $this->assertEquals('expired', $repeat['business']->subscription_status);
            $this->assertFalse($repeat['business']->isTrialActive());
        } finally {
            config([
                'trial.key' => $origKey,
                'trial.key_version' => $origVer,
                'trial.legacy_keys' => $origLegacy,
            ]);
        }
    }
}
