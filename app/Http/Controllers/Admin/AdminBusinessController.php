<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\SubscriptionManualAdjustment;
use App\Models\SubscriptionPlan;
use App\Services\SubscriptionService;
use DomainException;
use Illuminate\Http\Request;
use InvalidArgumentException;

class AdminBusinessController extends Controller
{
    public function index(Request $request)
    {
        $query = Business::leftJoin('users', 'businesses.created_by_user_id', '=', 'users.id')
            ->leftJoin('subscription_plans', 'businesses.current_plan_id', '=', 'subscription_plans.id')
            ->select([
                'businesses.id',
                'businesses.uuid',
                'businesses.name',
                'businesses.tin',
                'businesses.vat_number',
                'businesses.is_vat_registered',
                'businesses.status',
                'businesses.subscription_status',
                'businesses.trial_starts_at',
                'businesses.trial_ends_at',
                'businesses.created_at',
                'users.name as owner_name',
                'users.email as owner_email',
                'subscription_plans.name as plan_name',
            ]);

        if ($request->filled('status')) {
            $query->where('businesses.status', $request->query('status'));
        }

        if ($request->filled('subscription')) {
            $query->where('businesses.subscription_status', $request->query('subscription'));
        }

        if ($request->filled('search')) {
            $term = $request->query('search');
            // Avoid leading wildcards where possible; trailing wildcard used
            $query->where('businesses.name', 'LIKE', $term . '%');
        }

        $businesses = $query->orderBy('businesses.created_at', 'desc')
            ->paginate(15)
            ->withQueryString();

        return view('admin.businesses.index', compact('businesses'));
    }

    public function toggleStatus(Business $business)
    {
        $oldStatus = $business->status;
        $newStatus = $oldStatus === 'active' ? 'suspended' : 'active';

        $business->update(['status' => $newStatus]);

        AuditLog::log('admin_business_status_toggled', $business, ['status' => $oldStatus], ['status' => $newStatus]);

        return redirect()->back()
            ->with('success', "Business {$business->name} status changed to {$newStatus}");
    }

    public function subscription(Business $business, SubscriptionService $subscriptionService)
    {
        $subscriptionService->syncState($business);
        $business->refresh()->load(['currentPlan', 'latestSubscription.plan', 'owner']);

        $plans = SubscriptionPlan::where('is_active', true)
            ->whereIn('billing_period', [SubscriptionPlan::PERIOD_MONTHLY, SubscriptionPlan::PERIOD_YEARLY])
            ->orderBy('sort_order', 'asc')
            ->get();

        $ledger = $business->subscriptions()
            ->join('subscription_plans', 'business_subscriptions.plan_id', '=', 'subscription_plans.id')
            ->select([
                'business_subscriptions.id',
                'business_subscriptions.billing_period',
                'business_subscriptions.status',
                'business_subscriptions.starts_at',
                'business_subscriptions.ends_at',
                'business_subscriptions.trial_ends_at',
                'business_subscriptions.renewal_type',
                'business_subscriptions.payment_method',
                'business_subscriptions.reference_note',
                'subscription_plans.name as plan_name',
            ])
            ->orderByDesc('business_subscriptions.id')
            ->get();

        $adjustments = SubscriptionManualAdjustment::where('business_id', $business->id)
            ->with(['admin', 'plan'])
            ->orderByDesc('id')
            ->get();

        return view('admin.businesses.subscription', compact('business', 'plans', 'ledger', 'adjustments'));
    }

    public function adjustSubscription(Request $request, Business $business, SubscriptionService $subscriptionService)
    {
        $validated = $request->validate([
            'subscription_plan_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $plan = SubscriptionPlan::find($validated['subscription_plan_id']);
        if (!$plan) {
            return back()->withInput()->withErrors(['subscription_plan_id' => 'Selected subscription plan does not exist.']);
        }

        try {
            $result = $subscriptionService->manualAdjustSubscription(
                $business,
                $plan,
                auth()->user(),
                $validated['reason']
            );
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['adjustment' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.businesses.subscription', $business)
            ->with('success', "Subscription manually adjusted ({$result['adjustment']->action_type}) for '{$business->name}'.");
    }
}
