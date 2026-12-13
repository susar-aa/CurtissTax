<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\BusinessSubscription;
use App\Models\SubscriptionManualAdjustment;
use App\Models\SubscriptionPlan;
use App\Models\TrialHistory;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SubscriptionService
{
    public const TRIAL_DAYS = 7;

    /**
     * Check whether an email, TIN, or business registration number has already used a free trial.
     */
    public function hasUsedTrial(?string $email, ?string $tin = null, ?string $regNumber = null): bool
    {
        $keys = TrialHistory::allVerificationKeys();
        $hasEmail = $email !== null && trim($email) !== '';
        $hasTin = TrialHistory::normalizeTin($tin) !== null;
        $hasReg = TrialHistory::normalizeRegNumber($regNumber) !== null;

        if (!$hasEmail && !$hasTin && !$hasReg) {
            return false;
        }

        return TrialHistory::query()
            ->where(function ($outer) use ($keys, $email, $tin, $regNumber, $hasEmail, $hasTin, $hasReg) {
                foreach ($keys as $version => $rawKey) {
                    $outer->orWhere(function ($q) use ($version, $rawKey, $email, $tin, $regNumber, $hasEmail, $hasTin, $hasReg) {
                        $q->where('key_version', $version)
                            ->where(function ($sub) use ($rawKey, $email, $tin, $regNumber, $hasEmail, $hasTin, $hasReg) {
                                $started = false;
                                if ($hasEmail) {
                                    $sub->where('email_hash', TrialHistory::hashEmail($email, $rawKey));
                                    $started = true;
                                }
                                if ($hasTin) {
                                    $tinHash = TrialHistory::hashTin($tin, $rawKey);
                                    $started ? $sub->orWhere('tin_hash', $tinHash) : $sub->where('tin_hash', $tinHash);
                                    $started = true;
                                }
                                if ($hasReg) {
                                    $regHash = TrialHistory::hashRegNumber($regNumber, $rawKey);
                                    $started ? $sub->orWhere('reg_no_hash', $regHash) : $sub->where('reg_no_hash', $regHash);
                                }
                            });
                    });
                }
            })
            ->exists();
    }

    /**
     * Create 7-day free trial subscription as authoritative record,
     * preventing duplicate trials via TrialHistory even after account deletion.
     */
    public function createTrial(Business $business, ?User $owner = null): BusinessSubscription
    {
        return DB::transaction(function () use ($business, $owner) {
            $lockedBusiness = Business::where('id', $business->id)->lockForUpdate()->firstOrFail();

            $existing = BusinessSubscription::where('business_id', $lockedBusiness->id)
                ->lockForUpdate()
                ->orderByDesc('id')
                ->first();

            if ($existing) {
                return $existing;
            }

            $trialPlan = SubscriptionPlan::where('slug', 'free-trial')->first();
            $now = Carbon::now();
            $ownerEmail = $owner?->email ?? $lockedBusiness->email;

            if ($this->hasUsedTrial($ownerEmail, $lockedBusiness->tin, $lockedBusiness->registration_number)) {
                $expiredRecord = BusinessSubscription::create([
                    'business_id' => $lockedBusiness->id,
                    'plan_id' => $trialPlan ? $trialPlan->id : 1,
                    'billing_cycle' => 'monthly',
                    'billing_period' => 'trial',
                    'duration_months' => null,
                    'status' => BusinessSubscription::STATUS_EXPIRED,
                    'starts_at' => $now,
                    'ends_at' => $now,
                    'trial_ends_at' => $now,
                    'amount_paid' => 0.00,
                    'price_snapshot' => 0.00,
                    'renewal_type' => 'initial',
                    'reference_note' => 'Duplicate free trial blocked (prior trial history exists)',
                ]);

                $lockedBusiness->update([
                    'subscription_status' => BusinessSubscription::STATUS_EXPIRED,
                    'current_plan_id' => $expiredRecord->plan_id,
                    'trial_starts_at' => $now,
                    'trial_ends_at' => $now,
                ]);

                AuditLog::log('duplicate_trial_blocked', $lockedBusiness, null, [
                    'email_hash' => $ownerEmail ? TrialHistory::hashEmail($ownerEmail) : null,
                ], $lockedBusiness->id);

                return $expiredRecord;
            }

            $trialEndsAt = $now->copy()->addDays(self::TRIAL_DAYS);
            $keyVersion = TrialHistory::activeKeyVersion();
            $activeKey = TrialHistory::activeKey();
            $emailHash = $ownerEmail
                ? TrialHistory::hashEmail($ownerEmail, $activeKey)
                : hash_hmac('sha256', 'biz:' . $lockedBusiness->id, $activeKey);
            $tinHash = TrialHistory::hashTin($lockedBusiness->tin, $activeKey);
            $regHash = TrialHistory::hashRegNumber($lockedBusiness->registration_number, $activeKey);

            // Insert into TrialHistory inside a savepoint; DB unique indexes prevent concurrent duplicate trials
            DB::statement('SAVEPOINT trial_history_guard');
            try {
                TrialHistory::create([
                    'key_version' => $keyVersion,
                    'email_hash' => $emailHash,
                    'tin_hash' => $tinHash,
                    'reg_no_hash' => $regHash,
                    'user_id' => $owner?->id ?? $lockedBusiness->created_by_user_id,
                    'business_id' => $lockedBusiness->id,
                    'trial_started_at' => $now,
                    'trial_ends_at' => $trialEndsAt,
                    'created_at' => $now,
                ]);
                DB::statement('RELEASE SAVEPOINT trial_history_guard');
            } catch (QueryException $e) {
                DB::statement('ROLLBACK TO SAVEPOINT trial_history_guard');

                $expiredRecord = BusinessSubscription::create([
                    'business_id' => $lockedBusiness->id,
                    'plan_id' => $trialPlan ? $trialPlan->id : 1,
                    'billing_cycle' => 'monthly',
                    'billing_period' => 'trial',
                    'duration_months' => null,
                    'status' => BusinessSubscription::STATUS_EXPIRED,
                    'starts_at' => $now,
                    'ends_at' => $now,
                    'trial_ends_at' => $now,
                    'amount_paid' => 0.00,
                    'price_snapshot' => 0.00,
                    'renewal_type' => 'initial',
                    'reference_note' => 'Duplicate free trial blocked by unique trial guard',
                ]);

                $lockedBusiness->update([
                    'subscription_status' => BusinessSubscription::STATUS_EXPIRED,
                    'current_plan_id' => $expiredRecord->plan_id,
                    'trial_starts_at' => $now,
                    'trial_ends_at' => $now,
                ]);

                return $expiredRecord;
            }

            $subscription = BusinessSubscription::create([
                'business_id' => $lockedBusiness->id,
                'plan_id' => $trialPlan ? $trialPlan->id : 1,
                'billing_cycle' => 'monthly',
                'billing_period' => 'trial',
                'duration_months' => null,
                'status' => BusinessSubscription::STATUS_TRIAL,
                'starts_at' => $now,
                'ends_at' => $trialEndsAt,
                'trial_ends_at' => $trialEndsAt,
                'amount_paid' => 0.00,
                'price_snapshot' => 0.00,
                'renewal_type' => 'initial',
                'reference_note' => '7-Day Free Trial initiated upon business registration',
            ]);

            $this->syncState($lockedBusiness);

            return $subscription;
        });
    }

    /**
     * Compute subscription start/end period using calendar-month rules:
     * - New paid subscription: starts on approval date.
     * - Early renewal (prior active paid subscription ends after approval date): starts on previous ends_at.
     * - Post-expiry renewal (approved after expiry or from trial): starts on approval date.
     * - Monthly = 1 calendar month; Yearly = 12 calendar months.
     */
    public function calculatePeriod(
        ?BusinessSubscription $previousSubscription,
        SubscriptionPlan $plan,
        ?Carbon $approvedAt = null
    ): array {
        $approval = ($approvedAt ? $approvedAt->copy() : Carbon::now());

        $period = $plan->billing_period;
        if (!in_array($period, [SubscriptionPlan::PERIOD_MONTHLY, SubscriptionPlan::PERIOD_YEARLY], true)) {
            throw new InvalidArgumentException("Plan [{$plan->slug}] is not a paid monthly/yearly plan.");
        }

        $isEarlyRenewal = $previousSubscription
            && $previousSubscription->status === BusinessSubscription::STATUS_ACTIVE
            && $previousSubscription->ends_at !== null
            && $previousSubscription->ends_at->gt($approval);

        if ($isEarlyRenewal) {
            $startsAt = $previousSubscription->ends_at->copy();
            $renewalType = 'early_renewal';
        } elseif ($previousSubscription && $previousSubscription->status !== BusinessSubscription::STATUS_TRIAL) {
            $startsAt = $approval->copy();
            $renewalType = 'post_expiry_renewal';
        } else {
            $startsAt = $approval->copy();
            $renewalType = 'initial';
        }

        $months = $period === SubscriptionPlan::PERIOD_YEARLY ? 12 : 1;
        $endsAt = $months === 12
            ? $startsAt->copy()->addMonthsNoOverflow(12)
            : $startsAt->copy()->addMonthNoOverflow();

        return [
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'duration_months' => $months,
            'renewal_type' => $renewalType,
            'approved_at' => $approval,
        ];
    }

    /**
     * Activate or renew a paid subscription plan atomically with row locking and price snapshot.
     */
    public function activatePlan(
        Business $business,
        SubscriptionPlan $plan,
        string $billingCycle,
        float $amount,
        ?string $paymentMethod = null,
        ?string $referenceNote = null,
        ?User $approver = null,
        ?Carbon $approvedAt = null
    ): BusinessSubscription {
        return DB::transaction(function () use ($business, $plan, $billingCycle, $amount, $paymentMethod, $referenceNote, $approver, $approvedAt) {
            $lockedBusiness = Business::where('id', $business->id)->lockForUpdate()->firstOrFail();

            $previous = BusinessSubscription::where('business_id', $lockedBusiness->id)
                ->lockForUpdate()
                ->orderByDesc('id')
                ->first();

            // Determine billing period from plan or fallback billingCycle
            $effectivePlan = $plan;
            if (!in_array($plan->billing_period, [SubscriptionPlan::PERIOD_MONTHLY, SubscriptionPlan::PERIOD_YEARLY], true)) {
                $effectivePlan = clone $plan;
                $effectivePlan->billing_period = in_array($billingCycle, ['annually', 'yearly'], true)
                    ? SubscriptionPlan::PERIOD_YEARLY
                    : SubscriptionPlan::PERIOD_MONTHLY;
            }

            $periodCalc = $this->calculatePeriod($previous, $effectivePlan, $approvedAt);
            $priceSnapshot = number_format($amount, 2, '.', '');

            // Supersede any existing active/trial row so unique active_business_id constraint holds
            BusinessSubscription::where('business_id', $lockedBusiness->id)
                ->whereIn('status', [BusinessSubscription::STATUS_TRIAL, BusinessSubscription::STATUS_ACTIVE])
                ->update([
                    'status' => BusinessSubscription::STATUS_CANCELED,
                    'canceled_at' => Carbon::now(),
                ]);

            $newSubscription = BusinessSubscription::create([
                'business_id' => $lockedBusiness->id,
                'plan_id' => $plan->id,
                'billing_cycle' => $effectivePlan->billing_period === SubscriptionPlan::PERIOD_YEARLY ? 'annually' : 'monthly',
                'billing_period' => $effectivePlan->billing_period,
                'duration_months' => $periodCalc['duration_months'],
                'status' => BusinessSubscription::STATUS_ACTIVE,
                'starts_at' => $periodCalc['starts_at'],
                'ends_at' => $periodCalc['ends_at'],
                'trial_ends_at' => null,
                'approved_at' => $periodCalc['approved_at'],
                'approved_by_user_id' => $approver?->id,
                'previous_subscription_id' => $previous?->id,
                'renewal_type' => $periodCalc['renewal_type'],
                'amount_paid' => $priceSnapshot,
                'price_snapshot' => $priceSnapshot,
                'payment_method' => $paymentMethod,
                'reference_note' => $referenceNote,
            ]);

            $this->syncState($lockedBusiness);

            AuditLog::log('subscription_activated', $lockedBusiness, null, [
                'plan' => $plan->name,
                'billing_period' => $effectivePlan->billing_period,
                'price_snapshot' => $priceSnapshot,
                'renewal_type' => $periodCalc['renewal_type'],
                'starts_at' => $periodCalc['starts_at']->toIso8601String(),
                'ends_at' => $periodCalc['ends_at']->toIso8601String(),
            ], $lockedBusiness->id);

            return $newSubscription;
        });
    }

    /**
     * Explicitly expire business subscription/trial into read-only mode.
     */
    public function expireSubscription(Business $business): void
    {
        DB::transaction(function () use ($business) {
            BusinessSubscription::where('business_id', $business->id)
                ->whereIn('status', [BusinessSubscription::STATUS_TRIAL, BusinessSubscription::STATUS_ACTIVE])
                ->lockForUpdate()
                ->update(['status' => BusinessSubscription::STATUS_EXPIRED]);

            $this->syncState($business);

            AuditLog::log('subscription_expired', $business, null, [
                'reason' => 'Trial or billing period elapsed without renewal',
            ], $business->id);
        });
    }

    /**
     * Super Admin manual subscription activation, early renewal, or post-expiry renewal
     * without creating fake payment requests or receipts.
     */
    public function manualAdjustSubscription(
        Business $business,
        SubscriptionPlan $plan,
        User $admin,
        string $reason,
        ?Carbon $effectiveAt = null
    ): array {
        if (!$admin->is_super_admin) {
            throw new DomainException('Only Super Admins can perform manual subscription adjustments.');
        }

        if (!$plan->is_active || !in_array($plan->billing_period, [SubscriptionPlan::PERIOD_MONTHLY, SubscriptionPlan::PERIOD_YEARLY], true)) {
            throw new DomainException('Manual adjustment requires an active Monthly or Yearly subscription plan.');
        }

        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 3) {
            throw new InvalidArgumentException('A mandatory reason (minimum 3 characters) is required for manual subscription adjustments.');
        }

        return DB::transaction(function () use ($business, $plan, $admin, $cleanReason, $effectiveAt) {
            $lockedBusiness = Business::where('id', $business->id)->lockForUpdate()->firstOrFail();

            $previousSub = BusinessSubscription::where('business_id', $lockedBusiness->id)
                ->lockForUpdate()
                ->orderByDesc('id')
                ->first();

            $previousState = [
                'subscription_status' => $lockedBusiness->subscription_status,
                'current_plan_id' => $lockedBusiness->current_plan_id,
                'previous_subscription_id' => $previousSub?->id,
                'previous_status' => $previousSub?->status,
                'starts_at' => $previousSub?->starts_at?->toIso8601String(),
                'ends_at' => ($previousSub?->ends_at ?? $previousSub?->trial_ends_at)?->toIso8601String(),
            ];

            $performedAt = $effectiveAt ? $effectiveAt->copy() : Carbon::now();
            $billingCycle = $plan->billing_period === SubscriptionPlan::PERIOD_YEARLY ? 'annually' : 'monthly';

            $newSubscription = $this->activatePlan(
                $lockedBusiness,
                $plan,
                $billingCycle,
                0.00,
                'manual_admin_adjustment',
                "Manual Super Admin adjustment: {$cleanReason}",
                $admin,
                $performedAt
            );

            $actionType = match ($newSubscription->renewal_type) {
                'early_renewal' => 'manual_early_renewal',
                'post_expiry_renewal' => 'manual_post_expiry_renewal',
                default => 'manual_activation',
            };

            $lockedBusiness->refresh();

            $newState = [
                'subscription_status' => $lockedBusiness->subscription_status,
                'current_plan_id' => $lockedBusiness->current_plan_id,
                'business_subscription_id' => $newSubscription->id,
                'billing_period' => $newSubscription->billing_period,
                'starts_at' => $newSubscription->starts_at?->toIso8601String(),
                'ends_at' => $newSubscription->ends_at?->toIso8601String(),
            ];

            $adjustment = SubscriptionManualAdjustment::create([
                'business_id' => $lockedBusiness->id,
                'admin_user_id' => $admin->id,
                'admin_name_snapshot' => $admin->name,
                'admin_email_snapshot' => $admin->email,
                'subscription_plan_id' => $plan->id,
                'business_subscription_id' => $newSubscription->id,
                'action_type' => $actionType,
                'reason' => $cleanReason,
                'previous_state' => $previousState,
                'new_state' => $newState,
                'performed_at' => $performedAt,
                'created_at' => Carbon::now(),
            ]);

            AuditLog::create([
                'business_id' => $lockedBusiness->id,
                'user_id' => $admin->id,
                'event' => 'subscription_manual_adjustment',
                'auditable_type' => SubscriptionManualAdjustment::class,
                'auditable_id' => $adjustment->id,
                'old_values' => $previousState,
                'new_values' => array_merge($newState, [
                    'action_type' => $actionType,
                    'reason' => $cleanReason,
                    'performed_at' => $performedAt->toIso8601String(),
                ]),
                'ip_address' => request()?->ip(),
                'user_agent' => request()?->userAgent(),
            ]);

            return [
                'subscription' => $newSubscription,
                'adjustment' => $adjustment,
            ];
        });
    }

    /**
     * Authoritatively synchronize business cached state from latest subscription record.
     */
    public function syncState(Business $business): void
    {
        DB::transaction(function () use ($business) {
            $latest = BusinessSubscription::where('business_id', $business->id)
                ->lockForUpdate()
                ->orderByDesc('id')
                ->first();

            if (!$latest) {
                return;
            }

            $effectiveStatus = $latest->status;

            if ($effectiveStatus === BusinessSubscription::STATUS_TRIAL) {
                if ($latest->trial_ends_at && Carbon::now()->gte($latest->trial_ends_at)) {
                    $effectiveStatus = BusinessSubscription::STATUS_EXPIRED;
                    $latest->update(['status' => BusinessSubscription::STATUS_EXPIRED]);
                }
            } elseif ($effectiveStatus === BusinessSubscription::STATUS_ACTIVE) {
                if ($latest->ends_at && Carbon::now()->gte($latest->ends_at)) {
                    $effectiveStatus = BusinessSubscription::STATUS_EXPIRED;
                    $latest->update(['status' => BusinessSubscription::STATUS_EXPIRED]);
                }
            }

            $business->update([
                'subscription_status' => $effectiveStatus,
                'current_plan_id' => $latest->plan_id,
                'trial_starts_at' => $latest->starts_at,
                'trial_ends_at' => $latest->trial_ends_at,
            ]);
        });
    }

    /**
     * Synchronize all expired trials and paid subscriptions across the platform.
     */
    public function syncAllExpired(): int
    {
        $now = Carbon::now();
        $expiredSubscriptions = BusinessSubscription::where(function ($q) use ($now) {
            $q->where('status', BusinessSubscription::STATUS_TRIAL)
                ->where('trial_ends_at', '<=', $now);
        })->orWhere(function ($q) use ($now) {
            $q->where('status', BusinessSubscription::STATUS_ACTIVE)
                ->where('ends_at', '<=', $now);
        })->get();

        $count = 0;
        foreach ($expiredSubscriptions as $sub) {
            $sub->update(['status' => BusinessSubscription::STATUS_EXPIRED]);
            if ($sub->business) {
                $sub->business->update(['subscription_status' => BusinessSubscription::STATUS_EXPIRED]);
            }
            $count++;
        }

        return $count;
    }
}
