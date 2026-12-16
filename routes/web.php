<?php

use App\Http\Controllers\Admin\AdminBankAccountController;
use App\Http\Controllers\Admin\AdminBusinessController;
use App\Http\Controllers\Admin\AdminSubscriptionPaymentController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminPlanController;
use App\Http\Controllers\Admin\AdminVatRuleController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BusinessSettingsController;
use App\Http\Controllers\CommercialInvoiceController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ModulePlaceholderController;
use App\Http\Controllers\ProductCategoryController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\TaxInvoiceController;
use App\Http\Controllers\TeamController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Marketing & Information Routes
|--------------------------------------------------------------------------
*/
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/pricing', [HomeController::class, 'pricing'])->name('pricing');
Route::get('/features', [HomeController::class, 'features'])->name('features');
Route::get('/about', [HomeController::class, 'about'])->name('about');
Route::get('/contact', [HomeController::class, 'contact'])->name('contact');
Route::post('/contact', [HomeController::class, 'submitContact'])->name('contact.submit')->middleware('throttle:5,1');
Route::get('/terms', [HomeController::class, 'terms'])->name('terms');
Route::get('/privacy', [HomeController::class, 'privacy'])->name('privacy');
Route::get('/sitemap.xml', [HomeController::class, 'sitemap'])->name('sitemap');
Route::get('/locale/{locale}', [HomeController::class, 'setLocale'])->name('locale.set');

