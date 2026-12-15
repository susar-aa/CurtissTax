<?php

namespace Tests\Feature;

use App\Models\BusinessSubscription;
use App\Models\SubscriptionManualAdjustment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\BusinessRegistrationService;
use App\Services\SubscriptionService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Tests\TestCase;

class ManualSubscriptionAdjustmentHardeningStage84Test extends TestCase
{
    private function createSuperAdmin(string $suffix = ''): User
    {
        return User::create([
            'name' => 'Hardening Admin ' . $suffix,
            'email' => 'hardening.admin.' . uniqid() . '@example.com',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
            'is_super_admin' => true,
        ]);
    }

    private function registerBusiness(string $prefix = 'HardenBiz'): array
    {
        return app(BusinessRegistrationService::class)->register([
            'name' => $prefix . ' Owner',
            'email' => strtolower($prefix) . '.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => $prefix . ' Pvt Ltd ' . uniqid(),
        ]);
    }

    public function test_business_plan_and_subscription_deletions_are_restricted_and_adjustment_history_is_preserved(): void
    {
        $admin = $this->createSuperAdmin('FK');
        $reg = $this->registerBusiness('RestrictFK');
        $biz = $reg['business'];

        $plan = SubscriptionPlan::create([
            'name' => 'Temp Test Plan ' . uniqid(),
            'slug' => 'temp-test-plan-' . uniqid(),
            'billing_period' => SubscriptionPlan::PERIOD_MONTHLY,
            'duration_months' => 1,
            'duration_days' => 30,
            'price_lkr' => 2499.00,
            'is_active' => true,
        ]);

        try {
            $res = app(SubscriptionService::class)->manualAdjustSubscription(
                $biz,
                $plan,
                $admin,
                'Testing FK RESTRICT retention'
            );
            $adj = $res['adjustment'];
            $sub = $res['subscription'];

            // 1. Deleting the business directly in SQL must fail (RESTRICT, not CASCADE)
            try {
                DB::table('businesses')->where('id', $biz->id)->delete();
                $this->fail('Expected QueryException when deleting business referenced by manual adjustments.');
            } catch (QueryException $e) {
                $this->assertNotNull(SubscriptionManualAdjustment::find($adj->id));
            }

            // 2. Deleting the referenced subscription plan must fail (RESTRICT)
            try {
                DB::table('subscription_plans')->where('id', $plan->id)->delete();
                $this->fail('Expected QueryException when deleting plan referenced by manual adjustments.');
            } catch (QueryException $e) {
                $this->assertNotNull(SubscriptionManualAdjustment::find($adj->id));
            }

            // 3. Deleting the referenced business_subscription must fail (RESTRICT + trigger/FK)
            try {
                DB::table('business_subscriptions')->where('id', $sub->id)->delete();
                $this->fail('Expected QueryException when deleting subscription referenced by manual adjustments.');
            } catch (QueryException $e) {
                $this->assertNotNull(SubscriptionManualAdjustment::find($adj->id));
            }
        } finally {
            $plan->update(['is_active' => false]);
        }
    }

    public function test_deleting_admin_user_retains_adjustment_with_null_fk_and_preserved_identity_snapshot(): void
    {
        $admin = $this->createSuperAdmin('Snapshot');
        $viewerAdmin = $this->createSuperAdmin('Viewer');
        $reg = $this->registerBusiness('AdminNull');
        $biz = $reg['business'];
        $monthly = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();

        $expectedAdminName = $admin->name;
        $expectedAdminEmail = $admin->email;

        $res = app(SubscriptionService::class)->manualAdjustSubscription(
            $biz,
            $monthly,
            $admin,
            'Admin deletion retention test'
        );
        $adj = $res['adjustment'];

        $this->assertSame($expectedAdminName, $adj->admin_name_snapshot);
        $this->assertSame($expectedAdminEmail, $adj->admin_email_snapshot);

        // Delete the admin user at DB level (triggers ON DELETE SET NULL on admin_user_id)
        DB::table('users')->where('id', $admin->id)->delete();

        $adj->refresh();
        $this->assertNull($adj->admin_user_id);
        $this->assertSame($expectedAdminName, $adj->admin_name_snapshot);
        $this->assertSame($expectedAdminEmail, $adj->admin_email_snapshot);
        $this->assertSame('active', $adj->new_state['subscription_status']);

        // Super Admin view still displays preserved administrator identity
        $this->actingAs($viewerAdmin)
            ->get(route('admin.businesses.subscription', $biz->id))
            ->assertStatus(200)
            ->assertSee($expectedAdminName)
            ->assertSee($expectedAdminEmail);
    }

    public function test_account_anonymization_preserves_manual_adjustment_and_state_snapshots(): void
    {
        $admin = $this->createSuperAdmin('Anon');
        $reg = $this->registerBusiness('AnonBiz');
        $owner = $reg['user'];
        $biz = $reg['business'];
        $monthly = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();

        $res = app(SubscriptionService::class)->manualAdjustSubscription(
            $biz,
            $monthly,
            $admin,
            'Before anonymization adjustment'
        );
        $adj = $res['adjustment'];
        $origPrevState = $adj->previous_state;
        $origNewState = $adj->new_state;

        // Simulate account anonymization on owner user and business PII fields
        $owner->update([
            'name' => 'Deleted User',
            'email' => 'deleted.' . uniqid() . '@anonymized.local',
            'status' => 'inactive',
        ]);
        $biz->update([
            'name' => 'Anonymized Business #' . $biz->id,
            'legal_name' => null,
            'email' => null,
            'phone' => null,
            'address' => null,
            'tin' => null,
            'brn' => null,
            'status' => 'suspended',
        ]);

        $adj->refresh();
        $this->assertSame($origPrevState, $adj->previous_state);
        $this->assertSame($origNewState, $adj->new_state);
        $this->assertSame('Before anonymization adjustment', $adj->reason);
    }

    public function test_eloquent_and_direct_database_mutations_are_blocked(): void
    {
        $admin = $this->createSuperAdmin('Immut');
        $reg = $this->registerBusiness('ImmutBiz');
        $biz = $reg['business'];
        $monthly = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();

        $res = app(SubscriptionService::class)->manualAdjustSubscription(
            $biz,
            $monthly,
            $admin,
            'Immutability trigger verification'
        );
        $adj = $res['adjustment'];

        // Eloquent model protection
        try {
            $adj->update(['reason' => 'Tampered via Eloquent']);
            $this->fail('Expected LogicException on Eloquent update.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', strtolower($e->getMessage()));
        }

        try {
            $adj->delete();
            $this->fail('Expected LogicException on Eloquent delete.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('cannot be deleted', strtolower($e->getMessage()));
        }

        // Direct query-builder / SQL protection via MariaDB BEFORE UPDATE trigger
        try {
            DB::table('subscription_manual_adjustments')
                ->where('id', $adj->id)
                ->update(['reason' => 'Tampered via Query Builder']);
            $this->fail('Expected QueryException from BEFORE UPDATE trigger.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('immutable at database level', $e->getMessage());
        }

        // Direct query-builder / SQL protection via MariaDB BEFORE DELETE trigger
        try {
            DB::table('subscription_manual_adjustments')
                ->where('id', $adj->id)
                ->delete();
            $this->fail('Expected QueryException from BEFORE DELETE trigger.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('cannot be deleted at database level', $e->getMessage());
        }

        $adj->refresh();
        $this->assertSame('Immutability trigger verification', $adj->reason);
    }

    public function test_subscription_preflight_command_passes(): void
    {
        $this->artisan('curtiss:preflight-subscriptions')
            ->assertExitCode(0);
    }
}
