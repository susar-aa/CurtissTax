<?php

namespace App\Services;

use App\Models\Business;
use App\Models\VatRule;
use App\Support\DecimalMath;
use Carbon\Carbon;
use DomainException;
use InvalidArgumentException;

class VatCalculationService
{
    private VatRuleService $ruleService;

    public function __construct(VatRuleService $ruleService)
    {
        $this->ruleService = $ruleService;
    }

    /**
     * Decimal-safe half-up rounding (uses BCMath or pure-PHP string arithmetic fallback).
     */
    public function roundHalfUp(string $value, int $scale = 2): string
    {
        return DecimalMath::roundHalfUp($value, $scale);
    }

    /**
     * Calculate VAT for a single supply line on a specific supply date.
     *
     * @param array $line [
     *   'amount' => '1000.00',
     *   'quantity' => '1',
     *   'category' => 'standard'|'zero_rated'|'exempt'|'out_of_scope',
     *   'supply_type' => optional specific qualifying supply_type,
     *   'eligibility_confirmed' => bool (required for zero_rated / exempt if supply_type omitted),
     *   'is_vat_inclusive' => false
     * ]
     */
    public function calculateLine(array $line, Business $business, $supplyDate): array
    {
        $date = $supplyDate instanceof Carbon
            ? $supplyDate->toDateString()
            : Carbon::parse($supplyDate)->toDateString();

        $category = $line['category'] ?? null;

        if ($category === VatRule::CATEGORY_FINANCIAL_SERVICES) {
            throw new DomainException(
                'Financial-services VAT (Section 25C) is computed on institutional value addition rather than ordinary invoice lines and is not supported by line-item invoice calculation.'
            );
        }

        if (!in_array($category, [
            VatRule::CATEGORY_STANDARD,
            VatRule::CATEGORY_ZERO_RATED,
            VatRule::CATEGORY_EXEMPT,
            VatRule::CATEGORY_OUT_OF_SCOPE,
        ], true)) {
            throw new InvalidArgumentException("Invalid VAT category [{$category}].");
        }

        // Check historical VAT registration status on the supply date (registered / unregistered / unknown)
        $vatStatus = $business->vatRegistrationStatusOn($date);
        if ($vatStatus === Business::VAT_STATUS_UNKNOWN && in_array($category, [
            VatRule::CATEGORY_STANDARD,
            VatRule::CATEGORY_ZERO_RATED,
        ], true)) {
            throw new DomainException("Business VAT registration status on [{$date}] is unknown; statutory VAT calculation is blocked until registration history is verified.");
        }

        if ($vatStatus !== Business::VAT_STATUS_REGISTERED && in_array($category, [
            VatRule::CATEGORY_STANDARD,
            VatRule::CATEGORY_ZERO_RATED,
        ], true)) {
            throw new DomainException("Business was not VAT-registered on [{$date}] and cannot charge VAT or issue statutory VAT calculations.");
        }

        $supplyType = $line['supply_type'] ?? null;

        // Require explicit qualifying supply_type or eligibility confirmation for zero-rated/exempt supplies
        if (in_array($category, [VatRule::CATEGORY_ZERO_RATED, VatRule::CATEGORY_EXEMPT], true)) {
            if (empty($supplyType) && empty($line['eligibility_confirmed'])) {
                throw new InvalidArgumentException(
                    "Supply [{$category}] requires an explicit qualifying supply_type or eligibility_confirmed flag."
                );
            }
        }

        $rule = $this->ruleService->resolveRule($category, $date, $supplyType);

        $unitAmount = DecimalMath::normalize((string) ($line['amount'] ?? '0'));
        $quantity = DecimalMath::normalize((string) ($line['quantity'] ?? '1'));
        $isInclusive = (bool) ($line['is_vat_inclusive'] ?? false);

        if (DecimalMath::comp($unitAmount, '0', 8) < 0 || DecimalMath::comp($quantity, '0', 8) < 0) {
            throw new InvalidArgumentException('Amount and quantity must be non-negative.');
        }

        $lineBaseTotal = DecimalMath::roundHalfUp(DecimalMath::mul($unitAmount, $quantity, 8), 2);
        $rate = DecimalMath::normalize((string) $rule->rate);

        if (DecimalMath::comp($rate, '0', 4) === 0) {
            $netAmount = $lineBaseTotal;
            $vatAmount = '0.00';
            $grossAmount = $lineBaseTotal;
        } elseif ($isInclusive) {
            $grossAmount = $lineBaseTotal;
            $divisor = DecimalMath::add('100', $rate, 6);
            $netRaw = DecimalMath::div(DecimalMath::mul($grossAmount, '100', 8), $divisor, 8);
            $netAmount = DecimalMath::roundHalfUp($netRaw, 2);
            $vatAmount = DecimalMath::sub($grossAmount, $netAmount, 2);
        } else {
            $netAmount = $lineBaseTotal;
            $vatRaw = DecimalMath::div(DecimalMath::mul($netAmount, $rate, 8), '100', 8);
            $vatAmount = DecimalMath::roundHalfUp($vatRaw, 2);
            $grossAmount = DecimalMath::add($netAmount, $vatAmount, 2);
        }

        return [
            'category' => $category,
            'supply_type' => $rule->supply_type,
            'rule_id' => $rule->id,
            'rule_code' => $rule->code,
            'legal_reference' => $rule->legal_reference,
            'requires_evidence' => (bool) $rule->requires_evidence,
            'evidence_type' => $rule->evidence_type,
            'rate' => DecimalMath::roundHalfUp($rate, 2),
            'is_vat_inclusive' => $isInclusive,
            'quantity' => DecimalMath::roundHalfUp($quantity, 2),
            'unit_amount' => DecimalMath::roundHalfUp($unitAmount, 2),
            'net_amount' => $netAmount,
            'vat_amount' => $vatAmount,
            'gross_amount' => $grossAmount,
        ];
    }