/*
|--------------------------------------------------------------------------
| Authentication Routes
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

/*
|--------------------------------------------------------------------------
| Business Application (Tenant Scoped & Subscription Aware)
|--------------------------------------------------------------------------
*/
Route::prefix('app')->name('app.')->middleware(['auth', 'tenant', 'subscription'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Business Profile & Tax Settings
    Route::get('/settings', [BusinessSettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings', [BusinessSettingsController::class, 'update'])->name('settings.update');
    Route::get('/settings/logo', [BusinessSettingsController::class, 'logo'])->name('settings.logo');

    // Team & Roles
    Route::get('/team', [TeamController::class, 'index'])->name('team.index');
    Route::post('/team/invite', [TeamController::class, 'invite'])->name('team.invite');

    // Subscription & 7-day trial management + customer payment submission
    Route::get('/subscription', [SubscriptionController::class, 'index'])->name('subscription.index');
    Route::post('/subscription/payment-requests', [SubscriptionController::class, 'storePaymentRequest'])->name('subscription.payment-requests.store');
    Route::post('/subscription/payment-requests/{paymentRequest}/resubmit', [SubscriptionController::class, 'resubmitPaymentRequest'])->name('subscription.payment-requests.resubmit');
    Route::get('/subscription/receipts/{receipt}', [SubscriptionController::class, 'downloadReceipt'])->name('subscription.receipts.show');

    // Audit Trails
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');

    // Customers (Stage 6)
    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('/customers/create', [CustomerController::class, 'create'])->name('customers.create');
    Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
    Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
    Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
    Route::post('/customers/{customer}/toggle-status', [CustomerController::class, 'toggleStatus'])->name('customers.toggle-status');

    // Products & Services (Stage 6)
    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
    Route::post('/products', [ProductController::class, 'store'])->name('products.store');
    Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show');
    Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
    Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
    Route::post('/products/{product}/toggle-status', [ProductController::class, 'toggleStatus'])->name('products.toggle-status');

    Route::get('/product-categories', [ProductCategoryController::class, 'index'])->name('product-categories.index');
    Route::post('/product-categories', [ProductCategoryController::class, 'store'])->name('product-categories.store');
    Route::put('/product-categories/{productCategory}', [ProductCategoryController::class, 'update'])->name('product-categories.update');
    Route::post('/product-categories/{productCategory}/toggle-status', [ProductCategoryController::class, 'toggleStatus'])->name('product-categories.toggle-status');

    // Tax Invoices (Stage 7)
    Route::get('/tax-invoices', [TaxInvoiceController::class, 'index'])->name('tax-invoices.index');
    Route::get('/tax-invoices/create', [TaxInvoiceController::class, 'create'])->name('tax-invoices.create');
    Route::post('/tax-invoices', [TaxInvoiceController::class, 'store'])->name('tax-invoices.store');
    Route::get('/tax-invoices/{taxInvoice}', [TaxInvoiceController::class, 'show'])->name('tax-invoices.show');
    Route::get('/tax-invoices/{taxInvoice}/edit', [TaxInvoiceController::class, 'edit'])->name('tax-invoices.edit');
    Route::put('/tax-invoices/{taxInvoice}', [TaxInvoiceController::class, 'update'])->name('tax-invoices.update');
    Route::post('/tax-invoices/{taxInvoice}/issue', [TaxInvoiceController::class, 'issue'])->name('tax-invoices.issue');
    Route::get('/tax-invoices/{taxInvoice}/pdf', [TaxInvoiceController::class, 'pdf'])->name('tax-invoices.pdf');
    Route::post('/tax-invoices/quick-product', [TaxInvoiceController::class, 'quickStoreProduct'])->name('tax-invoices.quick-product');
    Route::post('/tax-invoices/quick-category', [TaxInvoiceController::class, 'quickStoreCategory'])->name('tax-invoices.quick-category');

    // Commercial Invoices (Stage 9)
    Route::get('/commercial-invoices', [CommercialInvoiceController::class, 'index'])->name('commercial-invoices.index');
    Route::get('/commercial-invoices/create', [CommercialInvoiceController::class, 'create'])->name('commercial-invoices.create');
    Route::post('/commercial-invoices', [CommercialInvoiceController::class, 'store'])->name('commercial-invoices.store');
    Route::get('/commercial-invoices/{commercialInvoice}', [CommercialInvoiceController::class, 'show'])->name('commercial-invoices.show');
    Route::get('/commercial-invoices/{commercialInvoice}/edit', [CommercialInvoiceController::class, 'edit'])->name('commercial-invoices.edit');
    Route::put('/commercial-invoices/{commercialInvoice}', [CommercialInvoiceController::class, 'update'])->name('commercial-invoices.update');
    Route::post('/commercial-invoices/{commercialInvoice}/issue', [CommercialInvoiceController::class, 'issue'])->name('commercial-invoices.issue');
    Route::post('/commercial-invoices/{commercialInvoice}/cancel', [CommercialInvoiceController::class, 'cancel'])->name('commercial-invoices.cancel');
    Route::delete('/commercial-invoices/{commercialInvoice}', [CommercialInvoiceController::class, 'destroy'])->name('commercial-invoices.destroy');
    Route::get('/commercial-invoices/{commercialInvoice}/pdf', [CommercialInvoiceController::class, 'pdf'])->name('commercial-invoices.pdf');

    // Upcoming Module Placeholders (Stage 8+)
    Route::get('/modules/{module}', [ModulePlaceholderController::class, 'show'])->name('modules.show');
});

/*
|--------------------------------------------------------------------------
| CurtissTax Super Admin Application
|--------------------------------------------------------------------------
*/
Route::prefix('admin')->name('admin.')->middleware(['auth', 'superadmin'])->group(function () {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/businesses', [AdminBusinessController::class, 'index'])->name('businesses.index');
    Route::post('/businesses/{business}/toggle-status', [AdminBusinessController::class, 'toggleStatus'])->name('businesses.toggle-status');
    Route::get('/businesses/{business}/subscription', [AdminBusinessController::class, 'subscription'])->name('businesses.subscription');
    Route::post('/businesses/{business}/subscription/adjust', [AdminBusinessController::class, 'adjustSubscription'])->name('businesses.subscription.adjust');
    Route::get('/plans', [AdminPlanController::class, 'index'])->name('plans.index');
    Route::put('/plans/{subscriptionPlan}', [AdminPlanController::class, 'update'])->name('plans.update');
    Route::post('/plans/{subscriptionPlan}/toggle-status', [AdminPlanController::class, 'toggleStatus'])->name('plans.toggle-status');
    Route::get('/bank-accounts', [AdminBankAccountController::class, 'index'])->name('bank-accounts.index');
    Route::post('/bank-accounts', [AdminBankAccountController::class, 'store'])->name('bank-accounts.store');
    Route::put('/bank-accounts/{bankAccount}', [AdminBankAccountController::class, 'update'])->name('bank-accounts.update');
    Route::post('/bank-accounts/{bankAccount}/toggle-status', [AdminBankAccountController::class, 'toggleStatus'])->name('bank-accounts.toggle-status');
    Route::get('/subscription-payments', [AdminSubscriptionPaymentController::class, 'index'])->name('subscription-payments.index');
    Route::get('/subscription-payments/{paymentRequest}', [AdminSubscriptionPaymentController::class, 'show'])->name('subscription-payments.show');
    Route::post('/subscription-payments/{paymentRequest}/approve', [AdminSubscriptionPaymentController::class, 'approve'])->name('subscription-payments.approve');
    Route::post('/subscription-payments/{paymentRequest}/reject', [AdminSubscriptionPaymentController::class, 'reject'])->name('subscription-payments.reject');
    Route::get('/subscription-payments/receipts/{receipt}', [AdminSubscriptionPaymentController::class, 'downloadReceipt'])->name('subscription-payments.receipts.show');
    Route::get('/vat-rules', [AdminVatRuleController::class, 'index'])->name('vat-rules.index');
    Route::post('/vat-rules', [AdminVatRuleController::class, 'store'])->name('vat-rules.store');
    Route::post('/vat-rules/{vatRule}/toggle', [AdminVatRuleController::class, 'toggle'])->name('vat-rules.toggle');
});
