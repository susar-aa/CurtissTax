<?php

namespace Tests\Feature;

use App\Contracts\WhatsAppNotificationAdapter;
use App\Models\BusinessSubscription;
use App\Models\PlatformBankAccount;
use App\Models\SubscriptionNotificationEvent;
use App\Models\SubscriptionPaymentRequest;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\BusinessRegistrationService;
use App\Services\SubscriptionLifecycleService;
use App\Services\SubscriptionPaymentService;
use App\Services\SubscriptionService;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class SubscriptionLifecycleStage85Test extends TestCase
{
    private function registerBusiness(string $prefix = 'Lifecycle'): array
    {
        return app(BusinessRegistrationService::class)->register([
            'name' => $prefix . ' Owner',
            'email' => strtolower($prefix) . '.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => $prefix . ' Co ' . uniqid(),
        ]);
    }

    private function createSuperAdmin(): User
    {
        return User::create([
            'name' => 'Lifecycle Admin',
            'email' => 'lifecycle.admin.' . uniqid() . '@example.com',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
            'is_super_admin' => true,
        ]);
    }

    public function test_reminder_milestones_and_duplicate_prevention_for_trial_and_paid(): void
    {
        $admin = $this->createSuperAdmin();
        $trialReg = $this->registerBusiness('TrialMile');
        $trialSub = BusinessSubscription::where('business_id', $trialReg['business']->id)->latest('id')->firstOrFail();

        $paidReg = $this->registerBusiness('PaidMile');
        $monthly = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();
        $paidRes = app(SubscriptionService::class)->manualAdjustSubscription(
            $paidReg['business'],
            $monthly,
            $admin,
            'Paid milestone test',
            Carbon::create(2026, 12, 1, 9, 0, 0)
        );
        $paidSub = $paidRes['subscription'];

        $service = app(SubscriptionLifecycleService::class);

        // 1. Trial milestones in chronological order (3 days before, 1 day before, on expiry date)
        $trial3d = $trialSub->trial_ends_at->copy()->subDays(3)->setTime(10, 0);
        $service->processLifecycle($trial3d);
        $service->processLifecycle($trial3d->copy()->addHours(2)); // Repeat run

        $this->assertSame(1, SubscriptionNotificationEvent::where('business_subscription_id', $trialSub->id)
            ->where('event_type', SubscriptionNotificationEvent::EVENT_TRIAL_EXPIRY_REMINDER)
            ->where('milestone', SubscriptionNotificationEvent::MILESTONE_3_DAYS_BEFORE)
            ->count());

        $trial1d = $trialSub->trial_ends_at->copy()->subDay()->setTime(10, 0);
        $service->processLifecycle($trial1d);
        $service->processLifecycle($trial1d->copy()->addHours(2));

        $this->assertSame(1, SubscriptionNotificationEvent::where('business_subscription_id', $trialSub->id)
            ->where('event_type', SubscriptionNotificationEvent::EVENT_TRIAL_EXPIRY_REMINDER)
            ->where('milestone', SubscriptionNotificationEvent::MILESTONE_1_DAY_BEFORE)
            ->count());

        $trial0d = $trialSub->trial_ends_at->copy()->subMinutes(30);
        $service->processLifecycle($trial0d);
        $service->processLifecycle($trial0d->copy()->addMinutes(10));

        $this->assertSame(1, SubscriptionNotificationEvent::where('business_subscription_id', $trialSub->id)
            ->where('event_type', SubscriptionNotificationEvent::EVENT_TRIAL_EXPIRY_REMINDER)
            ->where('milestone', SubscriptionNotificationEvent::MILESTONE_ON_EXPIRY_DATE)
            ->count());

        // 2. Paid milestones in chronological order (3 days before, 1 day before, on expiry date)
        $paid3d = $paidSub->ends_at->copy()->subDays(3)->setTime(10, 0);
        $service->processLifecycle($paid3d);
        $service->processLifecycle($paid3d->copy()->addHours(2)); // Repeat run

        $this->assertSame(1, SubscriptionNotificationEvent::where('business_subscription_id', $paidSub->id)
            ->where('event_type', SubscriptionNotificationEvent::EVENT_PAID_RENEWAL_REMINDER)
            ->where('milestone', SubscriptionNotificationEvent::MILESTONE_3_DAYS_BEFORE)
            ->count());

        $paid1d = $paidSub->ends_at->copy()->subDay()->setTime(10, 0);
        $service->processLifecycle($paid1d);
        $service->processLifecycle($paid1d->copy()->addHours(2));

        $this->assertSame(1, SubscriptionNotificationEvent::where('business_subscription_id', $paidSub->id)
            ->where('event_type', SubscriptionNotificationEvent::EVENT_PAID_RENEWAL_REMINDER)
            ->where('milestone', SubscriptionNotificationEvent::MILESTONE_1_DAY_BEFORE)
            ->count());

        $paid0d = $paidSub->ends_at->copy()->subMinutes(30);
        $service->processLifecycle($paid0d);
        $service->processLifecycle($paid0d->copy()->addMinutes(10));

        $this->assertSame(1, SubscriptionNotificationEvent::where('business_subscription_id', $paidSub->id)
            ->where('event_type', SubscriptionNotificationEvent::EVENT_PAID_RENEWAL_REMINDER)
            ->where('milestone', SubscriptionNotificationEvent::MILESTONE_ON_EXPIRY_DATE)
            ->count());
    }

    public function test_trial_and_paid_expiry_block_business_access_without_auto_renewing_or_activating_pending_payments(): void
    {
        $admin = $this->createSuperAdmin();

        // Trial business with a pending payment request
        $trialReg = $this->registerBusiness('TrialExp');
        $trialOwner = $trialReg['user'];
        $trialBiz = $trialReg['business'];
        $trialSub = BusinessSubscription::where('business_id', $trialBiz->id)->latest('id')->firstOrFail();

        $monthly = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();
        $bank = PlatformBankAccount::create([
            'bank_name' => 'Lifecycle Bank ' . uniqid(),
            'account_holder_name' => 'CurtissTax',
            'account_number' => '800' . random_int(1000000, 9999999),
            'branch_name' => 'Colombo',
            'is_active' => true,
        ]);
        $pdf = UploadedFile::fake()->createWithContent('receipt.pdf', "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n");
        $pendingReq = app(SubscriptionPaymentService::class)->submitNewRequest($trialBiz, $trialOwner, $monthly->id, $bank->id, $pdf);

        // Paid business
        $paidReg = $this->registerBusiness('PaidExp');
        $paidOwner = $paidReg['user'];
        $paidBiz = $paidReg['business'];
        $paidRes = app(SubscriptionService::class)->manualAdjustSubscription(
            $paidBiz,
            $monthly,
            $admin,
            'Paid expiry test',
            Carbon::now()->subMonths(2)
        );
        $paidSub = $paidRes['subscription'];

        // Run lifecycle after both have expired
        $future = $trialSub->trial_ends_at->copy()->addMinutes(5);
        app(SubscriptionLifecycleService::class)->processLifecycle($future, 2);

        $trialSub->refresh();
        $trialBiz->refresh();
        $pendingReq->refresh();
        $paidSub->refresh();
        $paidBiz->refresh();

        $this->assertSame('expired', $trialSub->status);
        $this->assertSame('expired', $trialBiz->subscription_status);
        $this->assertSame(SubscriptionPaymentRequest::STATUS_PENDING, $pendingReq->status);

        $this->assertSame('expired', $paidSub->status);
        $this->assertSame('expired', $paidBiz->subscription_status);

        // Verify expired access restrictions: business modules blocked, subscription & logout allowed
        $this->actingAs($trialOwner)->get(route('app.dashboard'))->assertRedirect(route('app.subscription.index'));
        $this->actingAs($trialOwner)->get(route('app.customers.index'))->assertRedirect(route('app.subscription.index'));
        $this->actingAs($trialOwner)->get(route('app.subscription.index'))->assertStatus(200);

        $this->actingAs($paidOwner)->get(route('app.dashboard'))->assertRedirect(route('app.subscription.index'));
        $this->actingAs($paidOwner)->get(route('app.subscription.index'))->assertStatus(200);
        $this->actingAs($paidOwner)->post(route('logout'))->assertRedirect(route('login'));
    }

    public function test_notification_adapter_failure_does_not_rollback_expiry_and_supports_retry(): void
    {
        $reg = $this->registerBusiness('FailAdapter');
        $biz = $reg['business'];
        $sub = BusinessSubscription::where('business_id', $biz->id)->latest('id')->firstOrFail();

        // Bind a failing WhatsApp adapter
        app()->instance(WhatsAppNotificationAdapter::class, new class implements WhatsAppNotificationAdapter {
            public function send(SubscriptionNotificationEvent $event): array
            {
                throw new RuntimeException('WhatsApp Cloud API timeout');
            }
        });

        $lifecycle = app(SubscriptionLifecycleService::class);
        $afterExpiry = $sub->trial_ends_at->copy()->addMinute();

        $lifecycle->processLifecycle($afterExpiry);
        $dispatchStats = $lifecycle->dispatchPendingNotifications($afterExpiry);

        $sub->refresh();
        $biz->refresh();

        // Expiry must remain committed even when notification dispatch fails
        $this->assertSame('expired', $sub->status);
        $this->assertSame('expired', $biz->subscription_status);
        $this->assertGreaterThanOrEqual(1, $dispatchStats['failed']);

        $event = SubscriptionNotificationEvent::where('business_subscription_id', $sub->id)
            ->where('event_type', SubscriptionNotificationEvent::EVENT_TRIAL_EXPIRED)
            ->firstOrFail();

        $this->assertSame(SubscriptionNotificationEvent::STATUS_FAILED, $event->status);
        $this->assertSame(1, $event->attempts);
        $this->assertSame('WhatsApp Cloud API timeout', $event->last_error);
        $this->assertNotNull($event->next_retry_at);

        // Now bind a succeeding WhatsApp adapter and run after next_retry_at
        app()->instance(WhatsAppNotificationAdapter::class, new class implements WhatsAppNotificationAdapter {
            public function send(SubscriptionNotificationEvent $event): array
            {
                return ['status' => SubscriptionNotificationEvent::STATUS_SENT, 'error' => null];
            }
        });

        $retryTime = $event->next_retry_at->copy()->addMinute();
        app(SubscriptionLifecycleService::class)->dispatchPendingNotifications($retryTime);

        $event->refresh();
        $this->assertSame(SubscriptionNotificationEvent::STATUS_SENT, $event->status);
        $this->assertSame(2, $event->attempts);
        $this->assertNull($event->last_error);
        $this->assertNotNull($event->sent_at);
    }

    public function test_artisan_commands_and_shared_hosting_scheduler_registration(): void
    {
        $this->artisan('subscriptions:process-lifecycle', ['--chunk' => 10])->assertExitCode(0);
        $this->artisan('subscriptions:process-lifecycle', ['--chunk' => 10])->assertExitCode(0);
        $this->artisan('subscriptions:dispatch-notifications', ['--chunk' => 10])->assertExitCode(0);

        $schedule = app(Schedule::class);
        $commands = collect($schedule->events())->map(fn ($event) => $event->command)->implode("\n");

        $this->assertStringContainsString('subscriptions:process-lifecycle', $commands);
        $this->assertStringContainsString('subscriptions:dispatch-notifications', $commands);
    }

    public function test_deferred_adapter_does_not_mark_sent_or_increment_attempts_and_allows_later_delivery(): void
    {
        $reg = $this->registerBusiness('DeferBiz');
        $biz = $reg['business'];
        $biz->update(['phone' => '+94771234567']);
        $sub = BusinessSubscription::where('business_id', $biz->id)->latest('id')->firstOrFail();

        $lifecycle = app(SubscriptionLifecycleService::class);
        $reminderTime = $sub->trial_ends_at->copy()->subDays(3)->setTime(10, 0);

        $lifecycle->processLifecycle($reminderTime);

        // Default DeferredOfficialWhatsAppAdapter runs twice
        $stats1 = $lifecycle->dispatchPendingNotifications($reminderTime);
        $stats2 = $lifecycle->dispatchPendingNotifications($reminderTime->copy()->addMinutes(15));

        $this->assertGreaterThanOrEqual(1, $stats1['deferred']);
        $this->assertSame(0, $stats1['sent']);
        $this->assertSame(0, $stats2['sent']);

        $event = SubscriptionNotificationEvent::where('business_subscription_id', $sub->id)
            ->where('event_type', SubscriptionNotificationEvent::EVENT_TRIAL_EXPIRY_REMINDER)
            ->where('milestone', SubscriptionNotificationEvent::MILESTONE_3_DAYS_BEFORE)
            ->firstOrFail();

        $this->assertSame(SubscriptionNotificationEvent::STATUS_DEFERRED, $event->status);
        $this->assertSame(0, $event->attempts);
        $this->assertNull($event->sent_at);
        $this->assertSame('+94771234567', $event->recipient);
        $this->assertSame($biz->id, $event->payload['business_id']);
        $this->assertStringContainsString('not configured', strtolower((string) $event->last_error));

        // Now configure a real official WhatsApp adapter and dispatch again
        $sentIds = [];
        app()->instance(WhatsAppNotificationAdapter::class, new class($sentIds) implements WhatsAppNotificationAdapter {
            private array $sentIds;
            public function __construct(array &$sentIds) { $this->sentIds = &$sentIds; }
            public function send(SubscriptionNotificationEvent $event): array
            {
                $this->sentIds[] = $event->id;
                return ['status' => SubscriptionNotificationEvent::STATUS_SENT, 'error' => null];
            }
        });

        $deliveryTime = $reminderTime->copy()->addMinutes(30);
        app(SubscriptionLifecycleService::class)->dispatchPendingNotifications($deliveryTime);

        // Re-running lifecycle & dispatch must not create duplicates or re-send already sent event
        app(SubscriptionLifecycleService::class)->processLifecycle($deliveryTime);
        app(SubscriptionLifecycleService::class)->dispatchPendingNotifications($deliveryTime->copy()->addMinutes(15));

        $event->refresh();
        $this->assertSame(SubscriptionNotificationEvent::STATUS_SENT, $event->status);
        $this->assertSame(1, $event->attempts);
        $this->assertNotNull($event->sent_at);
        $this->assertCount(1, array_filter($sentIds, fn ($id) => $id === $event->id));
        $this->assertSame(1, SubscriptionNotificationEvent::where('business_subscription_id', $sub->id)
            ->where('event_type', SubscriptionNotificationEvent::EVENT_TRIAL_EXPIRY_REMINDER)
            ->where('milestone', SubscriptionNotificationEvent::MILESTONE_3_DAYS_BEFORE)
            ->count());
    }

    public function test_genuine_failures_apply_backoff_and_stop_at_max_attempts(): void
    {
        $reg = $this->registerBusiness('RetryMax');
        $biz = $reg['business'];
        $sub = BusinessSubscription::where('business_id', $biz->id)->latest('id')->firstOrFail();

        app()->instance(WhatsAppNotificationAdapter::class, new class implements WhatsAppNotificationAdapter {
            public function send(SubscriptionNotificationEvent $event): array
            {
                return ['status' => SubscriptionNotificationEvent::STATUS_FAILED, 'error' => 'HTTP 502 Bad Gateway'];
            }
        });

        $t0 = $sub->trial_ends_at->copy()->subDay()->setTime(9, 0);
        app(SubscriptionLifecycleService::class)->processLifecycle($t0);

        $event = SubscriptionNotificationEvent::where('business_subscription_id', $sub->id)
            ->where('event_type', SubscriptionNotificationEvent::EVENT_TRIAL_EXPIRY_REMINDER)
            ->where('milestone', SubscriptionNotificationEvent::MILESTONE_1_DAY_BEFORE)
            ->firstOrFail();

        // Attempt 1 -> failed, backoff +15m
        app(SubscriptionLifecycleService::class)->dispatchPendingNotifications($t0);
        $event->refresh();
        $this->assertSame(SubscriptionNotificationEvent::STATUS_FAILED, $event->status);
        $this->assertSame(1, $event->attempts);
        $this->assertSame('HTTP 502 Bad Gateway', $event->last_error);
        $this->assertTrue($event->next_retry_at->equalTo($t0->copy()->addMinutes(15)));

        // Calling before next_retry_at must NOT retry early
        app(SubscriptionLifecycleService::class)->dispatchPendingNotifications($t0->copy()->addMinutes(5));
        $event->refresh();
        $this->assertSame(1, $event->attempts);

        // Attempt 2 -> failed, backoff +30m
        $t2 = $t0->copy()->addMinutes(15);
        app(SubscriptionLifecycleService::class)->dispatchPendingNotifications($t2);
        $event->refresh();
        $this->assertSame(SubscriptionNotificationEvent::STATUS_FAILED, $event->status);
        $this->assertSame(2, $event->attempts);
        $this->assertTrue($event->next_retry_at->equalTo($t2->copy()->addMinutes(30)));

        // Attempt 3 (max_attempts = 3) -> permanently_failed, no further retries
        $t3 = $t2->copy()->addMinutes(30);
        app(SubscriptionLifecycleService::class)->dispatchPendingNotifications($t3);
        $event->refresh();
        $this->assertSame(SubscriptionNotificationEvent::STATUS_PERMANENTLY_FAILED, $event->status);
        $this->assertSame(3, $event->attempts);
        $this->assertNull($event->next_retry_at);

        // Further dispatches do not retry permanently_failed event
        app(SubscriptionLifecycleService::class)->dispatchPendingNotifications($t3->copy()->addHour());
        $event->refresh();
        $this->assertSame(3, $event->attempts);
    }
}