    /**
     * Calculate line-level and total-level VAT across multiple tax treatments in a transaction.
     */
    public function calculateTransaction(array $lines, Business $business, $supplyDate): array
    {
        if (empty($lines)) {
            throw new InvalidArgumentException('At least one line item is required for VAT calculation.');
        }

        $calculatedLines = [];
        $totalNet = '0.00';
        $totalTaxable = '0.00';
        $totalZeroRated = '0.00';
        $totalExempt = '0.00';
        $totalOutOfScope = '0.00';
        $totalVat = '0.00';
        $totalGross = '0.00';
        $appliedRules = [];

        foreach ($lines as $line) {
            $calc = $this->calculateLine($line, $business, $supplyDate);
            $calculatedLines[] = $calc;

            $totalNet = DecimalMath::add($totalNet, $calc['net_amount'], 2);
            $totalVat = DecimalMath::add($totalVat, $calc['vat_amount'], 2);
            $totalGross = DecimalMath::add($totalGross, $calc['gross_amount'], 2);

            if ($calc['category'] === VatRule::CATEGORY_STANDARD) {
                $totalTaxable = DecimalMath::add($totalTaxable, $calc['net_amount'], 2);
            } elseif ($calc['category'] === VatRule::CATEGORY_ZERO_RATED) {
                $totalZeroRated = DecimalMath::add($totalZeroRated, $calc['net_amount'], 2);
            } elseif ($calc['category'] === VatRule::CATEGORY_EXEMPT) {
                $totalExempt = DecimalMath::add($totalExempt, $calc['net_amount'], 2);
            } elseif ($calc['category'] === VatRule::CATEGORY_OUT_OF_SCOPE) {
                $totalOutOfScope = DecimalMath::add($totalOutOfScope, $calc['net_amount'], 2);
            }

            $appliedRules[$calc['rule_code']] = [
                'rule_id' => $calc['rule_id'],
                'code' => $calc['rule_code'],
                'category' => $calc['category'],
                'supply_type' => $calc['supply_type'],
                'rate' => $calc['rate'],
                'legal_reference' => $calc['legal_reference'],
            ];
        }

        return [
            'currency' => 'LKR',
            'lines' => $calculatedLines,
            'totals' => [
                'net_amount' => $totalNet,
                'taxable_amount' => $totalTaxable,
                'zero_rated_amount' => $totalZeroRated,
                'exempt_amount' => $totalExempt,
                'out_of_scope_amount' => $totalOutOfScope,
                'vat_amount' => $totalVat,
                'gross_amount' => $totalGross,
            ],
            'applied_rules' => array_values($appliedRules),
        ];
    }
}
