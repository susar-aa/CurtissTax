<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\VatRule;
use App\Services\BusinessRegistrationService;
use App\Services\EmployeeInvitationService;
use App\Services\VatRuleService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class CustomersAndProductsStage6Test extends TestCase
{
    public function test_customer_crud_duplicate_detection_search_filter_and_audit_logs(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Cust Owner',
            'email' => 'cust.owner.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Cust Test Co',
        ]);

        $owner = $res['user'];
        $business = $res['business'];

        // Create Business Customer
        $createResp = $this->actingAs($owner)->post('/app/customers', [
            'customer_type' => 'business',
            'customer_code' => 'CUST-001',
            'name' => 'Ceylon Retail Ltd',
            'contact_person' => 'Nimal Perera',
            'tin' => '100200300',
            'is_vat_registered' => '1',
            'vat_number' => '100200300-7000',
            'phone' => '+94 11 555 1234',
            'email' => 'accounts@ceylonretail.test',
            'billing_address_line1' => '10 Galle Road',
            'city' => 'Colombo',
            'district' => 'Colombo',
            'country' => 'LK',
            'has_shipping_address' => '1',
            'shipping_address_line1' => '25 Warehouse Rd',
            'shipping_city' => 'Kelaniya',
            'shipping_country' => 'LK',
        ]);

        $customer = Customer::where('business_id', $business->id)->where('customer_code', 'CUST-001')->firstOrFail();
        $createResp->assertRedirect(route('app.customers.show', $customer));
        $this->assertTrue($customer->has_shipping_address);
        $this->assertDatabaseHas('audit_logs', [
            'business_id' => $business->id,
            'event' => 'customer_created',
            'auditable_id' => $customer->id,
        ]);

        // Duplicate customer_code or tin rejected; shared contact email is allowed for legitimate branches/subsidiaries
        $this->actingAs($owner)->post('/app/customers', [
            'customer_type' => 'individual',
            'customer_code' => 'CUST-001',
            'name' => 'Duplicate Code',
            'tin' => '100200300',
            'email' => 'accounts@ceylonretail.test',
            'country' => 'LK',
        ])->assertSessionHasErrors(['customer_code', 'tin']);

        // Legitimate second branch customer sharing contact email succeeds
        $this->actingAs($owner)->post('/app/customers', [
            'customer_type' => 'business',
            'customer_code' => 'CUST-002',
            'name' => 'Ceylon Retail Kandy Branch',
            'email' => 'accounts@ceylonretail.test',
            'country' => 'LK',
        ])->assertRedirect();

        // Update customer
        $this->actingAs($owner)->put("/app/customers/{$customer->id}", [
            'customer_type' => 'business',
            'customer_code' => 'CUST-001',
            'name' => 'Ceylon Retail PLC',
            'tin' => '100200300',
            'is_vat_registered' => '1',
            'vat_number' => '100200300-7000',
            'email' => 'accounts@ceylonretail.test',
            'country' => 'LK',
        ])->assertRedirect(route('app.customers.show', $customer));

        $this->assertEquals('Ceylon Retail PLC', $customer->fresh()->name);
        $this->assertDatabaseHas('audit_logs', [
            'business_id' => $business->id,
            'event' => 'customer_updated',
            'auditable_id' => $customer->id,
        ]);

        // Deactivate customer (safe deactivation instead of deletion)
        $this->actingAs($owner)->post("/app/customers/{$customer->id}/toggle-status")
            ->assertRedirect();
        $this->assertFalse($customer->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', [
            'business_id' => $business->id,
            'event' => 'customer_deactivated',
            'auditable_id' => $customer->id,
        ]);

        // Search & filter
        $this->actingAs($owner)->get('/app/customers?search=Ceylon&status=inactive')
            ->assertStatus(200)
            ->assertSee('Ceylon Retail PLC');
    }

    public function test_product_and_category_crud_vat_rule_linking_and_financial_services_rejection(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Prod Owner',
            'email' => 'prod.owner.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Prod Test Co',
        ]);

        $owner = $res['user'];
        $business = $res['business'];

        // Create Category
        $this->actingAs($owner)->post('/app/product-categories', [
            'name' => 'Consulting Services',
            'description' => 'Advisory and software services',
        ])->assertRedirect(route('app.products.index'));

        $category = ProductCategory::where('business_id', $business->id)->where('name', 'Consulting Services')->firstOrFail();

        $stdRule = VatRule::where('code', 'SL_STD_2024')->firstOrFail();
        $finRule = VatRule::where('code', 'SL_FIN_2026')->firstOrFail();

        // Financial-services VAT rule cannot be assigned to an invoiceable product/service
        $this->actingAs($owner)->post('/app/products', [
            'item_type' => 'service',
            'code' => 'SRV-FIN',
            'name' => 'Blocked Financial Item',
            'category_id' => $category->id,
            'unit_of_measure' => 'hrs',
            'selling_price' => '5000.00',
            'vat_rule_id' => $finRule->id,
        ])->assertSessionHasErrors(['vat_rule_id']);

        // Create valid service linked to SL_STD_2024
        $this->actingAs($owner)->post('/app/products', [
            'item_type' => 'service',
            'code' => 'SRV-001',
            'name' => 'Software Architecture Review',
            'category_id' => $category->id,
            'unit_of_measure' => 'hrs',
            'selling_price' => '15000.00',
            'vat_rule_id' => $stdRule->id,
        ])->assertRedirect();

        $product = Product::where('business_id', $business->id)->where('code', 'SRV-001')->firstOrFail();
        $this->assertEquals('standard', $product->vat_category);
        $this->assertEquals('goods_and_services', $product->vat_supply_type);
        $this->assertEquals($stdRule->id, $product->vat_rule_id);

        // Duplicate product code rejected within same business
        $this->actingAs($owner)->post('/app/products', [
            'item_type' => 'product',
            'code' => 'SRV-001',
            'name' => 'Duplicate Code Item',
            'unit_of_measure' => 'pcs',
            'selling_price' => '1000.00',
            'vat_rule_id' => $stdRule->id,
        ])->assertSessionHasErrors(['code']);

        // Toggle status & audit log
        $this->actingAs($owner)->post("/app/products/{$product->id}/toggle-status")
            ->assertRedirect();
        $this->assertFalse($product->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', [
            'business_id' => $business->id,
            'event' => 'product_deactivated',
            'auditable_id' => $product->id,
        ]);
    }

    public function test_tenant_isolation_and_idor_protection_for_customers_and_products(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $resA = $regService->register([
            'name' => 'Tenant A',
            'email' => 'ta.s6.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Tenant A Corp',
        ]);
        $resB = $regService->register([
            'name' => 'Tenant B',
            'email' => 'tb.s6.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Tenant B Corp',
        ]);

        $stdRule = VatRule::where('code', 'SL_STD_2024')->firstOrFail();

        $custB = Customer::create([
            'business_id' => $resB['business']->id,
            'customer_type' => 'business',
            'customer_code' => 'B-CUST-1',
            'name' => 'Secret B Customer',
            'country' => 'LK',
        ]);

        $prodB = Product::create([
            'business_id' => $resB['business']->id,
            'item_type' => 'product',
            'code' => 'B-PRD-1',
            'name' => 'Secret B Product',
            'unit_of_measure' => 'pcs',
            'selling_price' => '999.00',
            'vat_category' => $stdRule->category,
            'vat_supply_type' => $stdRule->supply_type,
            'vat_rule_id' => $stdRule->id,
        ]);

        // Tenant A cannot view, edit, update, or toggle Tenant B's customer or product (global scope -> 404 or 403)
        $respCust = $this->actingAs($resA['user'])->get("/app/customers/{$custB->id}");
        $this->assertContains($respCust->getStatusCode(), [403, 404]);

        $respProd = $this->actingAs($resA['user'])->get("/app/products/{$prodB->id}");
        $this->assertContains($respProd->getStatusCode(), [403, 404]);

        $this->actingAs($resA['user'])->get('/app/customers')
            ->assertStatus(200)
            ->assertDontSee('Secret B Customer');

        $this->actingAs($resA['user'])->get('/app/products')
            ->assertStatus(200)
            ->assertDontSee('Secret B Product');
    }

    public function test_staff_permissions_and_expired_subscription_read_only_enforcement(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $inviteService = app(EmployeeInvitationService::class);

        $res = $regService->register([
            'name' => 'Owner S6 Perm',
            'email' => 'owner.s6p.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'S6 Perm Co',
        ]);

        $owner = $res['user'];
        $business = $res['business'];

        $invitation = $inviteService->invite($business, $owner, 'staff.s6.' . uniqid() . '@test.lk', 'staff');
        $staff = $inviteService->accept($invitation->token, [
            'name' => 'Staff S6',
            'password' => 'StaffPass123!',
        ])['user'];

        // Staff can view customers and products index (customers.view / products.view)
        $this->actingAs($staff)->get('/app/customers')->assertStatus(200);
        $this->actingAs($staff)->get('/app/products')->assertStatus(200);

        // Staff blocked (403) from creating customers, products, or categories
        $this->actingAs($staff)->get('/app/customers/create')->assertStatus(403);
        $this->actingAs($staff)->post('/app/customers', ['name' => 'Nope'])->assertStatus(403);
        $this->actingAs($staff)->get('/app/products/create')->assertStatus(403);
        $this->actingAs($staff)->post('/app/products', ['name' => 'Nope'])->assertStatus(403);
        $this->actingAs($staff)->post('/app/product-categories', ['name' => 'Nope'])->assertStatus(403);

        // Expire subscription -> owner GET and POST to business modules redirect to subscription
        $business->update([
            'trial_starts_at' => Carbon::now()->subDays(20),
            'trial_ends_at' => Carbon::now()->subDays(5),
            'subscription_status' => 'expired',
        ]);

        $this->actingAs($owner)->get('/app/customers')->assertRedirect(route('app.subscription.index'));
        $this->actingAs($owner)->get('/app/products')->assertRedirect(route('app.subscription.index'));
        $this->actingAs($owner)->post('/app/customers', ['name' => 'Blocked'])->assertRedirect(route('app.subscription.index'));
        $this->actingAs($owner)->post('/app/products', ['name' => 'Blocked'])->assertRedirect(route('app.subscription.index'));
    }

    public function test_stage6_1_cross_business_category_assignment_idor_and_deletion_protection(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $resA = $regService->register([
            'name' => 'Owner A61',
            'email' => 'a61.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Alpha 61 Corp',
        ]);
        $resB = $regService->register([
            'name' => 'Owner B61',
            'email' => 'b61.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Beta 61 Corp',
        ]);

        $catB = ProductCategory::create([
            'business_id' => $resB['business']->id,
            'name' => 'Beta Exclusive Category',
            'is_active' => true,
        ]);

        $stdRule = VatRule::where('code', 'SL_STD_2024')->firstOrFail();

        // 1. HTTP attempt to assign Business B's category to Business A's product fails validation
        $this->actingAs($resA['user'])->post('/app/products', [
            'item_type' => 'product',
            'code' => 'A-PRD-CROSS',
            'name' => 'Cross Cat Attempt',
            'category_id' => $catB->id,
            'unit_of_measure' => 'pcs',
            'selling_price' => '500.00',
            'vat_rule_id' => $stdRule->id,
        ])->assertSessionHasErrors(['category_id']);

        // 2. Programmatic model-level attempt to assign Business B's category throws LogicException
        $caughtCross = false;
        try {
            Product::create([
                'business_id' => $resA['business']->id,
                'category_id' => $catB->id,
                'item_type' => 'product',
                'code' => 'A-PRD-MODEL',
                'name' => 'Model Cross Cat',
                'unit_of_measure' => 'pcs',
                'selling_price' => '100.00',
                'vat_category' => $stdRule->category,
                'vat_supply_type' => $stdRule->supply_type,
                'vat_rule_id' => $stdRule->id,
            ]);
        } catch (LogicException $e) {
            $caughtCross = true;
        }
        $this->assertTrue($caughtCross);

        // 3. IDOR attempts on edit/update/toggleStatus for customer, product, and category
        $custB = Customer::create([
            'business_id' => $resB['business']->id,
            'customer_type' => 'business',
            'customer_code' => 'B-IDOR-1',
            'name' => 'Beta IDOR Cust',
            'country' => 'LK',
        ]);
        $prodB = Product::create([
            'business_id' => $resB['business']->id,
            'item_type' => 'product',
            'code' => 'B-IDOR-P1',
            'name' => 'Beta IDOR Prod',
            'unit_of_measure' => 'pcs',
            'selling_price' => '100.00',
            'vat_category' => $stdRule->category,
            'vat_supply_type' => $stdRule->supply_type,
            'vat_rule_id' => $stdRule->id,
        ]);

        foreach ([
            ['GET', "/app/customers/{$custB->id}/edit"],
            ['PUT', "/app/customers/{$custB->id}"],
            ['POST', "/app/customers/{$custB->id}/toggle-status"],
            ['GET', "/app/products/{$prodB->id}/edit"],
            ['PUT', "/app/products/{$prodB->id}"],
            ['POST', "/app/products/{$prodB->id}/toggle-status"],
            ['PUT', "/app/product-categories/{$catB->id}"],
            ['POST', "/app/product-categories/{$catB->id}/toggle-status"],
        ] as [$method, $uri]) {
            $resp = $this->actingAs($resA['user'])->call($method, $uri, ['name' => 'Tamper']);
            $this->assertContains($resp->getStatusCode(), [403, 404], "Failed IDOR check on {$method} {$uri}");
        }

        // 4. Deletion guards on Customer, Product, and ProductCategory
        foreach ([$custB, $prodB, $catB] as $model) {
            $caughtDel = false;
            try {
                $model->delete();
            } catch (LogicException $e) {
                $caughtDel = true;
            }
            $this->assertTrue($caughtDel);
        }
    }

    public function test_stage6_1_vat_classification_server_resolution_and_deactivated_rule_preservation(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'VAT Class Owner',
            'email' => 'vatclass.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'VAT Class Co',
        ]);

        $owner = $res['user'];
        $business = $res['business'];
        $stdRule = VatRule::where('code', 'SL_STD_2024')->firstOrFail();

        // Client submits conflicting vat_category / vat_supply_type — server must resolve from vat_rule_id
        $this->actingAs($owner)->post('/app/products', [
            'item_type' => 'product',
            'code' => 'PRD-SERVER-RES',
            'name' => 'Server Resolved Item',
            'unit_of_measure' => 'pcs',
            'selling_price' => '2500.00',
            'vat_rule_id' => $stdRule->id,
            'vat_category' => 'exempt',
            'vat_supply_type' => 'tampered_type',
        ])->assertRedirect();

        $product = Product::where('business_id', $business->id)->where('code', 'PRD-SERVER-RES')->firstOrFail();
        $this->assertEquals('standard', $product->vat_category);
        $this->assertEquals('goods_and_services', $product->vat_supply_type);

        // Deactivate a historical/existing VAT rule and verify existing product can still be updated while preserving it
        $admin = \App\Models\User::create([
            'name' => 'SA Rule Toggle',
            'email' => 'sa.s61.' . uniqid() . '@curtisstax.test',
            'password' => bcrypt('AdminPass123!'),
            'is_super_admin' => true,
            'status' => 'active',
        ]);
        $ruleService = app(VatRuleService::class);
        $ruleService->toggleStatus($stdRule, $admin);

        try {
            // Existing product keeps its classification and can update price/name
            $this->actingAs($owner)->put("/app/products/{$product->id}", [
                'item_type' => 'product',
                'code' => 'PRD-SERVER-RES',
                'name' => 'Server Resolved Item Updated',
                'unit_of_measure' => 'pcs',
                'selling_price' => '3000.00',
                'vat_rule_id' => $stdRule->id,
            ])->assertRedirect(route('app.products.show', $product));

            $this->assertEquals('Server Resolved Item Updated', $product->fresh()->name);

            // New product CANNOT be assigned the deactivated rule
            $this->actingAs($owner)->post('/app/products', [
                'item_type' => 'product',
                'code' => 'PRD-NEW-DEACT',
                'name' => 'New Item Blocked',
                'unit_of_measure' => 'pcs',
                'selling_price' => '1000.00',
                'vat_rule_id' => $stdRule->id,
            ])->assertSessionHasErrors(['vat_rule_id']);
        } finally {
            $ruleService->toggleStatus($stdRule->fresh(), $admin);
        }
    }

    public function test_stage6_1_category_crud_permissions_and_audit_logs(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $res = $regService->register([
            'name' => 'Cat Owner',
            'email' => 'cat.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'Category Co',
        ]);

        $owner = $res['user'];
        $business = $res['business'];

        $this->actingAs($owner)->get('/app/product-categories')->assertStatus(200);

        $this->actingAs($owner)->post('/app/product-categories', [
            'name' => 'Hardware',
            'description' => 'Physical hardware',
        ])->assertRedirect();

        $cat = ProductCategory::where('business_id', $business->id)->where('name', 'Hardware')->firstOrFail();

        $this->actingAs($owner)->put("/app/product-categories/{$cat->id}", [
            'name' => 'IT Hardware',
            'description' => 'Updated desc',
        ])->assertRedirect();

        $this->assertEquals('IT Hardware', $cat->fresh()->name);
        $this->assertDatabaseHas('audit_logs', [
            'business_id' => $business->id,
            'event' => 'product_category_updated',
            'auditable_id' => $cat->id,
        ]);

        $this->actingAs($owner)->post("/app/product-categories/{$cat->id}/toggle-status")->assertRedirect();
        $this->assertFalse($cat->fresh()->is_active);
    }

    public function test_stage6_2_database_composite_fk_and_null_category_and_tin_constraints(): void
    {
        $regService = app(BusinessRegistrationService::class);
        $resA = $regService->register([
            'name' => 'DB Owner A',
            'email' => 'dba.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'DB Alpha Corp',
        ]);
        $resB = $regService->register([
            'name' => 'DB Owner B',
            'email' => 'dbb.' . uniqid() . '@test.lk',
            'password' => 'Password123!',
            'business_name' => 'DB Beta Corp',
        ]);

        $bizA = $resA['business'];
        $bizB = $resB['business'];
        $stdRule = VatRule::where('code', 'SL_STD_2024')->firstOrFail();

        $catA = ProductCategory::create(['business_id' => $bizA->id, 'name' => 'Cat A', 'is_active' => true]);
        $catB = ProductCategory::create(['business_id' => $bizB->id, 'name' => 'Cat B', 'is_active' => true]);

        // 1. Cross-business category rejected at raw MariaDB level by composite FK products_biz_cat_fk
        $caughtDbFk = false;
        try {
            DB::table('products')->insert([
                'business_id' => $bizA->id,
                'category_id' => $catB->id,
                'item_type' => 'product',
                'code' => 'DB-CROSS-1',
                'name' => 'Cross FK Test',
                'unit_of_measure' => 'pcs',
                'selling_price' => 100.00,
                'vat_category' => $stdRule->category,
                'vat_supply_type' => $stdRule->supply_type,
                'vat_rule_id' => $stdRule->id,
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $e) {
            $caughtDbFk = true;
            $this->assertStringContainsString('products_biz_cat_fk', $e->getMessage());
        }
        $this->assertTrue($caughtDbFk);

        // 2. Same-business category & NULL category accepted
        $prodWithCat = Product::create([
            'business_id' => $bizA->id,
            'category_id' => $catA->id,
            'item_type' => 'product',
            'code' => 'DB-SAME-1',
            'name' => 'Same Biz Cat',
            'unit_of_measure' => 'pcs',
            'selling_price' => '100.00',
            'vat_category' => $stdRule->category,
            'vat_supply_type' => $stdRule->supply_type,
            'vat_rule_id' => $stdRule->id,
        ]);
        $this->assertEquals($catA->id, $prodWithCat->category_id);

        $prodNullCat = Product::create([
            'business_id' => $bizA->id,
            'category_id' => null,
            'item_type' => 'product',
            'code' => 'DB-NULL-1',
            'name' => 'Null Cat Product',
            'unit_of_measure' => 'pcs',
            'selling_price' => '100.00',
            'vat_category' => $stdRule->category,
            'vat_supply_type' => $stdRule->supply_type,
            'vat_rule_id' => $stdRule->id,
        ]);
        $this->assertNull($prodNullCat->category_id);

        // 3. Deactivate catA: existing product retains it on edit, but new product cannot assign it
        $this->actingAs($resA['user'])->post("/app/product-categories/{$catA->id}/toggle-status")->assertRedirect();
        $this->assertFalse($catA->fresh()->is_active);

        $this->actingAs($resA['user'])->put("/app/products/{$prodWithCat->id}", [
            'item_type' => 'product',
            'code' => 'DB-SAME-1',
            'name' => 'Same Biz Cat Updated',
            'category_id' => $catA->id,
            'unit_of_measure' => 'pcs',
            'selling_price' => '150.00',
            'vat_rule_id' => $stdRule->id,
        ])->assertRedirect();
        $this->assertEquals($catA->id, $prodWithCat->fresh()->category_id);

        $this->actingAs($resA['user'])->post('/app/products', [
            'item_type' => 'product',
            'code' => 'DB-INACT-CAT',
            'name' => 'Blocked Inactive Cat',
            'category_id' => $catA->id,
            'unit_of_measure' => 'pcs',
            'selling_price' => '100.00',
            'vat_rule_id' => $stdRule->id,
        ])->assertSessionHasErrors(['category_id']);

        // 4. Customer TIN uniqueness: duplicate in same business rejected at DB level, allowed in other business, multiple NULLs allowed
        Customer::create([
            'business_id' => $bizA->id,
            'customer_type' => 'business',
            'customer_code' => 'TIN-A1',
            'name' => 'Cust A1',
            'tin' => '100999888',
            'country' => 'LK',
        ]);

        $caughtDupTin = false;
        try {
            DB::table('customers')->insert([
                'business_id' => $bizA->id,
                'customer_type' => 'business',
                'customer_code' => 'TIN-A2',
                'name' => 'Cust A2 Dup TIN',
                'tin' => '100999888',
                'country' => 'LK',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $e) {
            $caughtDupTin = true;
            $this->assertStringContainsString('customers_biz_tin_uq', $e->getMessage());
        }
        $this->assertTrue($caughtDupTin);

        // Same TIN permitted in separate business B
        $custB = Customer::create([
            'business_id' => $bizB->id,
            'customer_type' => 'business',
            'customer_code' => 'TIN-B1',
            'name' => 'Cust B1',
            'tin' => '100999888',
            'country' => 'LK',
        ]);
        $this->assertEquals('100999888', $custB->tin);

        // Multiple NULL / empty-string TINs permitted in same business A
        $this->actingAs($resA['user'])->post('/app/customers', [
            'customer_type' => 'individual',
            'customer_code' => 'NULL-TIN-1',
            'name' => 'No TIN 1',
            'tin' => '',
            'country' => 'LK',
        ])->assertRedirect();

        $this->actingAs($resA['user'])->post('/app/customers', [
            'customer_type' => 'individual',
            'customer_code' => 'NULL-TIN-2',
            'name' => 'No TIN 2',
            'tin' => '   ',
            'country' => 'LK',
        ])->assertRedirect();

        $this->assertEquals(2, Customer::where('business_id', $bizA->id)->whereNull('tin')->count());
    }
}
