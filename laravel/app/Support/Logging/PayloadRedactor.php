<?php

namespace App\Support\Logging;

class PayloadRedactor
{
    private const SENSITIVE_KEYS = [
        'authorization',
        'cookie',
        'password',
        'password_confirmation',
        'secret',
        'token',
        'access_token',
        'refresh_token',
        'api_key',
    ];

    public static function redact(mixed $value, ?string $key = null): mixed
    {
        if ($key !== null && self::isSensitiveKey($key)) {
            return '[REDACTED]';
        }

        if (is_array($value)) {
            $redacted = [];

            foreach ($value as $itemKey => $itemValue) {
                $redacted[$itemKey] = self::redact($itemValue, is_string($itemKey) ? $itemKey : null);
            }

            return $redacted;
        }

        if (! is_string($value)) {
            return $value;
        }

        if ($key !== null && str_contains(strtolower($key), 'email')) {
            return self::maskEmail($value);
        }

        return mb_strlen($value) > 256
            ? mb_substr($value, 0, 256).'...[truncated]'
            : $value;
    }

    public static function summary(array $payload): array
    {
        $encoded = json_encode($payload);

        return [
            'payload.field_count' => count($payload),
            'payload.keys' => implode(',', array_keys($payload)),
            'payload.size_bytes' => $encoded === false ? 0 : strlen($encoded),
        ];
    }

    private static function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower($key);

        foreach (self::SENSITIVE_KEYS as $sensitiveKey) {
            if ($normalized === $sensitiveKey || str_contains($normalized, $sensitiveKey)) {
                return true;
            }
        }

        return false;
    }

    private static function maskEmail(string $email): string
    {
        if (! str_contains($email, '@')) {
            return '[REDACTED_EMAIL]';
        }

        [$localPart, $domain] = explode('@', $email, 2);
        $visible = mb_substr($localPart, 0, 2);
        $maskedLength = max(mb_strlen($localPart) - 2, 0);

        return sprintf('%s%s@%s', $visible, str_repeat('*', $maskedLength), $domain);
    }
}
