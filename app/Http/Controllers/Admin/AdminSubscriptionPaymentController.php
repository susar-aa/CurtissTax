<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SubscriptionPaymentReceipt;
use App\Models\SubscriptionPaymentRequest;
use App\Services\SubscriptionPaymentService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

class AdminSubscriptionPaymentController extends Controller
{
    public function index(Request $request)
    {
        $counts = [
            'pending' => SubscriptionPaymentRequest::withoutGlobalScopes()->where('status', SubscriptionPaymentRequest::STATUS_PENDING)->count(),
            'approved' => SubscriptionPaymentRequest::withoutGlobalScopes()->where('status', SubscriptionPaymentRequest::STATUS_APPROVED)->count(),
            'rejected' => SubscriptionPaymentRequest::withoutGlobalScopes()->where('status', SubscriptionPaymentRequest::STATUS_REJECTED)->count(),
            'total' => SubscriptionPaymentRequest::withoutGlobalScopes()->count(),
        ];

        $query = SubscriptionPaymentRequest::withoutGlobalScopes()
            ->join('businesses', 'subscription_payment_requests.business_id', '=', 'businesses.id')
            ->select([
                'subscription_payment_requests.id',
                'subscription_payment_requests.uuid',
                'subscription_payment_requests.business_id',
                'subscription_payment_requests.plan_name_snapshot',
                'subscription_payment_requests.billing_period_snapshot',
                'subscription_payment_requests.price_snapshot_lkr',
                'subscription_payment_requests.status',
                'subscription_payment_requests.submitted_at',
                'subscription_payment_requests.reviewed_at',
                'businesses.name as business_name',
                'businesses.email as business_email',
                'businesses.tin as business_tin',
            ]);

        if ($request->filled('status') && in_array($request->query('status'), [
            SubscriptionPaymentRequest::STATUS_PENDING,
            SubscriptionPaymentRequest::STATUS_APPROVED,
            SubscriptionPaymentRequest::STATUS_REJECTED,
        ], true)) {
            $query->where('subscription_payment_requests.status', $request->query('status'));
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->query('search'));
            $query->where(function ($q) use ($term) {
                $q->where('businesses.name', 'like', "{$term}%")
                    ->orWhere('businesses.email', 'like', "{$term}%")
                    ->orWhere('businesses.tin', 'like', "{$term}%")
                    ->orWhere('subscription_payment_requests.plan_name_snapshot', 'like', "{$term}%");
            });
        }

        // Default ordering shows pending requests first, then newest submissions
        $paymentRequests = $query
            ->orderByRaw("CASE WHEN subscription_payment_requests.status = 'pending' THEN 0 WHEN subscription_payment_requests.status = 'rejected' THEN 1 ELSE 2 END")
            ->orderByDesc('subscription_payment_requests.submitted_at')
            ->orderByDesc('subscription_payment_requests.id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.subscription-payments.index', compact('paymentRequests', 'counts'));
    }

    public function show(int $paymentRequest)
    {
        $requestModel = SubscriptionPaymentRequest::withoutGlobalScopes()
            ->with(['business.latestSubscription.plan', 'plan', 'bankAccount', 'receipts.uploader', 'submitter', 'reviewer'])
            ->findOrFail($paymentRequest);

        $auditLogs = AuditLog::where('auditable_type', SubscriptionPaymentRequest::class)
            ->where('auditable_id', $requestModel->id)
            ->with('user')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return view('admin.subscription-payments.show', [
            'paymentRequest' => $requestModel,
            'auditLogs' => $auditLogs,
        ]);
    }

    public function approve(int $paymentRequest, SubscriptionPaymentService $paymentService)
    {
        $requestModel = SubscriptionPaymentRequest::withoutGlobalScopes()->findOrFail($paymentRequest);

        try {
            $paymentService->approveRequest($requestModel, auth()->user());
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.subscription-payments.show', $requestModel->id)
            ->with('success', 'Payment request approved and subscription activated.');
    }

    public function reject(Request $request, int $paymentRequest, SubscriptionPaymentService $paymentService)
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $requestModel = SubscriptionPaymentRequest::withoutGlobalScopes()->findOrFail($paymentRequest);

        try {
            $paymentService->rejectRequest($requestModel, auth()->user(), $validated['rejection_reason']);
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['payment' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.subscription-payments.show', $requestModel->id)
            ->with('success', 'Payment request rejected. The customer can now upload a corrected receipt.');
    }

    public function downloadReceipt(int $receipt)
    {
        $receiptModel = SubscriptionPaymentReceipt::withoutGlobalScopes()->findOrFail($receipt);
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
