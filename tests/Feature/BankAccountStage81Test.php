<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\PlatformBankAccount;
use App\Models\User;
use App\Services\BusinessRegistrationService;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Tests\TestCase;

class BankAccountStage81Test extends TestCase
{
    private function createSuperAdmin(): User
    {
        return User::create([
            'name' => 'Bank Super Admin',
            'email' => 'bank.admin.' . uniqid() . '@example.com',
            'password' => Hash::make('Password123!'),
            'status' => 'active',
            'is_super_admin' => true,
        ]);
    }

    public function test_super_admin_bank_account_crud_validation_duplicates_and_audit_logs(): void
    {
        $admin = $this->createSuperAdmin();
        $accNum1 = '100' . random_int(1000000, 9999999);
        $accNum2 = '200' . random_int(1000000, 9999999);

        // Validation failure on missing fields
        $this->actingAs($admin)->post(route('admin.bank-accounts.store'), [
            'bank_name' => '',
            'account_holder_name' => '',
            'account_number' => '',
            'branch_name' => '',
        ])->assertSessionHasErrors(['bank_name', 'account_holder_name', 'account_number', 'branch_name']);

        // Create first bank account
        $this->actingAs($admin)->post(route('admin.bank-accounts.store'), [
            'bank_name' => 'Commercial Bank',
            'account_holder_name' => 'CurtissTax (Pvt) Ltd',
            'account_number' => $accNum1,
            'branch_name' => 'Colombo 03',
            'is_active' => '1',
        ])->assertRedirect(route('admin.bank-accounts.index'));

        $acc1 = PlatformBankAccount::where('account_number', $accNum1)->firstOrFail();
        $this->assertTrue($acc1->is_active);
        $this->assertTrue(AuditLog::where('event', 'platform_bank_account_created')->where('auditable_id', $acc1->id)->exists());

        // Create second bank account
        $this->actingAs($admin)->post(route('admin.bank-accounts.store'), [
            'bank_name' => 'Sampath Bank',
            'account_holder_name' => 'CurtissTax (Pvt) Ltd',
            'account_number' => $accNum2,
            'branch_name' => 'Nugegoda',
            'is_active' => '1',
        ])->assertRedirect(route('admin.bank-accounts.index'));

        $acc2 = PlatformBankAccount::where('account_number', $accNum2)->firstOrFail();

        // Duplicate (bank_name + account_number) rejected
        $this->actingAs($admin)->post(route('admin.bank-accounts.store'), [
            'bank_name' => 'Commercial Bank',
            'account_holder_name' => 'Duplicate Holder',
            'account_number' => $accNum1,
            'branch_name' => 'Kandy',
        ])->assertSessionHasErrors('account_number');

        // Edit first bank account
        $this->actingAs($admin)->put(route('admin.bank-accounts.update', $acc1), [
            'bank_name' => 'Commercial Bank PLC',
            'account_holder_name' => 'CurtissTax Holdings (Pvt) Ltd',
            'account_number' => $accNum1,
            'branch_name' => 'Colombo Fort',
            'is_active' => '1',
        ])->assertRedirect(route('admin.bank-accounts.index'));

        $acc1->refresh();
        $this->assertEquals('Commercial Bank PLC', $acc1->bank_name);
        $this->assertEquals('Colombo Fort', $acc1->branch_name);
        $this->assertTrue(AuditLog::where('event', 'platform_bank_account_updated')->where('auditable_id', $acc1->id)->exists());

        // Toggle status (deactivate acc2)
        $this->actingAs($admin)->post(route('admin.bank-accounts.toggle-status', $acc2))
            ->assertRedirect(route('admin.bank-accounts.index'));

        $acc2->refresh();
        $this->assertFalse($acc2->is_active);
        $this->assertTrue(AuditLog::where('event', 'platform_bank_account_toggled')->where('auditable_id', $acc2->id)->exists());

        // Active/inactive filtering
        $this->actingAs($admin)->get(route('admin.bank-accounts.index', ['status' => 'active']))
            ->assertOk()
            ->assertSee($accNum1)
            ->assertDontSee($accNum2);

        $this->actingAs($admin)->get(route('admin.bank-accounts.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertSee($accNum2)
            ->assertDontSee($accNum1);

        // Active scope returns only active accounts
        $activeIds = PlatformBankAccount::active()->pluck('id')->all();
        $this->assertContains($acc1->id, $activeIds);
        $this->assertNotContains($acc2->id, $activeIds);

        // Historical reference protection: cannot delete bank account
        $this->expectException(LogicException::class);
        $acc1->delete();
    }

    public function test_ordinary_business_users_cannot_manage_platform_bank_accounts_and_subscription_page_receives_active_accounts(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Regular Customer',
            'email' => 'cust.bank.' . uniqid() . '@example.com',
            'password' => 'Password123!',
            'business_name' => 'Customer Co',
        ]);
        $owner = $res['user'];

        $admin = $this->createSuperAdmin();
        $accNum = '300' . random_int(1000000, 9999999);
        $this->actingAs($admin)->post(route('admin.bank-accounts.store'), [
            'bank_name' => 'Hatton National Bank',
            'account_holder_name' => 'CurtissTax (Pvt) Ltd',
            'account_number' => $accNum,
            'branch_name' => 'Head Office',
            'is_active' => '1',
        ]);
        $account = PlatformBankAccount::where('account_number', $accNum)->firstOrFail();

        // Business user blocked from all bank account management routes (403)
        $this->actingAs($owner)->get(route('admin.bank-accounts.index'))->assertStatus(403);
        $this->actingAs($owner)->post(route('admin.bank-accounts.store'), [
            'bank_name' => 'Fake',
            'account_holder_name' => 'Fake',
            'account_number' => '999',
            'branch_name' => 'Fake',
        ])->assertStatus(403);
        $this->actingAs($owner)->put(route('admin.bank-accounts.update', $account), [
            'bank_name' => 'Tampered',
            'account_holder_name' => 'Tampered',
            'account_number' => $accNum,
            'branch_name' => 'Tampered',
        ])->assertStatus(403);
        $this->actingAs($owner)->post(route('admin.bank-accounts.toggle-status', $account))->assertStatus(403);

        // Customer subscription page receives activeBankAccounts in view data
        $subResp = $this->actingAs($owner)->get(route('app.subscription.index'))->assertOk();
        $subResp->assertViewHas('activeBankAccounts', function ($accounts) use ($account) {
            return $accounts->contains('id', $account->id);
        });
    }
}
