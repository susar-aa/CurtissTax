<?php

namespace Tests\Feature;

use App\Models\PlatformBankAccount;
use App\Models\SubscriptionPaymentReceipt;
use App\Models\SubscriptionPlan;
use App\Services\BusinessRegistrationService;
use App\Services\SubscriptionPaymentService;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

class SubscriptionSecurityAuditStage87Test extends TestCase
{
    public function test_financial_and_receipt_retention_fks_and_receipt_immutability_triggers(): void
    {
        $reg = app(BusinessRegistrationService::class)->register([
            'name' => 'Audit Owner',
            'email' => 'audit87.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => 'Audit87 Co ' . uniqid(),
        ]);
        $owner = $reg['user'];
        $biz = $reg['business'];

        $monthly = SubscriptionPlan::where('slug', 'monthly')->firstOrFail();
        $bank = PlatformBankAccount::create([
            'bank_name' => 'Audit Bank ' . uniqid(),
            'account_holder_name' => 'CurtissTax',
            'account_number' => '700' . random_int(1000000, 9999999),
            'branch_name' => 'Colombo',
            'is_active' => true,
        ]);
        $pdf = UploadedFile::fake()->createWithContent('audit.pdf', "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n");

        $req = app(SubscriptionPaymentService::class)->submitNewRequest($biz, $owner, $monthly->id, $bank->id, $pdf);
        $receipt = $req->receipts()->firstOrFail();

        // 1. Receipt stored privately on 'local' disk (not public)
        $this->assertSame('local', $receipt->storage_disk);
        $this->assertTrue(Storage::disk('local')->exists($receipt->file_path));
        $this->assertFalse(Storage::disk('public')->exists($receipt->file_path));

        // 2. Unauthenticated user cannot access receipt
        $this->get(route('app.subscription.receipts.show', $receipt->id))
            ->assertRedirect(route('login'));

        // 3. Deleting business in SQL is blocked by RESTRICT FKs
        try {
            DB::table('businesses')->where('id', $biz->id)->delete();
            $this->fail('Expected QueryException when deleting business with subscription/payment history.');
        } catch (QueryException $e) {
            $this->assertNotNull(SubscriptionPaymentReceipt::find($receipt->id));
        }

        // 4. Deleting payment request in SQL is blocked by RESTRICT FK on receipts
        try {
            DB::table('subscription_payment_requests')->where('id', $req->id)->delete();
            $this->fail('Expected QueryException when deleting payment request with receipts.');
        } catch (QueryException $e) {
            $this->assertNotNull(SubscriptionPaymentReceipt::find($receipt->id));
        }

        // 5. Eloquent and direct SQL UPDATE/DELETE on subscription_payment_receipts are blocked
        try {
            $receipt->update(['original_filename' => 'tampered.pdf']);
            $this->fail('Expected LogicException on receipt Eloquent update.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', strtolower($e->getMessage()));
        }

        try {
            DB::table('subscription_payment_receipts')->where('id', $receipt->id)->update(['original_filename' => 'sql_tampered.pdf']);
            $this->fail('Expected QueryException from receipt BEFORE UPDATE trigger.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('immutable at database level', $e->getMessage());
        }

        try {
            DB::table('subscription_payment_receipts')->where('id', $receipt->id)->delete();
            $this->fail('Expected QueryException from receipt BEFORE DELETE trigger.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('cannot be deleted at database level', $e->getMessage());
        }
    }

    public function test_both_deployment_preflight_commands_pass(): void
    {
        $this->artisan('curtiss:preflight-tax-invoices')->assertExitCode(0);
        $this->artisan('curtiss:preflight-subscriptions')->assertExitCode(0);
    }
}
