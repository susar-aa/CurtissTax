<?php

namespace App\Services;

use App\Models\Business;
use App\Models\TaxInvoiceNumberLog;
use App\Models\TaxInvoiceSequence;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TaxInvoiceNumberingService
{
    public const RESET_CONTINUOUS = 'continuous';
    public const RESET_MONTHLY = 'monthly';
    public const RESET_YEARLY = 'yearly';

    public const SERIAL_REGEX = '/^\d{2}(JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)_[A-Z0-9]{1,15}_\d+$/';

    /**
     * Format a statutory tax invoice serial number per Gazette No. 2481/22 (Annexure I §4.1(a)),
     * IRD Circular SEC/2026/E/03 (May 20, 2026), and Gazette No. 2500/106 (effective Oct 1, 2026):
     * YYMMM_QQQQ_XXXXX (no spaces, max 40 characters; delimiter centrally controlled).
     */
    public function formatSerialNumber(
        Carbon $invoiceDate,
        string $branchCode,
        int $serialNumber,
        int $paddingLength = 1
    ): string {
        $branchCode = $this->validateBranchCode($branchCode);
        $delimiter = (string) config('vat.default_serial_delimiter', '_');
        if ($delimiter !== '_') {
            throw new InvalidArgumentException('Central statutory serial delimiter must be "_".');
        }
        if ($serialNumber < 1) {
            throw new InvalidArgumentException('Serial number must be at least 1.');
        }

        $yy = $invoiceDate->format('y');
        $mmm = strtoupper($invoiceDate->format('M'));
        $serialPart = $paddingLength > 1
            ? str_pad((string) $serialNumber, $paddingLength, '0', STR_PAD_LEFT)
            : (string) $serialNumber;

        $formatted = "{$yy}{$mmm}{$delimiter}{$branchCode}{$delimiter}{$serialPart}";

        $this->assertValidFormattedSerial($formatted);

        return $formatted;
    }

    /**
     * Validate a formatted serial string against Gazette 2481/22 rules.
     */
    public function assertValidFormattedSerial(string $serial): void
    {
        if (strpos($serial, ' ') !== false || strlen($serial) > 40 || !preg_match(self::SERIAL_REGEX, $serial)) {
            throw new InvalidArgumentException(
                "Formatted tax invoice number [{$serial}] violates Gazette 2481/22 format (YYMMM_QQQQ_XXXXX, no spaces, max 40 chars)."
            );
        }
    }

    /**
     * Atomically allocate the next statutory tax invoice serial number using DB transactions and row locking.
     * In the invoice module (Stage 7), call this inside the same DB::transaction() that persists the invoice
     * so failed invoice saves roll back the sequence allocation cleanly.
     */
    public function allocateNext(Business $business, $invoiceDate, string $branchCode = 'MAIN', ?User $actor = null): array
    {
        $date = $invoiceDate instanceof Carbon
            ? $invoiceDate->copy()
            : Carbon::parse($invoiceDate);

        $vatStatus = $business->vatRegistrationStatusOn($date);
        if ($vatStatus === Business::VAT_STATUS_UNKNOWN) {
            throw new DomainException("Business VAT registration status on [{$date->toDateString()}] is unknown and cannot allocate statutory VAT tax invoice numbers.");
        }

        if ($vatStatus !== Business::VAT_STATUS_REGISTERED) {
            throw new DomainException("Business was not VAT-registered on [{$date->toDateString()}] and cannot allocate statutory VAT tax invoice numbers.");
        }

        $branchCode = $this->validateBranchCode($branchCode);
        $yy = $date->format('y');
        $mmm = strtoupper($date->format('M'));
        $monthPeriodKey = $yy . $mmm;

        return DB::transaction(function () use ($business, $date, $branchCode, $yy, $monthPeriodKey, $actor) {
            TaxInvoiceSequence::firstOrCreate(
                [
                    'business_id' => $business->id,
                    'branch_code' => $branchCode,
                ],
                [
                    'delimiter' => config('vat.default_serial_delimiter', '_'),
                    'reset_policy' => self::RESET_CONTINUOUS,
                    'next_serial' => 1,
                    'padding_length' => 1,
                ]
            );

            $sequence = TaxInvoiceSequence::where('business_id', $business->id)
                ->where('branch_code', $branchCode)
                ->lockForUpdate()
                ->firstOrFail();

            $serial = (int) $sequence->next_serial;

            if ($sequence->reset_policy === self::RESET_MONTHLY) {
                if ($sequence->last_period_key !== null && $sequence->last_period_key !== $monthPeriodKey) {
                    $serial = 1;
                }
            } elseif ($sequence->reset_policy === self::RESET_YEARLY) {
                $lastYear = $sequence->last_period_key !== null ? substr($sequence->last_period_key, 0, 2) : null;
                if ($lastYear !== null && $lastYear !== $yy) {
                    $serial = 1;
                }
            }

            $formatted = $this->formatSerialNumber($date, $branchCode, $serial, (int) $sequence->padding_length);

            while (TaxInvoiceNumberLog::where('business_id', $business->id)->where('serial_number', $formatted)->exists()) {
                $serial++;
                $formatted = $this->formatSerialNumber($date, $branchCode, $serial, (int) $sequence->padding_length);
            }

            TaxInvoiceNumberLog::create([
                'business_id' => $business->id,
                'sequence_id' => $sequence->id,
                'serial_number' => $formatted,
                'period_key' => $monthPeriodKey,
                'branch_code' => $branchCode,
                'numeric_serial' => $serial,
                'invoice_date' => $date->toDateString(),
                'allocated_by_user_id' => $actor?->id,
            ]);

            $sequence->update([
                'last_period_key' => $monthPeriodKey,
                'next_serial' => $serial + 1,
                'last_issued_number' => $formatted,
            ]);

            return [
                'serial_number' => $formatted,
                'numeric_serial' => $serial,
                'branch_code' => $branchCode,
                'period_key' => $monthPeriodKey,
            ];
        });
    }

    public function validateBranchCode(string $branchCode): string
    {
        $clean = strtoupper(trim($branchCode));
        if (!preg_match('/^[A-Z0-9]{1,15}$/', $clean)) {
            throw new InvalidArgumentException('Branch/entity code (QQQQ) must be 1 to 15 alphanumeric characters with no spaces.');
        }

        return $clean;
    }
}
