<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\PlatformBankAccount;
use App\Models\SubscriptionPaymentReceipt;
use App\Models\SubscriptionPaymentRequest;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class SubscriptionPaymentService
{
    public const MAX_RECEIPT_BYTES = 5242880; // 5 MB

    public const ALLOWED_MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf',
    ];

    public const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'pdf'];

    /**
     * Submit a new customer subscription payment request with a private receipt upload.
     * Does NOT activate or extend any subscription.
     */
    public function submitNewRequest(
        Business $business,
        User $actor,
        int $planId,
        int $bankAccountId,
        UploadedFile $receiptFile
    ): SubscriptionPaymentRequest {
        [$detectedMime, $safeExt, $sha256, $sizeBytes] = $this->validateReceiptFile($receiptFile);

        $storedPath = null;

        try {
            return DB::transaction(function () use ($business, $actor, $planId, $bankAccountId, $receiptFile, $detectedMime, $safeExt, $sha256, $sizeBytes, &$storedPath) {
                $lockedBusiness = Business::where('id', $business->id)->lockForUpdate()->firstOrFail();

                $hasPending = SubscriptionPaymentRequest::withoutGlobalScopes()
                    ->where('business_id', $lockedBusiness->id)
                    ->where('status', SubscriptionPaymentRequest::STATUS_PENDING)
                    ->lockForUpdate()
                    ->exists();

                if ($hasPending) {
                    throw new DomainException('You already have a pending payment request awaiting review.');
                }

                $plan = SubscriptionPlan::where('id', $planId)
                    ->where('is_active', true)
                    ->whereIn('billing_period', [SubscriptionPlan::PERIOD_MONTHLY, SubscriptionPlan::PERIOD_YEARLY])
                    ->first();

                if (!$plan) {
                    throw new DomainException('Selected subscription plan is not available.');
                }

                $bankAccount = PlatformBankAccount::where('id', $bankAccountId)
                    ->where('is_active', true)
                    ->first();

                if (!$bankAccount) {
                    throw new DomainException('Selected bank account is not available.');
                }

                $storedPath = $this->storePrivateReceipt($lockedBusiness->id, $receiptFile, $safeExt);

                $paymentRequest = SubscriptionPaymentRequest::create([
                    'uuid' => (string) Str::uuid(),
                    'business_id' => $lockedBusiness->id,
                    'subscription_plan_id' => $plan->id,
                    'platform_bank_account_id' => $bankAccount->id,
                    'plan_name_snapshot' => $plan->name,
                    'billing_period_snapshot' => $plan->billing_period,
                    'duration_months_snapshot' => (int) ($plan->duration_months ?? ($plan->billing_period === SubscriptionPlan::PERIOD_YEARLY ? 12 : 1)),
                    'price_snapshot_lkr' => $plan->effectivePrice(),
                    'bank_account_snapshot' => [
                        'bank_name' => $bankAccount->bank_name,
                        'account_holder_name' => $bankAccount->account_holder_name,
                        'account_number' => $bankAccount->account_number,
                        'branch_name' => $bankAccount->branch_name,
                    ],
                    'status' => SubscriptionPaymentRequest::STATUS_PENDING,
                    'rejection_reason' => null,
                    'submitted_by_user_id' => $actor->id,
                    'submitted_at' => now(),
                ]);

                SubscriptionPaymentReceipt::create([
                    'business_id' => $lockedBusiness->id,
                    'payment_request_id' => $paymentRequest->id,
                    'version_number' => 1,
                    'storage_disk' => 'local',
                    'file_path' => $storedPath,
                    'original_filename' => $this->sanitizeFilename($receiptFile->getClientOriginalName()),
                    'mime_type' => $detectedMime,
                    'file_size_bytes' => $sizeBytes,
                    'file_sha256' => $sha256,
                    'uploaded_by_user_id' => $actor->id,
                    'created_at' => now(),
                ]);

                AuditLog::create([
                    'business_id' => $lockedBusiness->id,
                    'user_id' => $actor->id,
                    'event' => 'subscription_payment_submitted',
                    'auditable_type' => SubscriptionPaymentRequest::class,
                    'auditable_id' => $paymentRequest->id,
                    'old_values' => null,
                    'new_values' => [
                        'plan_name' => $paymentRequest->plan_name_snapshot,
                        'price_snapshot_lkr' => $paymentRequest->price_snapshot_lkr,
                        'bank_name' => $bankAccount->bank_name,
                        'status' => $paymentRequest->status,
                    ],
                    'ip_address' => request()?->ip(),
                    'user_agent' => request()?->userAgent(),
                ]);

                return $paymentRequest->load('receipts');
            });
        } catch (QueryException $e) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }
            if (str_contains($e->getMessage(), 'sub_pay_req_one_pending_uq')) {
                throw new DomainException('You already have a pending payment request awaiting review.');
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $e;
        }
    }

    /**
     * Upload a corrected receipt to an existing rejected payment request,
     * preserving all previous receipt versions and rejection history.
     */
    public function resubmitReceipt(
        SubscriptionPaymentRequest $paymentRequest,
        Business $business,
        User $actor,
        UploadedFile $receiptFile
    ): SubscriptionPaymentRequest {
        [$detectedMime, $safeExt, $sha256, $sizeBytes] = $this->validateReceiptFile($receiptFile);

        $storedPath = null;

        try {
            return DB::transaction(function () use ($paymentRequest, $business, $actor, $receiptFile, $detectedMime, $safeExt, $sha256, $sizeBytes, &$storedPath) {
                $lockedBusiness = Business::where('id', $business->id)->lockForUpdate()->firstOrFail();

                $locked = SubscriptionPaymentRequest::withoutGlobalScopes()
                    ->where('business_id', $lockedBusiness->id)
                    ->lockForUpdate()
                    ->findOrFail($paymentRequest->id);

                if ($locked->status !== SubscriptionPaymentRequest::STATUS_REJECTED) {
                    throw new DomainException('Only rejected payment requests can be resubmitted with a corrected receipt.');
                }

                $otherPending = SubscriptionPaymentRequest::withoutGlobalScopes()
                    ->where('business_id', $lockedBusiness->id)
                    ->where('status', SubscriptionPaymentRequest::STATUS_PENDING)
                    ->where('id', '!=', $locked->id)
                    ->lockForUpdate()
                    ->exists();

                if ($otherPending) {
                    throw new DomainException('You already have another pending payment request awaiting review.');
                }

                $nextVersion = ((int) SubscriptionPaymentReceipt::withoutGlobalScopes()
                    ->where('payment_request_id', $locked->id)
                    ->lockForUpdate()
                    ->max('version_number')) + 1;

                $storedPath = $this->storePrivateReceipt($lockedBusiness->id, $receiptFile, $safeExt);

                SubscriptionPaymentReceipt::create([
                    'business_id' => $lockedBusiness->id,
                    'payment_request_id' => $locked->id,
                    'version_number' => $nextVersion,
                    'storage_disk' => 'local',
                    'file_path' => $storedPath,
                    'original_filename' => $this->sanitizeFilename($receiptFile->getClientOriginalName()),
                    'mime_type' => $detectedMime,
                    'file_size_bytes' => $sizeBytes,
                    'file_sha256' => $sha256,
                    'uploaded_by_user_id' => $actor->id,
                    'created_at' => now(),
                ]);

                $locked->update([
                    'status' => SubscriptionPaymentRequest::STATUS_PENDING,
                    'submitted_by_user_id' => $actor->id,
                    'submitted_at' => now(),
                ]);

                AuditLog::create([
                    'business_id' => $lockedBusiness->id,
                    'user_id' => $actor->id,
                    'event' => 'subscription_payment_resubmitted',
                    'auditable_type' => SubscriptionPaymentRequest::class,
                    'auditable_id' => $locked->id,
                    'old_values' => ['status' => SubscriptionPaymentRequest::STATUS_REJECTED],
                    'new_values' => [
                        'status' => SubscriptionPaymentRequest::STATUS_PENDING,
                        'receipt_version' => $nextVersion,
                    ],
                    'ip_address' => request()?->ip(),
                    'user_agent' => request()?->userAgent(),
                ]);

                return $locked->load('receipts');
            });
        } catch (QueryException $e) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }
            if (str_contains($e->getMessage(), 'sub_pay_req_one_pending_uq')) {
                throw new DomainException('You already have a pending payment request awaiting review.');
            }
            if (str_contains($e->getMessage(), 'sub_pay_receipts_req_ver_uq')) {
                throw new DomainException('A concurrent receipt upload conflicted with this version. Please try again.');
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $e;
        }
    }

    /**
     * Validate actual file contents/MIME type (finfo), extension, and 5 MB limit.
     */
    private function validateReceiptFile(UploadedFile $file): array
    {
        if (!$file->isValid()) {
            throw new InvalidArgumentException('Uploaded receipt file is invalid or incomplete.');
        }

        $sizeBytes = (int) $file->getSize();
        if ($sizeBytes <= 0 || $sizeBytes > self::MAX_RECEIPT_BYTES) {
            throw new InvalidArgumentException('Receipt file must be between 1 byte and 5 MB.');
        }

        $ext = strtolower((string) $file->getClientOriginalExtension());
        if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            throw new InvalidArgumentException('Receipt must be a JPG, JPEG, PNG, or PDF file.');
        }

        $realPath = $file->getRealPath();
        $finfo = $realPath ? finfo_open(FILEINFO_MIME_TYPE) : false;
        $detectedMime = $finfo ? (string) finfo_file($finfo, $realPath) : (string) $file->getMimeType();
        if ($finfo) {
            finfo_close($finfo);
        }

        if (!array_key_exists($detectedMime, self::ALLOWED_MIME_TYPES)) {
            throw new InvalidArgumentException("Invalid receipt file contents detected ({$detectedMime}). Only genuine JPG, PNG, and PDF files are accepted.");
        }

        $safeExt = self::ALLOWED_MIME_TYPES[$detectedMime];
        $sha256 = hash_file('sha256', $realPath);

        return [$detectedMime, $safeExt, $sha256, $sizeBytes];
    }

    private function storePrivateReceipt(int $businessId, UploadedFile $file, string $safeExt): string
    {
        $filename = (string) Str::uuid() . '.' . $safeExt;
        $directory = "private/subscription_receipts/{$businessId}";
        $path = $file->storeAs($directory, $filename, 'local');

        if (!is_string($path) || $path === '') {
            throw new \RuntimeException('Failed to store receipt file securely.');
        }

        return $path;
    }

    /**
     * Atomically approve a pending payment request and activate/renew the business subscription.
     * If activation fails, the entire transaction rolls back and the request remains pending.
     */
    public function approveRequest(
        SubscriptionPaymentRequest $paymentRequest,
        User $reviewer,
        ?SubscriptionService $subscriptionService = null
    ): SubscriptionPaymentRequest {
        $subscriptionService = $subscriptionService ?? app(SubscriptionService::class);

        return DB::transaction(function () use ($paymentRequest, $reviewer, $subscriptionService) {
            $locked = SubscriptionPaymentRequest::withoutGlobalScopes()
                ->lockForUpdate()
                ->findOrFail($paymentRequest->id);

            if ($locked->status === SubscriptionPaymentRequest::STATUS_APPROVED) {
                throw new DomainException('This payment request has already been approved.');
            }

            if ($locked->status !== SubscriptionPaymentRequest::STATUS_PENDING) {
                throw new DomainException('Only pending payment requests can be approved. Rejected requests require a new receipt submission first.');
            }

            if (!$locked->receipts()->withoutGlobalScopes()->exists()) {
                throw new DomainException('Cannot approve a payment request without an uploaded receipt.');
            }

            $business = Business::lockForUpdate()->findOrFail($locked->business_id);
            $plan = SubscriptionPlan::findOrFail($locked->subscription_plan_id);

            // Honor the request's historical billing_period & price_snapshot_lkr
            $snapshotPlan = clone $plan;
            $snapshotPlan->billing_period = $locked->billing_period_snapshot;

            $approvedAt = Carbon::now();

            $subscription = $subscriptionService->activatePlan(
                $business,
                $snapshotPlan,
                $locked->billing_period_snapshot === SubscriptionPlan::PERIOD_YEARLY ? 'annually' : 'monthly',
                (float) $locked->price_snapshot_lkr,
                'bank_transfer',
                "Payment Request #{$locked->id} ({$locked->uuid})",
                $reviewer,
                $approvedAt
            );

            $locked->update([
                'status' => SubscriptionPaymentRequest::STATUS_APPROVED,
                'reviewed_by_user_id' => $reviewer->id,
                'reviewed_at' => $approvedAt,
            ]);

            AuditLog::create([
                'business_id' => $business->id,
                'user_id' => $reviewer->id,
                'event' => 'subscription_payment_approved',
                'auditable_type' => SubscriptionPaymentRequest::class,
                'auditable_id' => $locked->id,
                'old_values' => ['status' => SubscriptionPaymentRequest::STATUS_PENDING],
                'new_values' => [
                    'status' => SubscriptionPaymentRequest::STATUS_APPROVED,
                    'price_snapshot_lkr' => $locked->price_snapshot_lkr,
                    'subscription_id' => $subscription->id,
                    'subscription_starts_at' => $subscription->starts_at?->toIso8601String(),
                    'subscription_ends_at' => $subscription->ends_at?->toIso8601String(),
                ],
                'ip_address' => request()?->ip(),
                'user_agent' => request()?->userAgent(),
            ]);

            return $locked->load(['business', 'receipts', 'reviewer']);
        });
    }

    /**
     * Reject a pending payment request with a mandatory reason without activating any subscription.
     */
    public function rejectRequest(
        SubscriptionPaymentRequest $paymentRequest,
        User $reviewer,
        string $reason
    ): SubscriptionPaymentRequest {
        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 3) {
            throw new InvalidArgumentException('A rejection reason (minimum 3 characters) is required.');
        }

        return DB::transaction(function () use ($paymentRequest, $reviewer, $cleanReason) {
            $locked = SubscriptionPaymentRequest::withoutGlobalScopes()
                ->lockForUpdate()
                ->findOrFail($paymentRequest->id);

            if ($locked->status === SubscriptionPaymentRequest::STATUS_APPROVED) {
                throw new DomainException('Approved payment requests cannot be rejected.');
            }

            if ($locked->status !== SubscriptionPaymentRequest::STATUS_PENDING) {
                throw new DomainException('Only pending payment requests can be rejected.');
            }

            $reviewedAt = Carbon::now();

            $locked->update([
                'status' => SubscriptionPaymentRequest::STATUS_REJECTED,
                'rejection_reason' => $cleanReason,
                'reviewed_by_user_id' => $reviewer->id,
                'reviewed_at' => $reviewedAt,
            ]);

            AuditLog::create([
                'business_id' => $locked->business_id,
                'user_id' => $reviewer->id,
                'event' => 'subscription_payment_rejected',
                'auditable_type' => SubscriptionPaymentRequest::class,
                'auditable_id' => $locked->id,
                'old_values' => ['status' => SubscriptionPaymentRequest::STATUS_PENDING],
                'new_values' => [
                    'status' => SubscriptionPaymentRequest::STATUS_REJECTED,
                    'rejection_reason' => $cleanReason,
                ],
                'ip_address' => request()?->ip(),
                'user_agent' => request()?->userAgent(),
            ]);

            return $locked->load(['business', 'receipts', 'reviewer']);
        });
    }

    private function sanitizeFilename(string $name): string
    {
        $base = basename($name);
        $clean = preg_replace('/[^A-Za-z0-9._\-]/', '_', $base);

        return substr($clean ?: 'receipt', 0, 250);
    }
}
