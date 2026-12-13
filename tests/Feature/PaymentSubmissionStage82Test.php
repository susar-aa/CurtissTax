<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BusinessMembership;
use App\Models\PlatformBankAccount;
use App\Models\SubscriptionPaymentReceipt;
use App\Models\SubscriptionPaymentRequest;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\BusinessRegistrationService;
use App\Services\SubscriptionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

class PaymentSubmissionStage82Test extends TestCase
{
    private function createActiveBankAccount(): PlatformBankAccount
    {
        return PlatformBankAccount::create([
            'bank_name' => 'Commercial Bank ' . uniqid(),
            'account_holder_name' => 'CurtissTax (Pvt) Ltd',
            'account_number' => '800' . random_int(1000000, 9999999),
            'branch_name' => 'Colombo 03',
            'is_active' => true,
        ]);
    }

    private function fakePdfReceipt(string $name = 'receipt.pdf'): UploadedFile
    {
        $pdfBytes = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n";

        return UploadedFile::fake()->createWithContent($name, $pdfBytes);
    }

    private function fakePngReceipt(string $name = 'receipt.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 100, 100);
    }

    public function test_customer_payment_submission_snapshots_private_receipt_and_pending_rules(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $subService = app(SubscriptionService::class);

        $res = $regService->register([
            'name' => 'Pay Owner',
            'email' => 'pay.owner.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => 'Pay Test Co',
        ]);
        $owner = $res['user'];
        $business = $res['business'];

        // Expire account first to verify expired accounts can still submit payment requests
        $subService->expireSubscription($business);

        $monthlyPlan = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();
        $bank = $this->createActiveBankAccount();

        $resp = $this->actingAs($owner)->post(route('app.subscription.payment-requests.store'), [
            'subscription_plan_id' => $monthlyPlan->id,
            'platform_bank_account_id' => $bank->id,
            'receipt' => $this->fakePdfReceipt('bank_slip.pdf'),
        ]);
        $resp->assertRedirect(route('app.subscription.index'));

        $req = SubscriptionPaymentRequest::where('business_id', $business->id)->firstOrFail();
        $this->assertEquals('pending', $req->status);
        $this->assertEquals('2499.00', $req->price_snapshot_lkr);
        $this->assertEquals($bank->account_number, $req->bank_account_snapshot['account_number']);

        // Pending request does NOT activate or extend subscription
        $business->refresh();
        $this->assertEquals('expired', $business->subscription_status);
        $this->assertFalse($business->hasActiveSubscription());

        // Receipt stored privately on 'local' disk (not public)
        $receipt = $req->receipts()->firstOrFail();
        $this->assertEquals('local', $receipt->storage_disk);
        $this->assertStringStartsWith("private/subscription_receipts/{$business->id}/", $receipt->file_path);
        $this->assertTrue(Storage::disk('local')->exists($receipt->file_path));

        // Authorized download works
        $dl = $this->actingAs($owner)->get(route('app.subscription.receipts.show', $receipt));
        $dl->assertOk();
        $this->assertStringContainsString('application/pdf', $dl->headers->get('Content-Type'));

        // Later plan price & bank account edits do NOT mutate snapshots
        $monthlyPlan->update(['price_lkr' => 3999.00]);
        $bank->update(['account_number' => '9999999999']);
        $req->refresh();
        $this->assertEquals('2499.00', $req->price_snapshot_lkr);
        $this->assertNotEquals('9999999999', $req->bank_account_snapshot['account_number']);

        // Restore canonical plan price
        $monthlyPlan->update(['price_lkr' => 2499.00]);

        // Duplicate pending request blocked via HTTP and DB constraint
        $this->actingAs($owner)->post(route('app.subscription.payment-requests.store'), [
            'subscription_plan_id' => $monthlyPlan->id,
            'platform_bank_account_id' => $bank->id,
            'receipt' => $this->fakePngReceipt(),
        ])->assertSessionHasErrors('payment');

        try {
            DB::table('subscription_payment_requests')->insert([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'business_id' => $business->id,
                'subscription_plan_id' => $monthlyPlan->id,
                'platform_bank_account_id' => $bank->id,
                'plan_name_snapshot' => 'Monthly Plan',
                'billing_period_snapshot' => 'monthly',
                'duration_months_snapshot' => 1,
                'price_snapshot_lkr' => 2499.00,
                'bank_account_snapshot' => json_encode(['bank_name' => 'Test']),
                'status' => 'pending',
                'submitted_at' => now(),
            ]);
            $this->fail('Expected QueryException for duplicate pending request.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('sub_pay_req_one_pending_uq', $e->getMessage());
        }

        $this->assertTrue(AuditLog::where('business_id', $business->id)->where('event', 'subscription_payment_submitted')->exists());
    }

    public function test_receipt_mime_spoofing_oversized_upload_and_rejected_resubmission_history(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Resubmit Owner',
            'email' => 'resubmit.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => 'Resubmit Co',
        ]);
        $owner = $res['user'];
        $business = $res['business'];
        $monthlyPlan = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();
        $bank = $this->createActiveBankAccount();

