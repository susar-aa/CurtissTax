<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Services\BusinessRegistrationService;
use App\Services\EmployeeInvitationService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BusinessSettingsStage4Test extends TestCase
{
    public function test_owner_can_update_business_profile_configuration_and_invoice_preferences(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Owner Settings',
            'email' => 'owner.s4.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Original Lanka Co',
        ]);

        $owner = $res['user'];
        $business = $res['business'];

        $response = $this->actingAs($owner)->post('/app/settings', [
            'name' => 'Updated Lanka Co',
            'legal_name' => 'Updated Lanka Co (Pvt) Ltd',
            'registration_number' => 'PV-998877',
            'tin' => '100000123',
            'is_vat_registered' => '1',
            'vat_number' => '100000123-7000',
            'phone' => '+94 11 000 0000',
            'email' => 'billing@updatedlanka.test',
            'website' => 'https://updatedlanka.test',
            'address_line1' => 'No. 10, Sample Street',
            'city' => 'Colombo',
            'district' => 'Colombo',
            'postal_code' => '00300',
            'default_app_locale' => 'si',
            'invoice_locale' => 'ta',
            'financial_year_start_month' => 4,
            'financial_year_start_day' => 1,
            'date_format' => 'd/m/Y',
            'timezone' => 'Asia/Colombo',
            'invoice_prefix' => 'CTX-',
            'invoice_next_number' => 1050,
            'invoice_number_padding' => 5,
            'invoice_footer_notes' => 'Thank you for your business.',
            'invoice_payment_instructions' => 'Pay within 14 days.',
        ]);

        $response->assertRedirect(route('app.settings.index'));

        $business->refresh();
        $settings = $business->settings()->first();

        $this->assertEquals('Updated Lanka Co', $business->name);
        $this->assertEquals('100000123', $business->tin);
        $this->assertTrue($business->is_vat_registered);
        $this->assertEquals('LKR', $business->currency);
        $this->assertEquals('si', $settings->default_app_locale);
        $this->assertEquals('ta', $settings->invoice_locale);
        $this->assertEquals('d/m/Y', $settings->date_format);
        $this->assertEquals('CTX-', $settings->invoice_prefix);
        $this->assertEquals(1050, $settings->invoice_next_number);
        $this->assertEquals(5, $settings->invoice_number_padding);
        $this->assertEquals('CTX-01050', $settings->formattedNextInvoiceNumber());

        $this->assertDatabaseHas('audit_logs', [
            'business_id' => $business->id,
            'event' => 'business_settings_updated',
        ]);
    }

    public function test_vat_number_is_required_when_vat_registered_and_sequence_cannot_decrease(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Owner Val',
            'email' => 'owner.val.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Validation Test Co',
        ]);

        $owner = $res['user'];

        // Missing vat_number when is_vat_registered=1 & lower invoice_next_number
        $response = $this->actingAs($owner)->post('/app/settings', [
            'name' => 'Validation Test Co',
            'is_vat_registered' => '1',
            'vat_number' => '',
            'default_app_locale' => 'en',
            'invoice_locale' => 'en',
            'financial_year_start_month' => 4,
            'financial_year_start_day' => 1,
            'date_format' => 'Y-m-d',
            'timezone' => 'Asia/Colombo',
            'invoice_prefix' => 'INV-',
            'invoice_next_number' => 500, // default is 1001
            'invoice_number_padding' => 4,
        ]);

        $response->assertSessionHasErrors(['vat_number']);

        // Now pass vat_number but try decreasing sequence below 1001
        $seqResponse = $this->actingAs($owner)->post('/app/settings', [
            'name' => 'Validation Test Co',
            'is_vat_registered' => '1',
            'vat_number' => '100000123-7000',
            'default_app_locale' => 'en',
            'invoice_locale' => 'en',
            'financial_year_start_month' => 4,
            'financial_year_start_day' => 1,
            'date_format' => 'Y-m-d',
            'timezone' => 'Asia/Colombo',
            'invoice_prefix' => 'INV-',
            'invoice_next_number' => 500,
            'invoice_number_padding' => 4,
        ]);

        $seqResponse->assertSessionHasErrors(['invoice_next_number']);
    }

    public function test_logo_upload_accepts_valid_image_and_blocks_php_executable(): void
    {
        Storage::fake('local');

        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Owner Logo',
            'email' => 'owner.logo.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Logo Test Co',
        ]);

        $owner = $res['user'];
        $business = $res['business'];

        // Attempt executable PHP upload
        $badFile = UploadedFile::fake()->create('exploit.php', 10, 'application/x-php');
        $badResponse = $this->actingAs($owner)->post('/app/settings', [
            'name' => 'Logo Test Co',
            'default_app_locale' => 'en',
            'invoice_locale' => 'en',
            'financial_year_start_month' => 4,
            'financial_year_start_day' => 1,
            'date_format' => 'Y-m-d',
            'timezone' => 'Asia/Colombo',
            'invoice_prefix' => 'INV-',
            'invoice_next_number' => 1001,
            'invoice_number_padding' => 4,
            'logo' => $badFile,
        ]);

        $badResponse->assertSessionHasErrors(['logo']);

        // Valid PNG image
        $goodFile = UploadedFile::fake()->image('logo.png', 200, 200);
        $goodResponse = $this->actingAs($owner)->post('/app/settings', [
            'name' => 'Logo Test Co',
            'default_app_locale' => 'en',
            'invoice_locale' => 'en',
            'financial_year_start_month' => 4,
            'financial_year_start_day' => 1,
            'date_format' => 'Y-m-d',
            'timezone' => 'Asia/Colombo',
            'invoice_prefix' => 'INV-',
            'invoice_next_number' => 1001,
            'invoice_number_padding' => 4,
            'logo' => $goodFile,
        ]);

        $goodResponse->assertRedirect(route('app.settings.index'));
        $business->refresh();
        $this->assertNotNull($business->logo_path);
        Storage::disk('local')->assertExists($business->logo_path);

        // Tenant-authenticated logo endpoint returns 200
        $this->actingAs($owner)->get('/app/settings/logo')->assertStatus(200);
    }

    public function test_staff_cannot_update_settings_and_expired_subscription_blocks_updates(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $inviteService = app(EmployeeInvitationService::class);

        $res = $regService->register([
            'name' => 'Owner Perm4',
            'email' => 'owner.p4.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Perm Stage4 Co',
        ]);

        $owner = $res['user'];
        $business = $res['business'];

        $invitation = $inviteService->invite($business, $owner, 'staff.p4.' . uniqid() . '@test.lk', 'staff');
        $staff = $inviteService->accept($invitation->token, [
            'name' => 'Staff P4',
            'password' => 'StaffPass123!',
        ])['user'];

        // Staff can view settings (business.view) in read-only mode
        $this->actingAs($staff)->get('/app/settings')
            ->assertStatus(200)
            ->assertSee(__('app.settings_read_only_notice'));

        // Staff cannot update settings (business.manage) -> 403
        $this->actingAs($staff)->post('/app/settings', [
            'name' => 'Hacked',
            'default_app_locale' => 'en',
            'invoice_locale' => 'en',
            'financial_year_start_month' => 4,
            'financial_year_start_day' => 1,
            'date_format' => 'Y-m-d',
            'timezone' => 'Asia/Colombo',
            'invoice_prefix' => 'INV-',
            'invoice_next_number' => 1001,
            'invoice_number_padding' => 4,
        ])->assertStatus(403);

        // Expire subscription -> owner GET and POST to settings redirect to subscription
        $business->update([
            'trial_starts_at' => Carbon::now()->subDays(20),
            'trial_ends_at' => Carbon::now()->subDays(5),
            'subscription_status' => 'expired',
        ]);

        $this->actingAs($owner)->get('/app/settings')->assertRedirect(route('app.subscription.index'));
        $this->actingAs($owner)->post('/app/settings', [
            'name' => 'Expired Update Attempt',
        ])->assertRedirect(route('app.subscription.index'));
    }

    public function test_settings_page_renders_in_all_three_languages(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Owner Trilingual',
            'email' => 'owner.tri.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Trilingual Settings Co',
        ]);

        $owner = $res['user'];

        $this->actingAs($owner)->withSession(['locale' => 'en'])->get('/app/settings')
            ->assertStatus(200)->assertSee('Business Profile');

        $this->actingAs($owner)->withSession(['locale' => 'si'])->get('/app/settings')
            ->assertStatus(200)->assertSee('ව්‍යාපාර පැතිකඩ');

        $this->actingAs($owner)->withSession(['locale' => 'ta'])->get('/app/settings')
            ->assertStatus(200)->assertSee('வணிக சுயவிவரம்');
    }
}
