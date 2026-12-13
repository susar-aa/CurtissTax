<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CheckSubscriptionStatus
{
    /**
     * Enforces trial and subscription restrictions.
     * Expired accounts are blocked from all business modules (including read-only pages)
     * and may only access subscription/payment and essential auth/logout routes.
     * Super Admin is never affected by customer subscription restrictions.
     */
    public function handle(Request $request, Closure $next)
    {
        if (auth()->check() && auth()->user()->is_super_admin) {
            return $next($request);
        }

        if ($request->is('admin*')) {
            return $next($request);
        }

        $business = app()->has('current_business') ? app('current_business') : null;

        if (!$business && auth()->check() && auth()->user()->currentBusiness) {
            $business = auth()->user()->currentBusiness;
        }

        if (!$business) {
            return $next($request);
        }

        if ($business->isTrialExpired() && !$business->hasActiveSubscription()) {
            if ($business->subscription_status !== 'expired') {
                $business->update(['subscription_status' => 'expired']);
            }

            // Allow only subscription/payment pages and essential auth/logout/locale routes
            if ($request->is('app/subscription*') || $request->is('logout') || $request->is('locale/*')) {
                return $next($request);
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'error' => __('app.subscription_expired_title'),
                    'message' => __('app.subscription_expired_desc'),
                    'subscription_required' => true,
                ], 403);
            }

            return redirect()->route('app.subscription.index')
                ->with('error', __('app.subscription_expired_desc'));
        }

        return $next($request);
    }
}
