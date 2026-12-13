<?php

namespace App\Services;

use App\Contracts\WhatsAppNotificationAdapter;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\BusinessSubscription;
use App\Models\SubscriptionNotificationEvent;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class SubscriptionLifecycleService
{
    public function __construct(
        private WhatsAppNotificationAdapter $whatsAppAdapter
    ) {
    }

    /**
     * Run all lifecycle checks: expire due trials/paid subscriptions and queue reminder events.
     * Safe to run repeatedly; never auto-renews or activates pending payment requests.
     */
    public function processLifecycle(?Carbon $now = null, int $chunkSize = 100): array
    {
        $now = $now ? $now->copy() : Carbon::now();

        $expiryStats = $this->expireDueSubscriptions($now, $chunkSize);
        $reminderStats = $this->generateUpcomingReminders($now, $chunkSize);

        return array_merge($expiryStats, $reminderStats);
    }

    public function expireDueSubscriptions(?Carbon $now = null, int $chunkSize = 100): array
    {
        $now = $now ? $now->copy() : Carbon::now();
        $trialsExpired = 0;
        $paidExpired = 0;

        // 1. Expire due trials in chunks
        BusinessSubscription::query()
            ->with('business:id,name,phone,subscription_status')
            ->where('status', BusinessSubscription::STATUS_TRIAL)
            ->where('trial_ends_at', '<=', $now)
            ->orderBy('id')
            ->chunkById($chunkSize, function ($subscriptions) use ($now, &$trialsExpired) {
                foreach ($subscriptions as $sub) {
                    $expired = $this->markSubscriptionExpired($sub, $now, 'trial_expired_auto');
                    if ($expired) {
                        $trialsExpired++;
                        $this->recordNotificationEventSafely(
                            $sub,
                            SubscriptionNotificationEvent::EVENT_TRIAL_EXPIRED,
                            SubscriptionNotificationEvent::MILESTONE_ON_EXPIRY_DATE,
                            $sub->trial_ends_at ?? $now
                        );
                    }
                }
            });

        // 2. Expire due paid subscriptions in chunks
        BusinessSubscription::query()
            ->with('business:id,name,phone,subscription_status')
            ->where('status', BusinessSubscription::STATUS_ACTIVE)
            ->where('ends_at', '<=', $now)
            ->orderBy('id')
            ->chunkById($chunkSize, function ($subscriptions) use ($now, &$paidExpired) {
                foreach ($subscriptions as $sub) {
                    $expired = $this->markSubscriptionExpired($sub, $now, 'paid_subscription_expired_auto');
                    if ($expired) {
                        $paidExpired++;
                        $this->recordNotificationEventSafely(
                            $sub,
                            SubscriptionNotificationEvent::EVENT_PAID_EXPIRED,
                            SubscriptionNotificationEvent::MILESTONE_ON_EXPIRY_DATE,
                            $sub->ends_at ?? $now
                        );
                    }
                }
            });

        return [
            'trials_expired' => $trialsExpired,
            'paid_expired' => $paidExpired,
        ];
    }

    public function generateUpcomingReminders(?Carbon $now = null, int $chunkSize = 100): array
    {
        $now = $now ? $now->copy() : Carbon::now();
        $today = $now->copy()->startOfDay();

        $milestones = [
            SubscriptionNotificationEvent::MILESTONE_3_DAYS_BEFORE => [
                'start' => $today->copy()->addDays(3)->startOfDay(),
                'end' => $today->copy()->addDays(3)->endOfDay(),
            ],
            SubscriptionNotificationEvent::MILESTONE_1_DAY_BEFORE => [
                'start' => $today->copy()->addDay()->startOfDay(),
                'end' => $today->copy()->addDay()->endOfDay(),
            ],
            SubscriptionNotificationEvent::MILESTONE_ON_EXPIRY_DATE => [
                'start' => $now->copy()->addSecond(),
                'end' => $today->copy()->endOfDay(),
            ],
        ];

        $trialRemindersCreated = 0;
        $paidRemindersCreated = 0;

        foreach ($milestones as $milestone => $window) {
            if ($window['start']->gt($window['end'])) {
                continue;
            }

            // Upcoming trial expiry reminders
            BusinessSubscription::query()
                ->with('business:id,name,phone,subscription_status')
                ->where('status', BusinessSubscription::STATUS_TRIAL)
                ->whereBetween('trial_ends_at', [$window['start'], $window['end']])
                ->orderBy('id')
                ->chunkById($chunkSize, function ($subscriptions) use ($milestone, &$trialRemindersCreated) {
                    foreach ($subscriptions as $sub) {
                        if ($this->recordNotificationEventSafely(
                            $sub,
                            SubscriptionNotificationEvent::EVENT_TRIAL_EXPIRY_REMINDER,
                            $milestone,
                            $sub->trial_ends_at
                        )) {
                            $trialRemindersCreated++;
                        }
                    }
                });

            // Upcoming paid renewal reminders
            BusinessSubscription::query()
                ->with('business:id,name,phone,subscription_status')
                ->where('status', BusinessSubscription::STATUS_ACTIVE)
                ->whereBetween('ends_at', [$window['start'], $window['end']])
                ->orderBy('id')
                ->chunkById($chunkSize, function ($subscriptions) use ($milestone, &$paidRemindersCreated) {
                    foreach ($subscriptions as $sub) {
                        if ($this->recordNotificationEventSafely(
                            $sub,
                            SubscriptionNotificationEvent::EVENT_PAID_RENEWAL_REMINDER,
                            $milestone,
                            $sub->ends_at
                        )) {
                            $paidRemindersCreated++;
                        }
                    }
                });
        }

        return [
            'trial_reminders_created' => $trialRemindersCreated,
            'paid_reminders_created' => $paidRemindersCreated,
        ];
    }

    /**
     * Dispatch pending/retryable notification events in chunks.
     * Failures are captured per event and never roll back subscription state.
     */
    public function dispatchPendingNotifications(?Carbon $now = null, int $chunkSize = 100): array
    {
        $now = $now ? $now->copy() : Carbon::now();
        $sent = 0;
        $deferred = 0;
        $failed = 0;
        $permanentlyFailed = 0;

        SubscriptionNotificationEvent::query()
            ->whereIn('status', [
                SubscriptionNotificationEvent::STATUS_PENDING,
                SubscriptionNotificationEvent::STATUS_DEFERRED,
                SubscriptionNotificationEvent::STATUS_FAILED,
            ])
            ->whereColumn('attempts', '<', 'max_attempts')
            ->where(function ($q) use ($now) {
                $q->whereNull('next_retry_at')
                    ->orWhere('next_retry_at', '<=', $now);
            })
            ->orderBy('id')
            ->chunkById($chunkSize, function ($events) use ($now, &$sent, &$deferred, &$failed, &$permanentlyFailed) {
                foreach ($events as $event) {
                    try {
                        $result = $this->whatsAppAdapter->send($event);
                        $resultStatus = $result['status'] ?? SubscriptionNotificationEvent::STATUS_FAILED;
                        $error = $result['error'] ?? null;

                        if ($resultStatus === SubscriptionNotificationEvent::STATUS_SENT) {
                            $event->update([
                                'status' => SubscriptionNotificationEvent::STATUS_SENT,
                                'attempts' => $event->attempts + 1,
                                'last_error' => null,
                                'next_retry_at' => null,
                                'sent_at' => $now,
                            ]);
                            $sent++;
                        } elseif (in_array($resultStatus, [
                            SubscriptionNotificationEvent::STATUS_DEFERRED,
                            SubscriptionNotificationEvent::STATUS_SKIPPED,
                        ], true)) {
                            // Unconfigured adapter: preserve payload/recipient and do not increment attempts
                            $event->update([
                                'status' => SubscriptionNotificationEvent::STATUS_DEFERRED,
                                'last_error' => $error ?? 'Official WhatsApp API adapter not configured; delivery deferred.',
                                'next_retry_at' => null,
                                'sent_at' => null,
                            ]);
                            $deferred++;
                        } else {
                            $isPermanent = $this->recordDeliveryFailure(
                                $event,
                                $now,
                                $error ?? 'Adapter reported delivery failure.'
                            );
                            $isPermanent ? $permanentlyFailed++ : $failed++;
                        }
                    } catch (Throwable $e) {
                        $isPermanent = $this->recordDeliveryFailure($event, $now, $e->getMessage());
                        $isPermanent ? $permanentlyFailed++ : $failed++;
                    }
                }
            });

        return [
            'sent' => $sent,
            'deferred' => $deferred,
            'failed' => $failed,
            'permanently_failed' => $permanentlyFailed,
        ];
    }

    private function recordDeliveryFailure(SubscriptionNotificationEvent $event, Carbon $now, string $error): bool
    {
        $attempts = $event->attempts + 1;
        $isPermanent = $attempts >= $event->max_attempts;

        $event->update([
            'status' => $isPermanent
                ? SubscriptionNotificationEvent::STATUS_PERMANENTLY_FAILED
                : SubscriptionNotificationEvent::STATUS_FAILED,
            'attempts' => $attempts,
            'last_error' => $error,
            'next_retry_at' => $isPermanent
                ? null
                : $now->copy()->addMinutes(15 * $attempts),
        ]);

        return $isPermanent;
    }

    private function markSubscriptionExpired(BusinessSubscription $sub, Carbon $now, string $auditEvent): bool
    {
        return DB::transaction(function () use ($sub, $now, $auditEvent) {
            $lockedSub = BusinessSubscription::where('id', $sub->id)->lockForUpdate()->first();
            if (!$lockedSub || !in_array($lockedSub->status, [
                BusinessSubscription::STATUS_TRIAL,
                BusinessSubscription::STATUS_ACTIVE,
            ], true)) {
                return false;
            }

            $expiryBoundary = $lockedSub->status === BusinessSubscription::STATUS_TRIAL
                ? $lockedSub->trial_ends_at
                : $lockedSub->ends_at;

            if (!$expiryBoundary || $now->lt($expiryBoundary)) {
                return false;
            }

            $oldStatus = $lockedSub->status;
            $lockedSub->update(['status' => BusinessSubscription::STATUS_EXPIRED]);

            $lockedBusiness = Business::where('id', $lockedSub->business_id)->lockForUpdate()->first();
            if ($lockedBusiness) {
                $lockedBusiness->update(['subscription_status' => BusinessSubscription::STATUS_EXPIRED]);
            }

            AuditLog::create([
                'business_id' => $lockedSub->business_id,
                'user_id' => null,
                'event' => $auditEvent,
                'auditable_type' => BusinessSubscription::class,
                'auditable_id' => $lockedSub->id,
                'old_values' => ['status' => $oldStatus],
                'new_values' => [
                    'status' => BusinessSubscription::STATUS_EXPIRED,
                    'expired_at' => $now->toIso8601String(),
                ],
            ]);

            return true;
        });
    }

    private function recordNotificationEventSafely(
        BusinessSubscription $sub,
        string $eventType,
        string $milestone,
        ?Carbon $expiresAt
    ): bool {
        try {
            $alreadyExists = SubscriptionNotificationEvent::where('business_id', $sub->business_id)
                ->where('business_subscription_id', $sub->id)
                ->where('event_type', $eventType)
                ->where('milestone', $milestone)
                ->exists();

            if ($alreadyExists) {
                return false;
            }

            SubscriptionNotificationEvent::create([
                'business_id' => $sub->business_id,
                'business_subscription_id' => $sub->id,
                'event_type' => $eventType,
                'milestone' => $milestone,
                'channel' => 'whatsapp',
                'recipient' => $sub->business?->phone,
                'payload' => [
                    'business_id' => $sub->business_id,
                    'business_name' => $sub->business?->name,
                    'subscription_id' => $sub->id,
                    'billing_period' => $sub->billing_period,
                    'milestone' => $milestone,
                    'expires_at' => $expiresAt?->toIso8601String(),
                ],
                'status' => SubscriptionNotificationEvent::STATUS_PENDING,
                'attempts' => 0,
                'max_attempts' => 3,
            ]);

            return true;
        } catch (QueryException $e) {
            // Duplicate key race condition is safely ignored; notification errors never abort lifecycle
            return false;
        } catch (Throwable $e) {
            Log::warning('Failed to record subscription notification event: ' . $e->getMessage(), [
                'business_id' => $sub->business_id,
                'subscription_id' => $sub->id,
                'event_type' => $eventType,
                'milestone' => $milestone,
            ]);
            return false;
        }
    }
}
