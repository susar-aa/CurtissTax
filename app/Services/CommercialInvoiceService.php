<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Business;
use App\Models\BusinessSetting;
use App\Models\CommercialInvoice;
use App\Models\CommercialInvoiceHistory;
use App\Models\CommercialInvoiceItem;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Support\DecimalMath;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CommercialInvoiceService
{
    public function createDraft(Business $business, User $user, array $data): CommercialInvoice
    {
        return DB::transaction(function () use ($business, $user, $data) {
            $business->loadMissing('settings');
            $prepared = $this->prepareInvoiceData($business, $data);

            $invoice = CommercialInvoice::create(array_merge($prepared['header'], [
                'business_id' => $business->id,
                'status' => CommercialInvoice::STATUS_DRAFT,
                'created_by_user_id' => $user->id,
                'updated_by_user_id' => $user->id,
            ]));

            foreach ($prepared['items'] as $idx => $itemData) {
                CommercialInvoiceItem::create(array_merge($itemData, [
                    'business_id' => $business->id,
                    'commercial_invoice_id' => $invoice->id,
                    'line_number' => $idx + 1,
                ]));
            }

            CommercialInvoiceHistory::create([
                'business_id' => $business->id,
                'commercial_invoice_id' => $invoice->id,
                'user_id' => $user->id,
                'event' => 'created_draft',
                'from_status' => null,
                'to_status' => CommercialInvoice::STATUS_DRAFT,
                'notes' => 'Commercial invoice draft created.',
                'created_at' => Carbon::now(),
            ]);

            AuditLog::create([
                'business_id' => $business->id,
                'user_id' => $user->id,
                'event' => 'commercial_invoice_draft_created',
                'auditable_type' => CommercialInvoice::class,
                'auditable_id' => $invoice->id,
                'new_values' => [
                    'customer_name' => $invoice->customer_name,
                    'grand_total' => $invoice->grand_total,
                ],
            ]);

            return $invoice->fresh(['items', 'customer', 'histories']);
        });
    }

    public function updateDraft(CommercialInvoice $invoice, Business $business, User $user, array $data): CommercialInvoice
    {
        if ($invoice->business_id !== $business->id) {
            throw new DomainException('Tenant mismatch.');
        }

        return DB::transaction(function () use ($invoice, $business, $user, $data) {
            $locked = CommercialInvoice::where('id', $invoice->id)
                ->where('business_id', $business->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$locked->isDraft()) {
                throw new DomainException('Only draft commercial invoices can be edited.');
            }

            $business->loadMissing('settings');
            $prepared = $this->prepareInvoiceData($business, $data);

            $locked->update(array_merge($prepared['header'], [
                'updated_by_user_id' => $user->id,
            ]));

            CommercialInvoiceItem::where('commercial_invoice_id', $locked->id)
                ->where('business_id', $business->id)
                ->delete();

            foreach ($prepared['items'] as $idx => $itemData) {
                CommercialInvoiceItem::create(array_merge($itemData, [
                    'business_id' => $business->id,
                    'commercial_invoice_id' => $locked->id,
                    'line_number' => $idx + 1,
                ]));
            }

            CommercialInvoiceHistory::create([
                'business_id' => $business->id,
                'commercial_invoice_id' => $locked->id,
                'user_id' => $user->id,
                'event' => 'updated_draft',
                'from_status' => CommercialInvoice::STATUS_DRAFT,
                'to_status' => CommercialInvoice::STATUS_DRAFT,
                'notes' => 'Commercial invoice draft updated.',
                'created_at' => Carbon::now(),
            ]);

            AuditLog::create([
                'business_id' => $business->id,
                'user_id' => $user->id,
                'event' => 'commercial_invoice_draft_updated',
                'auditable_type' => CommercialInvoice::class,
                'auditable_id' => $locked->id,
                'new_values' => [
                    'customer_name' => $locked->customer_name,
                    'grand_total' => $locked->grand_total,
                ],
            ]);

            return $locked->fresh(['items', 'customer', 'histories']);
        });
    }

    public function issue(CommercialInvoice $invoice, Business $business, User $user): CommercialInvoice
    {
        if ($invoice->business_id !== $business->id) {
            throw new DomainException('Tenant mismatch.');
        }

        return DB::transaction(function () use ($invoice, $business, $user) {
            $locked = CommercialInvoice::where('id', $invoice->id)
                ->where('business_id', $business->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$locked->isDraft()) {
                throw new DomainException('Only draft commercial invoices can be issued.');
            }

            $itemsCount = CommercialInvoiceItem::where('commercial_invoice_id', $locked->id)
                ->where('business_id', $business->id)
                ->count();

            if ($itemsCount === 0) {
                throw new DomainException('Commercial invoice must contain at least one line item before issuing.');
            }

            // Lock BusinessSetting row for concurrency-safe sequential number allocation
            $settings = BusinessSetting::where('business_id', $business->id)
                ->lockForUpdate()
                ->first();

            if (!$settings) {
                $settings = BusinessSetting::create([
                    'business_id' => $business->id,
                    'invoice_prefix' => 'INV-',
                    'invoice_next_number' => 1001,
                    'invoice_number_padding' => 4,
                ]);
                $settings = BusinessSetting::where('id', $settings->id)->lockForUpdate()->firstOrFail();
            }

            $prefix = $settings->invoice_prefix ?: 'INV-';
            $padding = max(1, min(8, (int) ($settings->invoice_number_padding ?? 4)));
            $nextNumber = max(1, (int) ($settings->invoice_next_number ?? 1001));

            do {
                $candidateNumber = $prefix . str_pad((string) $nextNumber, $padding, '0', STR_PAD_LEFT);
                $exists = CommercialInvoice::where('business_id', $business->id)
                    ->where('invoice_number', $candidateNumber)
                    ->exists();
                $nextNumber++;
            } while ($exists);

            $settings->update(['invoice_next_number' => $nextNumber]);

            $timezone = $settings->timezone ?: config('app.timezone', 'Asia/Colombo');
            $issuedAt = Carbon::now($timezone);

            $locked->update([
                'status' => CommercialInvoice::STATUS_ISSUED,
                'invoice_number' => $candidateNumber,
                'issued_at' => $issuedAt,
                'issued_by_user_id' => $user->id,
                'updated_by_user_id' => $user->id,
            ]);

            CommercialInvoiceHistory::create([
                'business_id' => $business->id,
                'commercial_invoice_id' => $locked->id,
                'user_id' => $user->id,
                'event' => 'issued',
                'from_status' => CommercialInvoice::STATUS_DRAFT,
                'to_status' => CommercialInvoice::STATUS_ISSUED,
                'notes' => "Commercial invoice issued as {$candidateNumber}.",
                'metadata' => [
                    'invoice_number' => $candidateNumber,
                    'grand_total' => $locked->grand_total,
                ],
                'created_at' => Carbon::now(),
            ]);

            AuditLog::create([
                'business_id' => $business->id,
                'user_id' => $user->id,
                'event' => 'commercial_invoice_issued',
                'auditable_type' => CommercialInvoice::class,
                'auditable_id' => $locked->id,
                'new_values' => [
                    'invoice_number' => $candidateNumber,
                    'grand_total' => $locked->grand_total,
                    'issued_at' => $issuedAt->toIso8601String(),
                ],
            ]);

            return $locked->fresh(['items', 'customer', 'histories']);
        });
    }

    public function cancel(CommercialInvoice $invoice, Business $business, User $user, string $reason): CommercialInvoice
    {
        if ($invoice->business_id !== $business->id) {
            throw new DomainException('Tenant mismatch.');
        }

        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 3) {
            throw new InvalidArgumentException('A cancellation reason (minimum 3 characters) is required.');
        }

        return DB::transaction(function () use ($invoice, $business, $user, $cleanReason) {
            $locked = CommercialInvoice::where('id', $invoice->id)
                ->where('business_id', $business->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$locked->isIssued()) {
                throw new DomainException('Only issued commercial invoices can be cancelled.');
            }

            $cancelledAt = Carbon::now();

            $locked->update([
                'status' => CommercialInvoice::STATUS_CANCELLED,
                'cancelled_at' => $cancelledAt,
                'cancelled_by_user_id' => $user->id,
                'cancellation_reason' => $cleanReason,
                'updated_by_user_id' => $user->id,
            ]);

            CommercialInvoiceHistory::create([
                'business_id' => $business->id,
                'commercial_invoice_id' => $locked->id,
                'user_id' => $user->id,
                'event' => 'cancelled',
                'from_status' => CommercialInvoice::STATUS_ISSUED,
                'to_status' => CommercialInvoice::STATUS_CANCELLED,
                'notes' => "Commercial invoice cancelled: {$cleanReason}",
                'metadata' => ['reason' => $cleanReason],
                'created_at' => $cancelledAt,
            ]);

            AuditLog::create([
                'business_id' => $business->id,
                'user_id' => $user->id,
                'event' => 'commercial_invoice_cancelled',
                'auditable_type' => CommercialInvoice::class,
                'auditable_id' => $locked->id,
                'old_values' => ['status' => CommercialInvoice::STATUS_ISSUED],
                'new_values' => [
                    'status' => CommercialInvoice::STATUS_CANCELLED,
                    'cancellation_reason' => $cleanReason,
                ],
            ]);

            return $locked->fresh(['items', 'customer', 'histories']);
        });
    }

    public function deleteDraft(CommercialInvoice $invoice, Business $business, User $user): void
    {
        if ($invoice->business_id !== $business->id) {
            throw new DomainException('Tenant mismatch.');
        }

        DB::transaction(function () use ($invoice, $business, $user) {
            $locked = CommercialInvoice::where('id', $invoice->id)
                ->where('business_id', $business->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$locked->isDraft()) {
                throw new DomainException('Issued or cancelled commercial invoices cannot be deleted.');
            }

            $id = $locked->id;
            $customerName = $locked->customer_name;

            CommercialInvoiceItem::where('commercial_invoice_id', $locked->id)->delete();
            CommercialInvoiceHistory::where('commercial_invoice_id', $locked->id)->delete();
            $locked->delete();

            AuditLog::create([
                'business_id' => $business->id,
                'user_id' => $user->id,
                'event' => 'commercial_invoice_draft_deleted',
                'auditable_type' => CommercialInvoice::class,
                'auditable_id' => $id,
                'old_values' => ['customer_name' => $customerName],
            ]);
        });
    }

    private function prepareInvoiceData(Business $business, array $data): array
    {
        $settings = $business->settings;
        $branchId = !empty($data['branch_id']) ? (int) $data['branch_id'] : null;

        if ($branchId !== null) {
            $branchExists = Branch::where('id', $branchId)
                ->where('business_id', $business->id)
                ->exists();
            if (!$branchExists) {
                throw new InvalidArgumentException('Selected branch does not belong to this business.');
            }
        }

        $customerId = !empty($data['customer_id']) ? (int) $data['customer_id'] : null;
        $customer = null;
        if ($customerId !== null) {
            $customer = Customer::where('id', $customerId)
                ->where('business_id', $business->id)
                ->first();
            if (!$customer) {
                throw new InvalidArgumentException('Selected customer does not belong to this business.');
            }
        }

        $customerName = trim((string) ($data['customer_name'] ?? $customer?->name ?? ''));
        if ($customerName === '') {
            throw new InvalidArgumentException('Customer name is required.');
        }

        $rawItems = $data['items'] ?? [];
        if (!is_array($rawItems) || count($rawItems) === 0) {
            throw new InvalidArgumentException('At least one line item is required.');
        }

        $subtotalBeforeDiscount = '0.00';
        $lineDiscountTotal = '0.00';
        $preparedItems = [];

        foreach ($rawItems as $raw) {
            $productId = !empty($raw['product_id']) ? (int) $raw['product_id'] : null;
            $product = null;
            if ($productId !== null) {
                $product = Product::where('id', $productId)
                    ->where('business_id', $business->id)
                    ->first();
                if (!$product) {
                    throw new InvalidArgumentException('Selected product does not belong to this business.');
                }
            }

            $description = trim((string) ($raw['description'] ?? $product?->name ?? ''));
            if ($description === '') {
                throw new InvalidArgumentException('Each line item requires a description.');
            }

            $quantity = DecimalMath::normalize((string) ($raw['quantity'] ?? '1'));
            $unitPrice = DecimalMath::normalize((string) ($raw['unit_price'] ?? ($product?->selling_price ?? '0')));
            $discountAmount = DecimalMath::roundHalfUp(DecimalMath::normalize((string) ($raw['discount_amount'] ?? '0')), 2);

            if (DecimalMath::comp($quantity, '0', 4) <= 0) {
                throw new InvalidArgumentException('Line item quantity must be greater than zero.');
            }
            if (DecimalMath::comp($unitPrice, '0', 2) < 0 || DecimalMath::comp($discountAmount, '0', 2) < 0) {
                throw new InvalidArgumentException('Unit price and discount cannot be negative.');
            }

            $lineBeforeDiscount = DecimalMath::roundHalfUp(DecimalMath::mul($quantity, $unitPrice, 6), 2);
            if (DecimalMath::comp($discountAmount, $lineBeforeDiscount, 2) > 0) {
                throw new InvalidArgumentException('Line discount cannot exceed line amount.');
            }

            $lineTotal = DecimalMath::roundHalfUp(DecimalMath::sub($lineBeforeDiscount, $discountAmount, 2), 2);

            $subtotalBeforeDiscount = DecimalMath::add($subtotalBeforeDiscount, $lineBeforeDiscount, 2);
            $lineDiscountTotal = DecimalMath::add($lineDiscountTotal, $discountAmount, 2);

            $preparedItems[] = [
                'product_id' => $product?->id,
                'item_type' => in_array($raw['item_type'] ?? ($product?->type ?? 'product'), ['product', 'service'], true)
                    ? ($raw['item_type'] ?? ($product?->type ?? 'product'))
                    : 'product',
                'item_code' => $raw['item_code'] ?? $product?->code,
                'description' => $description,
                'unit_of_measure' => $raw['unit_of_measure'] ?? $product?->unit_of_measure,
                'quantity' => DecimalMath::roundHalfUp($quantity, 4),
                'unit_price' => DecimalMath::roundHalfUp($unitPrice, 2),
                'discount_amount' => $discountAmount,
                'line_total' => $lineTotal,
            ];
        }

        $afterLineDiscounts = DecimalMath::roundHalfUp(DecimalMath::sub($subtotalBeforeDiscount, $lineDiscountTotal, 2), 2);
        $invoiceDiscountAmount = DecimalMath::roundHalfUp(DecimalMath::normalize((string) ($data['invoice_discount_amount'] ?? '0')), 2);

        if (DecimalMath::comp($invoiceDiscountAmount, '0', 2) < 0) {
            throw new InvalidArgumentException('Invoice discount cannot be negative.');
        }
        if (DecimalMath::comp($invoiceDiscountAmount, $afterLineDiscounts, 2) > 0) {
            throw new InvalidArgumentException('Invoice discount cannot exceed subtotal after line discounts.');
        }

        $discountTotal = DecimalMath::roundHalfUp(DecimalMath::add($lineDiscountTotal, $invoiceDiscountAmount, 2), 2);
        $grandTotal = DecimalMath::roundHalfUp(DecimalMath::sub($afterLineDiscounts, $invoiceDiscountAmount, 2), 2);

        $locale = in_array($data['invoice_locale'] ?? ($settings?->invoice_locale ?? 'en'), ['en', 'si', 'ta'], true)
            ? ($data['invoice_locale'] ?? ($settings?->invoice_locale ?? 'en'))
            : 'en';

        $showBank = array_key_exists('show_bank_details', $data)
            ? (bool) $data['show_bank_details']
            : (bool) ($settings?->show_bank_details ?? false);

        $bankSnapshot = null;
        if ($showBank && $settings) {
            $bankSnapshot = [
                'bank_name' => $settings->bank_name,
                'bank_branch' => $settings->bank_branch,
                'bank_account_name' => $settings->bank_account_name,
                'bank_account_number' => $settings->bank_account_number,
                'bank_swift_code' => $settings->bank_swift_code,
            ];
        }

        $sellerAddress = implode(', ', array_filter([
            $business->address,
            $business->city,
            $business->district,
        ]));

        $customerBillingAddress = $data['customer_billing_address'] ?? null;
        if (empty($customerBillingAddress) && $customer) {
            $customerBillingAddress = implode(', ', array_filter([
                $customer->billing_address_line1,
                $customer->billing_address_line2,
                $customer->city,
                $customer->district,
                $customer->country,
            ])) ?: null;
        }

        $customerShippingAddress = $data['customer_shipping_address'] ?? null;
        if (empty($customerShippingAddress) && $customer) {
            $customerShippingAddress = implode(', ', array_filter([
                $customer->shipping_address_line1,
                $customer->shipping_address_line2,
                $customer->shipping_city,
                $customer->shipping_district,
                $customer->shipping_country,
            ])) ?: null;
        }

        return [
            'header' => [
                'branch_id' => $branchId,
                'customer_id' => $customer?->id,
                'invoice_locale' => $locale,
                'currency' => 'LKR',
                'invoice_date' => $data['invoice_date'] ?? Carbon::today()->toDateString(),
                'payment_terms' => $data['payment_terms'] ?? null,
                'due_date' => !empty($data['due_date']) ? $data['due_date'] : null,
                'seller_name' => $business->name,
                'seller_legal_name' => $business->legal_name,
                'seller_registration_number' => $business->registration_number,
                'seller_address' => $sellerAddress ?: null,
                'seller_phone' => $business->phone,
                'seller_email' => $business->email,
                'seller_website' => $business->website,
                'customer_type' => $customer?->customer_type ?? ($data['customer_type'] ?? 'business'),
                'customer_name' => $customerName,
                'customer_code' => $customer?->customer_code ?? ($data['customer_code'] ?? null),
                'customer_contact_person' => $customer?->contact_person ?? ($data['customer_contact_person'] ?? null),
                'customer_phone' => $customer?->phone ?? ($data['customer_phone'] ?? null),
                'customer_email' => $customer?->email ?? ($data['customer_email'] ?? null),
                'customer_billing_address' => $customerBillingAddress,
                'customer_shipping_address' => $customerShippingAddress,
                'subtotal_before_discount' => $subtotalBeforeDiscount,
                'line_discount_total' => $lineDiscountTotal,
                'invoice_discount_amount' => $invoiceDiscountAmount,
                'discount_total' => $discountTotal,
                'grand_total' => $grandTotal,
                'notes' => $data['notes'] ?? null,
                'terms' => $data['terms'] ?? ($settings?->invoice_terms ?? null),
                'footer_notes' => $data['footer_notes'] ?? ($settings?->invoice_footer_notes ?? null),
                'payment_instructions' => $data['payment_instructions'] ?? ($settings?->invoice_payment_instructions ?? null),
                'show_bank_details' => $showBank,
                'bank_details_snapshot' => $bankSnapshot,
            ],
            'items' => $preparedItems,
        ];
    }
}
