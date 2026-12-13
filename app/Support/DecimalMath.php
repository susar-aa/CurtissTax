<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Decimal-safe arithmetic helper.
 * Uses ext-bcmath when available and falls back to pure-PHP arbitrary-precision
 * string/integer arithmetic so shared hosts without BCMath never lose precision.
 */
class DecimalMath
{
    private static bool $forcePurePhpFallback = false;

    public static function setForcePurePhpFallback(bool $force): void
    {
        self::$forcePurePhpFallback = $force;
    }

    private static function useBcmath(): bool
    {
        return !self::$forcePurePhpFallback && extension_loaded('bcmath');
    }

    public static function normalize(string $value): string
    {
        $trimmed = trim($value);
        if (!preg_match('/^-?\d+(\.\d+)?$/', $trimmed)) {
            throw new InvalidArgumentException("Invalid decimal value [{$value}].");
        }

        return $trimmed;
    }

    public static function add(string $a, string $b, int $scale = 2): string
    {
        $a = self::normalize($a);
        $b = self::normalize($b);

        if (self::useBcmath()) {
            return bcadd($a, $b, $scale);
        }

        [$intA, $decA, $signA] = self::split($a);
        [$intB, $decB, $signB] = self::split($b);
        $maxDec = max(strlen($decA), strlen($decB), $scale);

        $numA = self::toScaledInt($intA, $decA, $maxDec) * $signA;
        $numB = self::toScaledInt($intB, $decB, $maxDec) * $signB;

        return self::fromScaledInt($numA + $numB, $maxDec, $scale);
    }

    public static function sub(string $a, string $b, int $scale = 2): string
    {
        $b = self::normalize($b);
        $negB = str_starts_with($b, '-') ? substr($b, 1) : '-' . $b;

        return self::add($a, $negB, $scale);
    }

    public static function mul(string $a, string $b, int $scale = 8): string
    {
        $a = self::normalize($a);
        $b = self::normalize($b);

        if (self::useBcmath()) {
            return bcmul($a, $b, $scale);
        }

        [$intA, $decA, $signA] = self::split($a);
        [$intB, $decB, $signB] = self::split($b);
        $decLen = strlen($decA) + strlen($decB);

        $rawA = (int) ($intA . $decA);
        $rawB = (int) ($intB . $decB);
        $product = $rawA * $rawB * ($signA * $signB);

        return self::fromScaledInt($product, $decLen, $scale);
    }

    public static function div(string $a, string $b, int $scale = 8): string
    {
        $a = self::normalize($a);
        $b = self::normalize($b);

        if (self::comp($b, '0', 10) === 0) {
            throw new InvalidArgumentException('Division by zero.');
        }

        if (self::useBcmath()) {
            return bcdiv($a, $b, $scale);
        }

        [$intA, $decA, $signA] = self::split($a);
        [$intB, $decB, $signB] = self::split($b);
        $maxDec = max(strlen($decA), strlen($decB));

        $numA = self::toScaledInt($intA, $decA, $maxDec);
        $numB = self::toScaledInt($intB, $decB, $maxDec);

        $sign = ($signA * $signB) < 0 ? '-' : '';
        $quotient = intdiv($numA, $numB);
        $rem = $numA % $numB;

        $dec = '';
        for ($i = 0; $i < $scale; $i++) {
            $rem *= 10;
            $dec .= (string) intdiv($rem, $numB);
            $rem = $rem % $numB;
        }

        return $scale > 0 ? "{$sign}{$quotient}.{$dec}" : "{$sign}{$quotient}";
    }

    public static function comp(string $a, string $b, int $scale = 8): int
    {
        $a = self::normalize($a);
        $b = self::normalize($b);

        if (self::useBcmath()) {
            return bccomp($a, $b, $scale);
        }

        $diff = self::sub($a, $b, $scale);
        $clean = ltrim(ltrim($diff, '-'), '0.');
        if ($clean === '') {
            return 0;
        }

        return str_starts_with($diff, '-') ? -1 : 1;
    }

    public static function roundHalfUp(string $value, int $scale = 2): string
    {
        $normalized = self::normalize($value);
        $offset = '0.' . str_repeat('0', $scale) . '5';

        if (self::comp($normalized, '0', 10) >= 0) {
            return self::add($normalized, $offset, $scale);
        }

        return self::sub($normalized, $offset, $scale);
    }

    private static function split(string $val): array
    {
        $sign = 1;
        if (str_starts_with($val, '-')) {
            $sign = -1;
            $val = substr($val, 1);
        }
        $parts = explode('.', $val, 2);

        return [$parts[0], $parts[1] ?? '', $sign];
    }

    private static function toScaledInt(string $intPart, string $decPart, int $targetScale): int
    {
        $paddedDec = str_pad(substr($decPart, 0, $targetScale), $targetScale, '0', STR_PAD_RIGHT);
        return (int) ($intPart . $paddedDec);
    }

    private static function fromScaledInt(int $value, int $currentScale, int $targetScale): string
    {
        $sign = $value < 0 ? '-' : '';
        $abs = (string) abs($value);

        if ($currentScale === 0) {
            $intPart = $abs;
            $decPart = '';
        } else {
            $padded = str_pad($abs, $currentScale + 1, '0', STR_PAD_LEFT);
            $intPart = substr($padded, 0, -$currentScale);
            $decPart = substr($padded, -$currentScale);
        }

        if ($targetScale === 0) {
            return $sign . $intPart;
        }

        $decOut = str_pad(substr($decPart, 0, $targetScale), $targetScale, '0', STR_PAD_RIGHT);
        return "{$sign}{$intPart}.{$decOut}";
    }
}
