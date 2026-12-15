<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\BusinessSubscription;
use App\Models\SubscriptionPlan;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AdminPlanController extends Controller
{
    public function index()
    {
        $plans = SubscriptionPlan::whereIn('slug', ['free-trial', 'monthly', 'yearly'])
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $now = Carbon::now();

        $stats = [
            'total_businesses' => Business::count(),
            'active_trials' => BusinessSubscription::where('status', BusinessSubscription::STATUS_TRIAL)
                ->where('trial_ends_at', '>', $now)
                ->count(),
            'active_paid' => BusinessSubscription::where('status', BusinessSubscription::STATUS_ACTIVE)
                ->where(function ($q) use ($now) {
                    $q->whereNull('ends_at')->orWhere('ends_at', '>', $now);
                })
                ->count(),
            'expired_accounts' => Business::where('subscription_status', BusinessSubscription::STATUS_EXPIRED)->count(),
        ];

        $customerSubscriptions = Business::leftJoin('subscription_plans', 'businesses.current_plan_id', '=', 'subscription_plans.id')
            ->leftJoin('business_subscriptions as bs', function ($join) {
                $join->on('bs.business_id', '=', 'businesses.id')
                    ->whereRaw('bs.id = (SELECT MAX(id) FROM business_subscriptions WHERE business_id = businesses.id)');
            })
            ->select([
                'businesses.id',
                'businesses.name',
                'businesses.email',
                'businesses.subscription_status',
                'businesses.trial_starts_at',
                'businesses.trial_ends_at',
                'subscription_plans.name as plan_name',
                'bs.billing_period',
                'bs.starts_at as sub_starts_at',
                'bs.ends_at as sub_ends_at',
                'bs.price_snapshot',
            ])
            ->orderByDesc('businesses.id')
            ->paginate(15);

        return view('admin.plans.index', compact('plans', 'stats', 'customerSubscriptions'));
    }

    public function update(Request $request, SubscriptionPlan $subscriptionPlan)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'billing_period' => ['required', 'in:trial,monthly,yearly'],
            'price_lkr' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $oldValues = $subscriptionPlan->only(['name', 'description', 'billing_period', 'price_lkr', 'is_active']);
        $price = number_format((float) $validated['price_lkr'], 2, '.', '');
        $period = $validated['billing_period'];

        $subscriptionPlan->update([
            'name' => trim($validated['name']),
            'description' => $validated['description'] !== null ? trim($validated['description']) : null,
            'billing_period' => $period,
            'duration_months' => $period === 'yearly' ? 12 : ($period === 'monthly' ? 1 : null),
            'duration_days' => $period === 'trial' ? 7 : null,
            'price_lkr' => $price,
            'price_lkr_monthly' => $period === 'monthly' ? $price : 0.00,
            'price_lkr_annually' => $period === 'yearly' ? $price : 0.00,
            'is_active' => $request->boolean('is_active', $subscriptionPlan->is_active),
        ]);

        AuditLog::create([
            'business_id' => null,
            'user_id' => auth()->id(),
            'event' => 'subscription_plan_updated',
            'auditable_type' => SubscriptionPlan::class,
            'auditable_id' => $subscriptionPlan->id,
            'old_values' => $oldValues,
            'new_values' => $subscriptionPlan->only(['name', 'description', 'billing_period', 'price_lkr', 'is_active']),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()
            ->route('admin.plans.index')
            ->with('status', __('app.admin_plan_updated'));
    }

    public function toggleStatus(Request $request, SubscriptionPlan $subscriptionPlan)
    {
        $oldValues = ['is_active' => $subscriptionPlan->is_active];
        $subscriptionPlan->update(['is_active' => !$subscriptionPlan->is_active]);

        AuditLog::create([
            'business_id' => null,
            'user_id' => auth()->id(),
            'event' => 'subscription_plan_toggled',
            'auditable_type' => SubscriptionPlan::class,
            'auditable_id' => $subscriptionPlan->id,
            'old_values' => $oldValues,
            'new_values' => ['is_active' => $subscriptionPlan->is_active],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()
            ->route('admin.plans.index')
            ->with('status', __('app.admin_plan_status_updated'));
    }
}
