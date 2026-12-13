<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BusinessSubscription;
use App\Models\PlatformBankAccount;
use App\Models\SubscriptionPaymentRequest;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\BusinessRegistrationService;
use App\Services\SubscriptionPaymentService;
use App\Services\SubscriptionService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class PaymentVerificationStage83Test extends TestCase
{
    private function createSuperAdmin(): User
    {
        return User::create([
            'name' => 'Verify Super Admin',
            'email' => 'verify.admin.' . uniqid() . '@example.com',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
            'is_super_admin' => true,
        ]);
    }

    private function createActiveBank(): PlatformBankAccount
    {
        return PlatformBankAccount::create([
            'bank_name' => 'HNB ' . uniqid(),
            'account_holder_name' => 'CurtissTax (Pvt) Ltd',
            'account_number' => '500' . random_int(1000000, 9999999),
            'branch_name' => 'Colombo 01',
            'is_active' => true,
        ]);
    }

    private function fakePdf(string $name = 'slip.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n");
    }

    public function test_admin_listing_filters_search_receipt_download_and_authorization(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $paymentService = app(SubscriptionPaymentService::class);

        $res = $regService->register([
            'name' => 'Search Owner',
            'email' => 'search.pay.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => 'Lanka Unique Traders ' . uniqid(),
        ]);
        $owner = $res['user'];
        $biz = $res['business'];

        $monthlyPlan = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();
        $bank = $this->createActiveBank();

        $req = $paymentService->submitNewRequest($biz, $owner, $monthlyPlan->id, $bank->id, $this->fakePdf());
        $receipt = $req->receipts()->firstOrFail();

        // Business user gets 403 on all admin payment endpoints
        $this->actingAs($owner)->get(route('admin.subscription-payments.index'))->assertStatus(403);
        $this->actingAs($owner)->get(route('admin.subscription-payments.show', $req->id))->assertStatus(403);
        $this->actingAs($owner)->post(route('admin.subscription-payments.approve', $req->id))->assertStatus(403);
        $this->actingAs($owner)->post(route('admin.subscription-payments.reject', $req->id), ['rejection_reason' => 'No'])->assertStatus(403);
        $this->actingAs($owner)->get(route('admin.subscription-payments.receipts.show', $receipt->id))->assertStatus(403);

        // Super Admin can search, filter, view details, and download receipt
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin)
            ->get(route('admin.subscription-payments.index', ['status' => 'pending', 'search' => $biz->name]))
            ->assertOk()
            ->assertSee($biz->name)
            ->assertSee('2,499.00');

        $this->actingAs($admin)
            ->get(route('admin.subscription-payments.show', $req->id))
            ->assertOk()
            ->assertSee($bank->account_number)
            ->assertSee('Version 1');

        $dl = $this->actingAs($admin)->get(route('admin.subscription-payments.receipts.show', $receipt->id));
        $dl->assertOk();
        $this->assertStringContainsString('application/pdf', $dl->headers->get('Content-Type'));
    }

    public function test_approval_activates_subscription_with_snapshot_and_handles_early_and_post_expiry_renewals(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $paymentService = app(SubscriptionPaymentService::class);
        $subService = app(SubscriptionService::class);
        $admin = $this->createSuperAdmin();
        $bank = $this->createActiveBank();

        $monthlyPlan = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();
        $yearlyPlan = SubscriptionPlan::where('slug', 'yearly')->firstOrFail();

        $res = $regService->register([
            'name' => 'Approve Owner',
            'email' => 'approve.pay.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => 'Approve Co',
        ]);
        $owner = $res['user'];
        $biz = $res['business'];

        // 1. Initial Monthly approval (even if plan price changes after submission, snapshot 2499.00 is used)
        $req1 = $paymentService->submitNewRequest($biz, $owner, $monthlyPlan->id, $bank->id, $this->fakePdf());
        $monthlyPlan->update(['price_lkr' => 3500.00]);

        Carbon::setTestNow(Carbon::parse('2026-03-10 10:00:00'));
        try {
            $this->actingAs($admin)->post(route('admin.subscription-payments.approve', $req1->id))
                ->assertRedirect(route('admin.subscription-payments.show', $req1->id));

            $req1->refresh();
            $biz->refresh();
            $sub1 = $biz->latestSubscription()->firstOrFail();

            $this->assertEquals('approved', $req1->status);
            $this->assertEquals($admin->id, $req1->reviewed_by_user_id);
            $this->assertEquals('active', $biz->subscription_status);
            $this->assertEquals('2499.00', $sub1->price_snapshot);
            $this->assertEquals('2026-03-10 10:00:00', $sub1->starts_at->format('Y-m-d H:i:s'));
            $this->assertEquals('2026-04-10 10:00:00', $sub1->ends_at->format('Y-m-d H:i:s'));
        } finally {
            Carbon::setTestNow();
            $monthlyPlan->update(['price_lkr' => 2499.00]);
        }

        // Duplicate approval or rejecting an approved request is blocked
        $this->actingAs($admin)->post(route('admin.subscription-payments.approve', $req1->id))
            ->assertSessionHasErrors('payment');
        $this->actingAs($admin)->post(route('admin.subscription-payments.reject', $req1->id), [
            'rejection_reason' => 'Too late',
        ])->assertSessionHasErrors('payment');

        // Snapshot & approved model immutability check
        try {
            $req1->update(['price_snapshot_lkr' => 1.00]);
            $this->fail('Expected LogicException when modifying approved payment request.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', strtolower($e->getMessage()));
        }

        // 2. Early renewal (submitted & approved 2026-04-01 while sub1 ends 2026-04-10 -> starts 2026-04-10, +12 mos = 2027-04-10)
        $req2 = $paymentService->submitNewRequest($biz, $owner, $yearlyPlan->id, $bank->id, $this->fakePdf());
        Carbon::setTestNow(Carbon::parse('2026-04-01 09:00:00'));
        try {
            $this->actingAs($admin)->post(route('admin.subscription-payments.approve', $req2->id))
                ->assertRedirect(route('admin.subscription-payments.show', $req2->id));

            $sub2 = $biz->latestSubscription()->firstOrFail();
            $this->assertEquals('early_renewal', $sub2->renewal_type);
            $this->assertEquals('2026-04-10 10:00:00', $sub2->starts_at->format('Y-m-d H:i:s'));
            $this->assertEquals('2027-04-10 10:00:00', $sub2->ends_at->format('Y-m-d H:i:s'));
            $this->assertEquals('25000.00', $sub2->price_snapshot);
        } finally {
            Carbon::setTestNow();
        }

        // 3. Post-expiry renewal (expire first, approve on 2027-05-01 -> starts 2027-05-01)
        $subService->expireSubscription($biz);
        $req3 = $paymentService->submitNewRequest($biz, $owner, $monthlyPlan->id, $bank->id, $this->fakePdf());
        Carbon::setTestNow(Carbon::parse('2027-05-01 11:00:00'));
        try {
            $this->actingAs($admin)->post(route('admin.subscription-payments.approve', $req3->id))
                ->assertRedirect(route('admin.subscription-payments.show', $req3->id));

            $sub3 = $biz->latestSubscription()->firstOrFail();
            $this->assertEquals('post_expiry_renewal', $sub3->renewal_type);
            $this->assertEquals('2027-05-01 11:00:00', $sub3->starts_at->format('Y-m-d H:i:s'));
            $this->assertEquals('2027-06-01 11:00:00', $sub3->ends_at->format('Y-m-d H:i:s'));
        } finally {
            Carbon::setTestNow();
        }

        $this->assertEquals(3, AuditLog::where('business_id', $biz->id)->where('event', 'subscription_payment_approved')->count());
    }

    public function test_rejection_requires_reason_blocks_direct_approval_and_allows_resubmission(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $paymentService = app(SubscriptionPaymentService::class);
        $subService = app(SubscriptionService::class);
        $admin = $this->createSuperAdmin();
        $bank = $this->createActiveBank();
        $monthlyPlan = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();

        $res = $regService->register([
            'name' => 'Reject Owner',
            'email' => 'reject.pay.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => 'Reject Co',
        ]);
        $owner = $res['user'];
        $biz = $res['business'];
        $subService->expireSubscription($biz);

        $req = $paymentService->submitNewRequest($biz, $owner, $monthlyPlan->id, $bank->id, $this->fakePdf('v1.pdf'));

        // Empty rejection reason fails validation
        $this->actingAs($admin)->post(route('admin.subscription-payments.reject', $req->id), [
            'rejection_reason' => '',
        ])->assertSessionHasErrors('rejection_reason');

        // Reject with reason
        $this->actingAs($admin)->post(route('admin.subscription-payments.reject', $req->id), [
            'rejection_reason' => 'Transfer receipt amount is illegible.',
        ])->assertRedirect(route('admin.subscription-payments.show', $req->id));

        $req->refresh();
        $biz->refresh();
        $this->assertEquals('rejected', $req->status);
        $this->assertEquals('Transfer receipt amount is illegible.', $req->rejection_reason);
        $this->assertEquals('expired', $biz->subscription_status);

        // Rejected request CANNOT be approved directly without customer resubmission
        $this->actingAs($admin)->post(route('admin.subscription-payments.approve', $req->id))
            ->assertSessionHasErrors('payment');

        // Customer resubmits corrected receipt (v2) -> now pending -> Admin approves -> both v1 and v2 preserved
        $paymentService->resubmitReceipt($req, $biz, $owner, $this->fakePdf('v2.pdf'));
        $this->actingAs($admin)->post(route('admin.subscription-payments.approve', $req->id))
            ->assertRedirect(route('admin.subscription-payments.show', $req->id));

        $req->refresh();
        $biz->refresh();
        $this->assertEquals('approved', $req->status);
        $this->assertEquals('active', $biz->subscription_status);
        $this->assertCount(2, $req->receipts);
    }

    public function test_failed_subscription_activation_rolls_back_payment_approval_atomically(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $paymentService = app(SubscriptionPaymentService::class);
        $admin = $this->createSuperAdmin();
        $bank = $this->createActiveBank();
        $monthlyPlan = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();

        $res = $regService->register([
            'name' => 'Rollback Owner',
            'email' => 'rollback.pay.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => 'Rollback Co',
        ]);
        $owner = $res['user'];
        $biz = $res['business'];

        $req = $paymentService->submitNewRequest($biz, $owner, $monthlyPlan->id, $bank->id, $this->fakePdf());

        $failingSubService = new class extends SubscriptionService {
            public function activatePlan(...$args): BusinessSubscription
            {
                throw new RuntimeException('Simulated activation failure');
            }
        };

        try {
            $paymentService->approveRequest($req, $admin, $failingSubService);
            $this->fail('Expected RuntimeException from failing activation.');
        } catch (RuntimeException $e) {
            $this->assertEquals('Simulated activation failure', $e->getMessage());
        }

        // Request must remain pending and unreviewed
        $req->refresh();
        $this->assertEquals('pending', $req->status);
        $this->assertNull($req->reviewed_at);
        $this->assertNull($req->reviewed_by_user_id);
        $this->assertFalse(AuditLog::where('auditable_id', $req->id)->where('event', 'subscription_payment_approved')->exists());
    }

    public function test_stage8_3_1_resubmit_sequential_versions_concurrency_lock_and_failure_cleanup(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $paymentService = app(SubscriptionPaymentService::class);
        $admin = $this->createSuperAdmin();
        $bank = $this->createActiveBank();
        $monthlyPlan = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();

        $res = $regService->register([
            'name' => 'Resub Concurrency',
            'email' => 'resub.conc.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => 'Resub Conc Co',
        ]);
        $owner = $res['user'];
        $biz = $res['business'];

        // v1 submitted -> rejected -> v2 submitted -> rejected -> v3 submitted
        $req = $paymentService->submitNewRequest($biz, $owner, $monthlyPlan->id, $bank->id, $this->fakePdf('v1.pdf'));
        $v1File = $req->receipts()->firstOrFail()->file_path;
        $this->assertTrue(Storage::disk('local')->exists($v1File));

        $paymentService->rejectRequest($req, $admin, 'Reason 1');
        $paymentService->resubmitReceipt($req, $biz, $owner, $this->fakePdf('v2.pdf'));

        // Concurrent/duplicate second resubmit while already pending must fail cleanly
        try {
            $paymentService->resubmitReceipt($req, $biz, $owner, $this->fakePdf('dup.pdf'));
            $this->fail('Expected DomainException when resubmitting an already-pending request.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('only rejected', strtolower($e->getMessage()));
        }

        // Reject again and resubmit v3 -> verifies sequential versions 1, 2, 3 and preserved rejection history
        $paymentService->rejectRequest($req, $admin, 'Reason 2');
        $updated = $paymentService->resubmitReceipt($req, $biz, $owner, $this->fakePdf('v3.pdf'));

        $this->assertEquals('pending', $updated->status);
        $this->assertEquals('Reason 2', $updated->rejection_reason);
        $this->assertEquals($admin->id, $updated->reviewed_by_user_id);
        $this->assertEquals([3, 2, 1], $updated->receipts->pluck('version_number')->all());
        $this->assertTrue(Storage::disk('local')->exists($v1File));

        // Failure cleanup: if DB fails after file upload, new file is deleted while v1-v3 files remain intact
        $paymentService->rejectRequest($req, $admin, 'Reason 3');
        $filesBefore = Storage::disk('local')->files("private/subscription_receipts/{$biz->id}");

        $failingAuditListener = function ($model) {
            if ($model->event === 'subscription_payment_resubmitted') {
                throw new RuntimeException('Simulated DB failure after file store');
            }
        };
        AuditLog::creating($failingAuditListener);

        try {
            $paymentService->resubmitReceipt($req, $biz, $owner, $this->fakePdf('v4_fail.pdf'));
            $this->fail('Expected RuntimeException during simulated DB failure.');
        } catch (RuntimeException $e) {
            $this->assertEquals('Simulated DB failure after file store', $e->getMessage());
        } finally {
            AuditLog::flushEventListeners();
        }

        $req->refresh();
        $this->assertEquals('rejected', $req->status);
        $this->assertCount(3, $req->receipts);
        $filesAfter = Storage::disk('local')->files("private/subscription_receipts/{$biz->id}");
        $this->assertEquals($filesBefore, $filesAfter);
    }
}
