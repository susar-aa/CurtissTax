<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\VatRule;
use Carbon\Carbon;
use InvalidArgumentException;
use RuntimeException;

class VatRuleService
{
    /**
     * Resolve the VAT rule for a given category, supply date, and optional supply type.
     * - For today/future dates: requires an active rule (is_active = true).
     * - For historical dates (< today): prefers an active rule effective on that date,
     *   and falls back to historical rules effective on that date even if later disabled,
     *   ensuring past transactions remain reproducible without using current rates.
     */
    public function resolveRule(string $category, $supplyDate, ?string $supplyType = null): VatRule
    {
        $date = $supplyDate instanceof Carbon
            ? $supplyDate->toDateString()
            : Carbon::parse($supplyDate)->toDateString();

        $baseQuery = VatRule::where('category', $category)
            ->where('effective_from', '<=', $date)
            ->where(function ($q) use ($date) {
                $q->whereNull('effective_to')
                    ->orWhere('effective_to', '>=', $date);
            });

        if ($supplyType !== null) {
            $baseQuery->where('supply_type', $supplyType);
        }

        // 1. Prefer active rule effective on the supply date
        $rule = (clone $baseQuery)
            ->where('is_active', true)
            ->orderByDesc('effective_from')
            ->first();

        // 2. For historical dates, allow resolving disabled historical rules that covered that date
        if (!$rule && $date < Carbon::today()->toDateString()) {
            $rule = (clone $baseQuery)
                ->orderByDesc('effective_from')
                ->first();
        }

        if (!$rule) {
            $typeLabel = $supplyType ? " / supply_type [{$supplyType}]" : '';
            throw new RuntimeException("No VAT rule configured for category [{$category}]{$typeLabel} on [{$date}].");
        }

        return $rule;
    }

    /**
     * Ensure no overlapping active rule exists for the same (category, supply_type) and date range.
     */
    public function validateNoOverlap(
        string $category,
        string $supplyType,
        string $effectiveFrom,
        ?string $effectiveTo,
        ?int $ignoreRuleId = null
    ): void {
        if ($effectiveTo !== null && $effectiveTo < $effectiveFrom) {
            throw new InvalidArgumentException('Effective-to date cannot be earlier than effective-from date.');
        }

        $query = VatRule::where('category', $category)
            ->where('supply_type', $supplyType)
            ->where('is_active', true);

        if ($ignoreRuleId !== null) {
            $query->where('id', '!=', $ignoreRuleId);
        }

        $query->where(function ($q) use ($effectiveTo) {
            if ($effectiveTo !== null) {
                $q->where('effective_from', '<=', $effectiveTo);
            }
        })->where(function ($q) use ($effectiveFrom) {
            $q->whereNull('effective_to')
                ->orWhere('effective_to', '>=', $effectiveFrom);
        });

        if ($query->exists()) {
            throw new InvalidArgumentException(
                "An active VAT rule for [{$category} / {$supplyType}] already overlaps with [{$effectiveFrom} to " . ($effectiveTo ?? 'open') . '].'
            );
        }
    }

    /**
     * Create a new effective-dated VAT rule (super-admin only).
     */
    public function createRule(array $data, User $actor): VatRule
    {
        $isActive = (bool) ($data['is_active'] ?? true);

        if ($isActive) {
            $this->validateNoOverlap(
                $data['category'],
                $data['supply_type'],
                $data['effective_from'],
                $data['effective_to'] ?? null
            );
        }

        $rule = VatRule::create([
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'category' => $data['category'],
            'supply_type' => $data['supply_type'],
            'rate' => number_format((float) $data['rate'], 2, '.', ''),
            'effective_from' => $data['effective_from'],
            'effective_to' => $data['effective_to'] ?? null,
            'legal_reference' => trim($data['legal_reference']),
            'description' => $data['description'] ?? null,
            'qualifying_conditions' => $data['qualifying_conditions'] ?? null,
            'requires_evidence' => (bool) ($data['requires_evidence'] ?? false),
            'evidence_type' => $data['evidence_type'] ?? null,
            'is_active' => $isActive,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        AuditLog::create([
            'business_id' => null,
            'user_id' => $actor->id,
            'event' => 'vat_rule_created',
            'auditable_type' => VatRule::class,
            'auditable_id' => $rule->id,
            'old_values' => null,
            'new_values' => $rule->only(['code', 'category', 'supply_type', 'rate', 'effective_from', 'effective_to', 'legal_reference', 'is_active']),
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
        ]);

        return $rule;
    }

    /**
     * Enable or disable a VAT rule without deleting or mutating historical rules.
     */
    public function toggleStatus(VatRule $rule, User $actor): VatRule
    {
        $newStatus = !$rule->is_active;

        if ($newStatus) {
            $this->validateNoOverlap(
                $rule->category,
                $rule->supply_type,
                $rule->effective_from->toDateString(),
                $rule->effective_to?->toDateString(),
                $rule->id
            );
        }

        $oldValues = ['is_active' => $rule->is_active];
        $rule->update([
            'is_active' => $newStatus,
            'updated_by_user_id' => $actor->id,
        ]);

        AuditLog::create([
            'business_id' => null,
            'user_id' => $actor->id,
            'event' => $newStatus ? 'vat_rule_enabled' : 'vat_rule_disabled',
            'auditable_type' => VatRule::class,
            'auditable_id' => $rule->id,
            'old_values' => $oldValues,
            'new_values' => ['is_active' => $newStatus],
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
        ]);

        return $rule;
    }
}
