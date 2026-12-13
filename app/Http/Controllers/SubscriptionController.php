<?php

namespace App\Http\Controllers;

use App\Models\PlatformBankAccount;
use App\Models\SubscriptionPaymentReceipt;
use App\Models\SubscriptionPaymentRequest;
use App\Models\SubscriptionPlan;
use App\Services\SubscriptionPaymentService;
use App\Services\SubscriptionService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

class SubscriptionController extends Controller
{
    public function index(SubscriptionService $subscriptionService)
    {
        $business = app('current_business');

        if (!auth()->user()->hasPermission('subscription.view', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $subscriptionService->syncState($business);
        $business->refresh();

        $currentPlan = $business->currentPlan;
        $latestSubscription = $business->latestSubscription()->with('plan')->first();

        $availablePlans = SubscriptionPlan::where('is_active', true)
            ->where('billing_period', '!=', SubscriptionPlan::PERIOD_TRIAL)
            ->where('slug', '!=', 'free-trial')
            ->orderBy('sort_order', 'asc')
            ->get(['id', 'name', 'slug', 'billing_period', 'duration_months', 'description', 'price_lkr', 'price_lkr_monthly', 'price_lkr_annually', 'features']);

        $activeBankAccounts = PlatformBankAccount::active()
            ->orderBy('bank_name')
            ->get(['id', 'bank_name', 'account_holder_name', 'account_number', 'branch_name']);

        $paymentRequests = SubscriptionPaymentRequest::where('business_id', $business->id)
            ->with(['receipts'])
            ->orderByDesc('id')
            ->get();

        $pendingPaymentRequest = $paymentRequests->firstWhere('status', SubscriptionPaymentRequest::STATUS_PENDING);

        $history = $business->subscriptions()
            ->join('subscription_plans', 'business_subscriptions.plan_id', '=', 'subscription_plans.id')
            ->select([
                'business_subscriptions.id',
                'business_subscriptions.billing_cycle',
                'business_subscriptions.billing_period',
                'business_subscriptions.status',
                'business_subscriptions.starts_at',
                'business_subscriptions.ends_at',
                'business_subscriptions.trial_ends_at',
                'business_subscriptions.amount_paid',
                'business_subscriptions.price_snapshot',
                'business_subscriptions.renewal_type',
                'business_subscriptions.payment_method',
                'business_subscriptions.reference_note',
                'subscription_plans.name as plan_name',
            ])
            ->orderByDesc('business_subscriptions.id')
            ->get();

        $remainingTrialHours = 0;
        if ($business->isTrialActive() && $business->trial_ends_at) {
            $remainingTrialHours = max(0, (int) Carbon::now()->diffInHours($business->trial_ends_at, false));
        }

        $isExpired = $business->isTrialExpired() && !$business->hasActiveSubscription();
        $startDate = $business->isTrialActive()
            ? $business->trial_starts_at
            : ($latestSubscription?->starts_at ?? $business->trial_starts_at);
        $expiryDate = $business->isTrialActive()
            ? $business->trial_ends_at
            : ($latestSubscription?->ends_at ?? $latestSubscription?->trial_ends_at ?? $business->trial_ends_at);

        $remainingDays = 0;
        if ($business->isTrialActive()) {
            $remainingDays = $business->daysRemainingInTrial();
        } elseif ($business->hasActiveSubscription() && $latestSubscription?->ends_at) {
            $remainingDays = max(0, (int) Carbon::now()->startOfDay()->diffInDays($latestSubscription->ends_at->copy()->startOfDay(), false));
        }

        $renewalStatus = 'active';
        if ($pendingPaymentRequest) {
            $renewalStatus = 'pending_review';
        } elseif ($isExpired) {
            $renewalStatus = 'expired';
        } elseif ($remainingDays <= 3) {
            $renewalStatus = 'expiring_soon';
        }

        $canManageSubscription = auth()->user()->hasPermission('subscription.manage', $business->id);

        return view('app.subscription', compact(
            'business',
            'currentPlan',
            'latestSubscription',
            'availablePlans',
            'activeBankAccounts',
            'paymentRequests',
            'pendingPaymentRequest',
            'history',
            'remainingTrialHours',
            'isExpired',
            'startDate',
            'expiryDate',
            'remainingDays',
            'renewalStatus',
            'canManageSubscription'
        ));
    }

    public function storePaymentRequest(Request $request, SubscriptionPaymentService $paymentService)
    {
        $business = app('current_business');

        if (!auth()->user()->hasPermission('subscription.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $validated = $request->validate([
            'subscription_plan_id' => ['required', 'integer'],
            'platform_bank_account_id' => ['required', 'integer'],
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        try {
            $paymentService->submitNewRequest(
                $business,
                auth()->user(),
                (int) $validated['subscription_plan_id'],
                (int) $validated['platform_bank_account_id'],
                $request->file('receipt')
            );
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['payment' => $e->getMessage()]);
        }

        return redirect()
            ->route('app.subscription.index')
            ->with('status', __('app.sub_payment_submitted'));
    }

    public function resubmitPaymentRequest(
        Request $request,
        int $paymentRequest,
        SubscriptionPaymentService $paymentService
    ) {
        $business = app('current_business');

        if (!auth()->user()->hasPermission('subscription.manage', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $paymentRequestModel = SubscriptionPaymentRequest::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->findOrFail($paymentRequest);

        $request->validate([
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        try {
            $paymentService->resubmitReceipt(
                $paymentRequestModel,
                $business,
                auth()->user(),
                $request->file('receipt')
            );
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        }

        return redirect()
            ->route('app.subscription.index')
            ->with('status', __('app.sub_payment_resubmitted'));
    }

    public function downloadReceipt(int $receipt)
    {
        $business = app('current_business');

        if (!auth()->user()->hasPermission('subscription.view', $business->id)) {
            abort(403, __('app.unauthorized_permission'));
        }

        $receiptModel = SubscriptionPaymentReceipt::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->findOrFail($receipt);

        $disk = Storage::disk($receiptModel->storage_disk);
        if (!$disk->exists($receiptModel->file_path)) {
            abort(404);
        }

        return $disk->response($receiptModel->file_path, $receiptModel->original_filename, [
            'Content-Type' => $receiptModel->mime_type,
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }
}
