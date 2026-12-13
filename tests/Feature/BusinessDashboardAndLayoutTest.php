<?php

namespace Tests\Feature;

use App\Services\BusinessRegistrationService;
use App\Services\EmployeeInvitationService;
use Carbon\Carbon;
use Tests\TestCase;

class BusinessDashboardAndLayoutTest extends TestCase
{
    public function test_owner_sees_full_navigation_and_dashboard_placeholders(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Owner Dash',
            'email' => 'owner.dash.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Lanka Stage3 Holdings',
        ]);

        $owner = $res['user'];

        $response = $this->actingAs($owner)->get('/app/dashboard');
        $response->assertStatus(200);
        $response->assertSee('Lanka Stage3 Holdings');
        $response->assertSee(__('app.nav_sales'));
        $response->assertSee(__('app.nav_tax_invoices'));
        $response->assertSee(__('app.nav_customers'));
        $response->assertSee(__('app.nav_products'));
        $response->assertSee(__('app.nav_payments'));
        $response->assertSee(__('app.nav_suppliers'));
        $response->assertSee(__('app.nav_expenses'));
        $response->assertSee(__('app.nav_reports'));
        $response->assertSee(__('app.nav_team_management'));
        $response->assertSee(__('app.nav_business_settings'));
        $response->assertSee(__('app.nav_subscription_short'));
        $response->assertSee(__('app.dash_total_sales'));
        $response->assertSee(__('app.dash_vat_collected'));
        $response->assertSee(__('app.dash_sales_module_pending'));
        // Super Admin must remain separate from the business application
        $response->assertDontSee(route('admin.dashboard'));
    }

    public function test_staff_navigation_is_permission_aware_and_blocks_restricted_modules(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $inviteService = app(EmployeeInvitationService::class);

        $res = $regService->register([
            'name' => 'Owner Perm',
            'email' => 'owner.nav.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Nav Perm Ltd',
        ]);

        $owner = $res['user'];
        $business = $res['business'];

        $invitation = $inviteService->invite($business, $owner, 'staff.nav.' . uniqid() . '@test.lk', 'staff');
        $acceptResult = $inviteService->accept($invitation->token, [
            'name' => 'Staff Nav',
            'password' => 'StaffPass123!',
        ]);
        $staff = $acceptResult['user'];

        $response = $this->actingAs($staff)->get('/app/dashboard');
        $response->assertStatus(200);
        $response->assertSee(__('app.nav_tax_invoices'));
        $response->assertSee(__('app.nav_business_settings'));
        // Staff does not have team.view, subscription.view, or audit.view
        $response->assertDontSee(route('app.team.index'));
        $response->assertDontSee(route('app.subscription.index'));
        $response->assertDontSee(route('app.audit-logs.index'));

        // Staff can open allowed placeholder module (invoices.view)
        $this->actingAs($staff)->get('/app/modules/tax-invoices')
            ->assertStatus(200)
            ->assertSee(__('app.module_not_implemented_badge'));

        // Staff is blocked from Reports (audit.view)
        $this->actingAs($staff)->get('/app/modules/reports')
            ->assertStatus(403);
    }

    public function test_unknown_module_placeholder_returns_404(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Owner 404',
            'email' => 'owner.404.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Module 404 Ltd',
        ]);

        $this->actingAs($res['user'])->get('/app/modules/nonexistent-module')
            ->assertStatus(404);
    }

    public function test_expired_subscription_retains_read_only_dashboard_and_module_access(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Owner Expired',
            'email' => 'owner.exp.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Expired ReadOnly Ltd',
        ]);

        $owner = $res['user'];
        $business = $res['business'];

        $business->update([
            'trial_starts_at' => Carbon::now()->subDays(20),
            'trial_ends_at' => Carbon::now()->subDays(5),
            'subscription_status' => 'expired',
        ]);

        $dash = $this->actingAs($owner)->get('/app/dashboard');
        $dash->assertRedirect(route('app.subscription.index'));

        $module = $this->actingAs($owner)->get('/app/modules/quotations');
        $module->assertRedirect(route('app.subscription.index'));

        $subPage = $this->actingAs($owner)->get(route('app.subscription.index'));
        $subPage->assertStatus(200)->assertSee('Expired');
    }

    public function test_dashboard_isolates_tenant_business_context(): void
    {
        $regService = app(BusinessRegistrationService::class);

        $resA = $regService->register([
            'name' => 'Owner Alpha',
            'email' => 'alpha.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Alpha Tenant Corp',
        ]);

        $resB = $regService->register([
            'name' => 'Owner Beta',
            'email' => 'beta.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Beta Secret Corp',
        ]);

        $response = $this->actingAs($resA['user'])->get('/app/dashboard');
        $response->assertStatus(200);
        $response->assertSee('Alpha Tenant Corp');
        $response->assertDontSee('Beta Secret Corp');
    }

    public function test_dashboard_renders_in_sinhala_and_tamil(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Owner Locale',
            'email' => 'locale.dash.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Trilingual Corp',
        ]);

        $owner = $res['user'];

        $this->actingAs($owner)->withSession(['locale' => 'si'])
            ->get('/app/dashboard')
            ->assertStatus(200)
            ->assertSee('මුළු විකුණුම්');

        $this->actingAs($owner)->withSession(['locale' => 'ta'])
            ->get('/app/dashboard')
            ->assertStatus(200)
            ->assertSee('மொத்த விற்பனை');
    }
}