        // 1. Spoofed MIME file (plain text / PHP renamed to .jpg) must be rejected
        $spoofed = UploadedFile::fake()->createWithContent('evil.jpg', '<?php echo "hack"; ?>');
        $this->actingAs($owner)->post(route('app.subscription.payment-requests.store'), [
            'subscription_plan_id' => $monthlyPlan->id,
            'platform_bank_account_id' => $bank->id,
            'receipt' => $spoofed,
        ])->assertSessionHasErrors('payment');

        // 2. Oversized file (> 5 MB) must be rejected
        $oversized = UploadedFile::fake()->create('huge.pdf', 5200, 'application/pdf');
        $this->actingAs($owner)->post(route('app.subscription.payment-requests.store'), [
            'subscription_plan_id' => $monthlyPlan->id,
            'platform_bank_account_id' => $bank->id,
            'receipt' => $oversized,
        ])->assertSessionHasErrors('receipt');

        // 3. Submit valid PNG receipt, simulate rejection, then resubmit corrected PDF receipt
        $this->actingAs($owner)->post(route('app.subscription.payment-requests.store'), [
            'subscription_plan_id' => $monthlyPlan->id,
            'platform_bank_account_id' => $bank->id,
            'receipt' => $this->fakePngReceipt('blurry.png'),
        ])->assertRedirect(route('app.subscription.index'));

        $req = SubscriptionPaymentRequest::where('business_id', $business->id)->firstOrFail();
        $req->update([
            'status' => SubscriptionPaymentRequest::STATUS_REJECTED,
            'rejection_reason' => 'Slip image was blurry and unreadable.',
            'reviewed_at' => now(),
        ]);

        // Resubmit corrected receipt
        $this->actingAs($owner)->post(route('app.subscription.payment-requests.resubmit', $req), [
            'receipt' => $this->fakePdfReceipt('clear_slip.pdf'),
        ])->assertRedirect(route('app.subscription.index'));

        $req->refresh();
        $this->assertEquals('pending', $req->status);
        $this->assertEquals('Slip image was blurry and unreadable.', $req->rejection_reason);

        $receipts = $req->receipts()->reorder('version_number', 'asc')->get();
        $this->assertCount(2, $receipts);
        $this->assertEquals(1, $receipts[0]->version_number);
        $this->assertEquals(2, $receipts[1]->version_number);

        // Previous receipt cannot be deleted
        $this->expectException(LogicException::class);
        $receipts[0]->delete();
    }

    public function test_tenant_isolation_idor_and_permissions_for_payment_requests_and_receipts(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $resA = $regService->register([
            'name' => 'Owner A82',
            'email' => 'a82.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => 'Biz A82',
        ]);
        $resB = $regService->register([
            'name' => 'Owner B82',
            'email' => 'b82.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => 'Biz B82',
        ]);

        $ownerA = $resA['user'];
        $bizA = $resA['business'];
        $ownerB = $resB['user'];

        $monthlyPlan = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();
        $bank = $this->createActiveBankAccount();

        $this->actingAs($ownerA)->post(route('app.subscription.payment-requests.store'), [
            'subscription_plan_id' => $monthlyPlan->id,
            'platform_bank_account_id' => $bank->id,
            'receipt' => $this->fakePdfReceipt(),
        ])->assertRedirect(route('app.subscription.index'));

        $reqA = SubscriptionPaymentRequest::where('business_id', $bizA->id)->firstOrFail();
        $receiptA = $reqA->receipts()->firstOrFail();

        // Business B cannot download Business A's receipt or resubmit Business A's request (IDOR -> 404)
        $this->actingAs($ownerB)->get(route('app.subscription.receipts.show', $receiptA))->assertStatus(404);
        $this->actingAs($ownerB)->post(route('app.subscription.payment-requests.resubmit', $reqA), [
            'receipt' => $this->fakePdfReceipt(),
        ])->assertStatus(404);

        // Staff with subscription.view only (without subscription.manage) gets 403 on submit
        $viewer = User::create([
            'name' => 'Sub Viewer',
            'email' => 'sub.viewer.' . uniqid() . '@example.com',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
            'current_business_id' => $bizA->id,
        ]);
        BusinessMembership::create([
            'business_id' => $bizA->id,
            'user_id' => $viewer->id,
            'role' => 'staff',
            'is_owner' => false,
            'status' => 'active',
            'permissions' => ['subscription.view'],
        ]);

        $this->actingAs($viewer)->get(route('app.subscription.receipts.show', $receiptA))->assertOk();
        $this->actingAs($viewer)->post(route('app.subscription.payment-requests.store'), [
            'subscription_plan_id' => $monthlyPlan->id,
            'platform_bank_account_id' => $bank->id,
            'receipt' => $this->fakePdfReceipt(),
        ])->assertStatus(403);
    }
}
