<?php

namespace Tests\Feature;

use App\Models\BusinessMembership;
use App\Models\PlatformBankAccount;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\BusinessRegistrationService;
use App\Services\SubscriptionPaymentService;
use App\Services\SubscriptionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CustomerSubscriptionExperienceStage86Test extends TestCase
{
    private function registerBusiness(string $prefix = 'CustSub'): array
    {
        return app(BusinessRegistrationService::class)->register([
            'name' => $prefix . ' Owner',
            'email' => strtolower($prefix) . '.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => $prefix . ' Enterprises ' . uniqid(),
        ]);
    }

    private function createSuperAdmin(): User
    {
        return User::create([
            'name' => 'Stage 8.6 Admin',
            'email' => 's86.admin.' . uniqid() . '@example.com',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
            'is_super_admin' => true,
        ]);
    }

    private function createActiveBank(): PlatformBankAccount
    {
        return PlatformBankAccount::create([
            'bank_name' => 'Commercial Bank ' . uniqid(),
            'account_holder_name' => 'CurtissTax (Pvt) Ltd',
            'account_number' => '100' . random_int(1000000, 9999999),
            'branch_name' => 'Colombo Fort',
            'is_active' => true,
        ]);
    }

    private function fakePdf(string $name = 'receipt.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n");
    }

    public function test_dashboard_plans_payment_history_review_date_and_snapshot_immutability(): void
    {
        $admin = $this->createSuperAdmin();
        $reg = $this->registerBusiness('DashExp');
        $owner = $reg['user'];
        $biz = $reg['business'];

        $monthly = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();
        $yearly = SubscriptionPlan::where('slug', 'yearly')->firstOrFail();
        $bank = $this->createActiveBank();
        $origBankName = $bank->bank_name;
        $origAccountNo = $bank->account_number;
        $origPrice = (float) $monthly->effectivePrice();

        $paymentService = app(SubscriptionPaymentService::class);
        $req = $paymentService->submitNewRequest($biz, $owner, $monthly->id, $bank->id, $this->fakePdf('v1.pdf'));
        $paymentService->rejectRequest($req, $admin, 'Unclear bank stamp');

        // Resubmit v2 receipt
        $paymentService->resubmitReceipt($req->fresh(), $biz, $owner, $this->fakePdf('v2.pdf'));
        $receiptV1 = $req->receipts()->where('version_number', 1)->firstOrFail();
        $receiptV2 = $req->receipts()->where('version_number', 2)->firstOrFail();

        // Later Super Admin edits plan price and bank account details
        try {
            $monthly->update(['price_lkr' => 3999.00, 'price_lkr_monthly' => 3999.00]);
            $bank->update([
                'bank_name' => 'Renamed Bank ' . uniqid(),
                'account_number' => '999' . random_int(1000000, 9999999),
            ]);

            $response = $this->actingAs($owner)->get(route('app.subscription.index'));
            $response->assertStatus(200)
                ->assertSee('7-Day Free Trial (Active)')
                ->assertSee($biz->trial_starts_at->format('Y-m-d'))
                ->assertSee($biz->trial_ends_at->format('Y-m-d'))
                ->assertSee('days')
                ->assertSee($monthly->name)
                ->assertSee($yearly->name)
                ->assertSee('LKR 3,999') // current Super Admin-managed price for new requests
                ->assertSee('LKR ' . number_format($origPrice, 2)) // preserved historical price snapshot
                ->assertSee($origBankName) // preserved historical bank snapshot
                ->assertSee($origAccountNo)
                ->assertSee('Unclear bank stamp')
                ->assertSee('Reviewed:')
                ->assertSee('v1 (PDF)')
                ->assertSee('v2 (PDF)');

            // Secure receipt download for own business
            $this->actingAs($owner)
                ->get(route('app.subscription.receipts.show', $receiptV1->id))
                ->assertStatus(200);
            $this->actingAs($owner)
                ->get(route('app.subscription.receipts.show', $receiptV2->id))
                ->assertStatus(200);
        } finally {
            // Restore original monthly price so other tests see seeded 2499.00
            $monthly->update(['price_lkr' => $origPrice, 'price_lkr_monthly' => $origPrice]);
        }
    }

    public function test_idor_cross_business_receipt_access_and_role_permissions(): void
    {
        $admin = $this->createSuperAdmin();
        $regA = $this->registerBusiness('TenantA');
        $ownerA = $regA['user'];
        $bizA = $regA['business'];

        $regB = $this->registerBusiness('TenantB');
        $ownerB = $regB['user'];

        $monthly = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();
        $bank = $this->createActiveBank();

        $paymentService = app(SubscriptionPaymentService::class);
        $reqA = $paymentService->submitNewRequest($bizA, $ownerA, $monthly->id, $bank->id, $this->fakePdf());
        $paymentService->rejectRequest($reqA, $admin, 'Needs clearer scan');
        $receiptA = $reqA->receipts()->firstOrFail();

        // Tenant B cannot download Tenant A's receipt or resubmit to Tenant A's request
        $this->actingAs($ownerB)
            ->get(route('app.subscription.receipts.show', $receiptA->id))
            ->assertStatus(404);

        $this->actingAs($ownerB)
            ->post(route('app.subscription.payment-requests.resubmit', $reqA->id), [
                'receipt' => $this->fakePdf(),
            ])
            ->assertStatus(404);

        // Staff user without subscription.view or subscription.manage is blocked
        $staffRole = Role::where('slug', 'staff')->firstOrFail();
        $staffUser = User::create([
            'name' => 'Staff NoSub',
            'email' => 'staff.nosub.' . uniqid() . '@example.com',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
        ]);
        BusinessMembership::create([
            'business_id' => $bizA->id,
            'user_id' => $staffUser->id,
            'role_id' => $staffRole->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $this->actingAs($staffUser)->get(route('app.subscription.index'))->assertStatus(403);
        $this->actingAs($staffUser)->get(route('app.subscription.receipts.show', $receiptA->id))->assertStatus(403);
        $this->actingAs($staffUser)->post(route('app.subscription.payment-requests.store'), [
            'subscription_plan_id' => $monthly->id,
            'platform_bank_account_id' => $bank->id,
            'receipt' => $this->fakePdf(),
        ])->assertStatus(403);
        $this->actingAs($staffUser)->post(route('app.subscription.payment-requests.resubmit', $reqA->id), [
            'receipt' => $this->fakePdf(),
        ])->assertStatus(403);
    }

    public function test_expired_account_restrictions_and_trilingual_localization(): void
    {
        $reg = $this->registerBusiness('ExpLoc');
        $owner = $reg['user'];
        $biz = $reg['business'];
        $this->createActiveBank();

        app(SubscriptionService::class)->expireSubscription($biz);

        // Expired account is blocked from dashboard and redirected to subscription page
        $this->actingAs($owner)
            ->get(route('app.dashboard'))
            ->assertRedirect(route('app.subscription.index'));

        // English expired banner
        $this->actingAs($owner)
            ->get(route('app.subscription.index'))
            ->assertStatus(200)
            ->assertSee('Subscription Expired — Business Modules Restricted')
            ->assertSee('Go to Payment Submission');

        // Sinhala translation
        $this->actingAs($owner)
            ->withSession(['locale' => 'si'])
            ->get(route('app.subscription.index'))
            ->assertStatus(200)
            ->assertSee('දායකත්වය කල් ඉකුත් වී ඇත');

        // Tamil translation
        $this->actingAs($owner)
            ->withSession(['locale' => 'ta'])
            ->get(route('app.subscription.index'))
            ->assertStatus(200)
            ->assertSee('சந்தா காலாவதியானது');
    }
}
