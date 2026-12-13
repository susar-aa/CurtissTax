<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class TrialHistory extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'key_version',
        'email_hash',
        'tin_hash',
        'reg_no_hash',
        'user_id',
        'business_id',
        'trial_started_at',
        'trial_ends_at',
        'created_at',
    ];

    protected $casts = [
        'key_version' => 'integer',
        'trial_started_at' => 'datetime',
        'trial_ends_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public static function activeKeyVersion(): int
    {
        $version = (int) config('trial.key_version', 1);
        if ($version < 1) {
            throw new RuntimeException('TRIAL_ELIGIBILITY_KEY_VERSION must be a positive integer.');
        }

        return $version;
    }

    /**
     * Validate and return raw binary bytes for the active TRIAL_ELIGIBILITY_KEY.
     * Never falls back to APP_KEY or any default secret.
     */
    public static function activeKey(): string
    {
        $configured = config('trial.key');

        if (!is_string($configured) || trim($configured) === '') {
            throw new RuntimeException('TRIAL_ELIGIBILITY_KEY is not configured. A dedicated >= 32-byte secret is required.');
        }

        $appKey = (string) config('app.key', '');
        if ($appKey !== '' && hash_equals($appKey, trim($configured))) {
            throw new RuntimeException('TRIAL_ELIGIBILITY_KEY must be distinct from APP_KEY.');
        }

        return self::decodeAndValidateKey($configured, 'TRIAL_ELIGIBILITY_KEY');
    }

    /**
     * Return [version => rawKeyBytes] for active key and any configured legacy keys.
     */
    public static function allVerificationKeys(): array
    {
        $activeVersion = self::activeKeyVersion();
        $keys = [
            $activeVersion => self::activeKey(),
        ];

        $legacy = config('trial.legacy_keys', []);
        if (is_array($legacy)) {
            foreach ($legacy as $ver => $raw) {
                $verInt = (int) $ver;
                if ($verInt >= 1 && $verInt !== $activeVersion && is_string($raw) && trim($raw) !== '') {
                    $keys[$verInt] = self::decodeAndValidateKey($raw, "TRIAL_ELIGIBILITY_LEGACY_KEYS[{$verInt}]");
                }
            }
        }

        return $keys;
    }

    private static function decodeAndValidateKey(string $rawKey, string $label): string
    {
        $trimmed = trim($rawKey);
        if (str_starts_with($trimmed, 'base64:')) {
            $decoded = base64_decode(substr($trimmed, 7), true);
            if ($decoded === false) {
                throw new RuntimeException("{$label} contains invalid base64 encoding.");
            }
            $binary = $decoded;
        } else {
            $binary = $trimmed;
        }

        $minBytes = (int) config('trial.min_key_bytes', 32);
        if (strlen($binary) < $minBytes) {
            throw new RuntimeException("{$label} must be at least {$minBytes} bytes (256 bits) long.");
        }

        return $binary;
    }

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    public static function normalizeTin(?string $tin): ?string
    {
        if ($tin === null) {
            return null;
        }
        $clean = strtoupper(preg_replace('/\s+/', '', trim($tin)));

        return $clean === '' ? null : $clean;
    }

    public static function normalizeRegNumber(?string $regNumber): ?string
    {
        if ($regNumber === null) {
            return null;
        }
        $clean = strtoupper(preg_replace('/[\s\-_]+/', '', trim($regNumber)));

        return $clean === '' ? null : $clean;
    }

    public static function hashEmail(string $email, ?string $rawKey = null): string
    {
        return hash_hmac('sha256', 'email:' . self::normalizeEmail($email), $rawKey ?? self::activeKey());
    }

    public static function hashTin(?string $tin, ?string $rawKey = null): ?string
    {
        $norm = self::normalizeTin($tin);

        return $norm === null ? null : hash_hmac('sha256', 'tin:' . $norm, $rawKey ?? self::activeKey());
    }

    public static function hashRegNumber(?string $regNumber, ?string $rawKey = null): ?string
    {
        $norm = self::normalizeRegNumber($regNumber);

        return $norm === null ? null : hash_hmac('sha256', 'reg:' . $norm, $rawKey ?? self::activeKey());
    }
}
