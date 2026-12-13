<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BusinessSubscription;
use App\Models\SubscriptionManualAdjustment;
use App\Models\SubscriptionPaymentReceipt;
use App\Models\SubscriptionPaymentRequest;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\BusinessRegistrationService;
use App\Services\SubscriptionService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class ManualSubscriptionAdjustmentStage84Test extends TestCase
{
    private function createSuperAdmin(): User
    {
        return User::create([
            'name' => 'Manual Adj Admin',
            'email' => 'manual.adj.admin.' . uniqid() . '@example.com',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
            'is_super_admin' => true,
        ]);
    }

    private function registerBusiness(string $prefix = 'ManualAdj'): array
    {
        return app(BusinessRegistrationService::class)->register([
            'name' => $prefix . ' Owner',
            'email' => strtolower($prefix) . '.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => $prefix . ' Enterprises ' . uniqid(),
        ]);
    }

    public function test_admin_can_view_and_search_business_subscriptions_and_non_admin_is_blocked(): void
    {
        $admin = $this->createSuperAdmin();
        $reg = $this->registerBusiness('SearchBiz');
        $owner = $reg['user'];
        $biz = $reg['business'];
        $monthly = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();

        // Ordinary business user must receive 403 on all manual adjustment routes
        $this->actingAs($owner)
            ->get(route('admin.businesses.subscription', $biz->id))
            ->assertStatus(403);

        $this->actingAs($owner)
            ->post(route('admin.businesses.subscription.adjust', $biz->id), [
                'subscription_plan_id' => $monthly->id,
                'reason' => 'Unauthorized attempt',
            ])
            ->assertStatus(403);

        // Super Admin can search business and open its subscription page
        $this->actingAs($admin)
            ->get(route('admin.businesses.index', ['search' => $biz->name]))
            ->assertStatus(200)
            ->assertSee($biz->name)
            ->assertSee(route('admin.businesses.subscription', $biz->id));

        $this->actingAs($admin)
            ->get(route('admin.businesses.subscription', $biz->id))
            ->assertStatus(200)
            ->assertSee($biz->name);
    }

    public function test_manual_activation_early_renewal_and_post_expiry_renewal_follow_period_rules_without_fake_payments(): void
    {
        $admin = $this->createSuperAdmin();
        $reg = $this->registerBusiness('Periods');
        $biz = $reg['business'];

        $monthly = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();
        $yearly = SubscriptionPlan::where('slug', 'yearly')->firstOrFail();
        $service = app(SubscriptionService::class);

        $initialPaymentRequestsCount = SubscriptionPaymentRequest::where('business_id', $biz->id)->count();
        $initialReceiptsCount = SubscriptionPaymentReceipt::where('business_id', $biz->id)->count();

        // 1. New manual activation from trial -> starts on effective date, +1 calendar month
        $t1 = Carbon::create(2026, 12, 12, 10, 0, 0, config('app.timezone'));
        $res1 = $service->manualAdjustSubscription($biz, $monthly, $admin, 'Bank transfer verified offline', $t1);

        $sub1 = $res1['subscription'];
        $adj1 = $res1['adjustment'];

        $this->assertSame('manual_activation', $adj1->action_type);
        $this->assertSame('active', $sub1->status);
        $this->assertTrue($sub1->starts_at->equalTo($t1));
        $this->assertTrue($sub1->ends_at->equalTo($t1->copy()->addMonthsNoOverflow(1)));
        $this->assertSame('trial', $adj1->previous_state['subscription_status']);
        $this->assertSame('active', $adj1->new_state['subscription_status']);

        $biz->refresh();
        $this->assertSame('active', $biz->subscription_status);
        $this->assertSame($monthly->id, $biz->current_plan_id);
        $this->assertSame($sub1->id, BusinessSubscription::where('business_id', $biz->id)->latest('id')->value('id'));

        // 2. Early renewal while active -> starts from current ends_at, +12 calendar months
        $t2 = $t1->copy()->addDays(5);
        $res2 = $service->manualAdjustSubscription($biz, $yearly, $admin, 'Annual upgrade via direct deposit', $t2);

        $sub2 = $res2['subscription'];
        $adj2 = $res2['adjustment'];

        $this->assertSame('manual_early_renewal', $adj2->action_type);
        $this->assertSame('active', $sub2->status);
        $this->assertTrue($sub2->starts_at->equalTo($sub1->ends_at));
        $this->assertTrue($sub2->ends_at->equalTo($sub1->ends_at->copy()->addMonthsNoOverflow(12)));

        // 3. Post-expiry renewal -> expire first, then renew -> starts from effectiveAt (today)
        $service->expireSubscription($biz->fresh());
        $t3 = $sub2->ends_at->copy()->addDays(10);
        $res3 = $service->manualAdjustSubscription($biz->fresh(), $monthly, $admin, 'Post-expiry reactivation by admin', $t3);

        $sub3 = $res3['subscription'];
        $adj3 = $res3['adjustment'];

        $this->assertSame('manual_post_expiry_renewal', $adj3->action_type);
        $this->assertSame('active', $sub3->status);
        $this->assertTrue($sub3->starts_at->equalTo($t3));
        $this->assertTrue($sub3->ends_at->equalTo($t3->copy()->addMonthsNoOverflow(1)));

        // No fake payment requests or receipts created
        $this->assertSame($initialPaymentRequestsCount, SubscriptionPaymentRequest::where('business_id', $biz->id)->count());
        $this->assertSame($initialReceiptsCount, SubscriptionPaymentReceipt::where('business_id', $biz->id)->count());

        // Audit log recorded
        $audit = AuditLog::where('business_id', $biz->id)
            ->where('event', 'subscription_manual_adjustment')
            ->latest('id')
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame($admin->id, $audit->user_id);
    }

    public function test_mandatory_reason_and_invalid_plan_validation(): void
    {
        $admin = $this->createSuperAdmin();
        $reg = $this->registerBusiness('Validation');
        $biz = $reg['business'];

        $monthly = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();
        $trialPlan = SubscriptionPlan::where('slug', 'free-trial')->firstOrFail();
        $inactivePlan = SubscriptionPlan::create([
            'name' => 'Inactive Custom Plan ' . uniqid(),
            'slug' => 'inactive-custom-' . uniqid(),
            'billing_period' => 'monthly',
            'duration_months' => 1,
            'price_lkr' => 1999.00,
            'is_active' => false,
        ]);

        $service = app(SubscriptionService::class);

        // Empty/short reason via HTTP
        $this->actingAs($admin)
            ->post(route('admin.businesses.subscription.adjust', $biz->id), [
                'subscription_plan_id' => $monthly->id,
                'reason' => 'no',
            ])
            ->assertSessionHasErrors('reason');

        // Empty reason via service
        $this->expectException(InvalidArgumentException::class);
        try {
            $service->manualAdjustSubscription($biz, $monthly, $admin, '  ');
        } finally {
            // Trial plan rejected by service
            try {
                $service->manualAdjustSubscription($biz, $trialPlan, $admin, 'Valid reason here');
                $this->fail('Expected DomainException for trial plan.');
            } catch (DomainException $e) {
                $this->assertStringContainsString('Monthly or Yearly', $e->getMessage());
            }

            // Inactive plan rejected by service
            try {
                $service->manualAdjustSubscription($biz, $inactivePlan, $admin, 'Valid reason here');
                $this->fail('Expected DomainException for inactive plan.');
            } catch (DomainException $e) {
                $this->assertStringContainsString('active', strtolower($e->getMessage()));
            }
        }
    }

    public function test_transaction_rollback_on_failure_and_adjustment_immutability(): void
    {
        $admin = $this->createSuperAdmin();
        $reg = $this->registerBusiness('Rollback');
        $biz = $reg['business'];
        $monthly = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();
        $service = app(SubscriptionService::class);

        $beforeSubCount = BusinessSubscription::where('business_id', $biz->id)->count();
        $beforeAdjCount = SubscriptionManualAdjustment::where('business_id', $biz->id)->count();
        $beforeStatus = $biz->subscription_status;

        // Force failure during AuditLog creation inside the transaction
        AuditLog::creating(function (AuditLog $log) {
            if ($log->event === 'subscription_manual_adjustment') {
                throw new RuntimeException('Simulated audit log failure');
            }
        });

        try {
            $service->manualAdjustSubscription($biz, $monthly, $admin, 'Should roll back cleanly');
            $this->fail('Expected RuntimeException to trigger rollback.');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulated audit log failure', $e->getMessage());
        } finally {
            AuditLog::flushEventListeners();
        }

        $biz->refresh();
        $this->assertSame($beforeStatus, $biz->subscription_status);
        $this->assertSame($beforeSubCount, BusinessSubscription::where('business_id', $biz->id)->count());
        $this->assertSame($beforeAdjCount, SubscriptionManualAdjustment::where('business_id', $biz->id)->count());

        // Now perform a valid adjustment via HTTP and verify immutability of the adjustment record
        $this->actingAs($admin)
            ->post(route('admin.businesses.subscription.adjust', $biz->id), [
                'subscription_plan_id' => $monthly->id,
                'reason' => 'Confirmed manual activation via HTTP',
            ])
            ->assertRedirect(route('admin.businesses.subscription', $biz->id))
            ->assertSessionHas('success');

        $adjustment = SubscriptionManualAdjustment::where('business_id', $biz->id)->latest('id')->firstOrFail();

        try {
            $adjustment->update(['reason' => 'Tampered reason']);
            $this->fail('Expected LogicException when updating immutable adjustment.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', strtolower($e->getMessage()));
        }

        $this->expectException(LogicException::class);
        $adjustment->delete();
    }
}
