<?php

namespace App\Services;

class PhoneNumberValidator
{
    /**
     * Normalize and validate a phone number to E.164 format (+<country><number>).
     * Returns null if invalid or ambiguous; never fabricates digits.
     */
    public function normalizeToE164(?string $raw, string $defaultCountryCode = '+91'): ?string
    {
        if ($raw === null) {
            return null;
        }

        $cleaned = preg_replace('/[\s\-\(\)]+/', '', trim($raw));
        if ($cleaned === '' || $cleaned === null) {
            return null;
        }

        if (str_starts_with($cleaned, '+')) {
            return preg_match('/^\+[1-9]\d{7,14}$/', $cleaned) ? $cleaned : null;
        }

        // Standard 10-digit Indian mobile number
        if ($defaultCountryCode === '+91' && preg_match('/^[6-9]\d{9}$/', $cleaned)) {
            return '+91'.$cleaned;
        }

        // 11-15 digit number without '+' prefix
        if (preg_match('/^[1-9]\d{10,14}$/', $cleaned)) {
            return '+'.$cleaned;
        }

        return null;
    }

    public function maskPhone(?string $e164): ?string
    {
        if (! $e164) {
            return null;
        }

        $len = strlen($e164);
        if ($len <= 6) {
            return str_repeat('*', $len);
        }

        return substr($e164, 0, 3).str_repeat('*', $len - 7).substr($e164, -4);
    }
}
