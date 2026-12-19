<?php

namespace Alpayklncrsln\RuleSchema\Rules;

/**
 * Turkish vehicle plates: province 01-81, then 1 letter + 4-5 digits, 2 letters + 3-4 digits
 * or 3 letters + 2-3 digits ("34 A 1234", "06 AB 123", "35 ABC 12"). Spaces are optional.
 */
class TurkishLicensePlate extends TranslatedRule
{
    protected function translationKey(): string
    {
        return 'turkish_license_plate';
    }

    protected function passes(mixed $value): bool
    {
        if (! is_string($value)) {
            return false;
        }

        return (bool) preg_match(
            '/^(0[1-9]|[1-7]\d|8[01])\s?(?:[A-Z]\s?\d{4,5}|[A-Z]{2}\s?\d{3,4}|[A-Z]{3}\s?\d{2,3})$/',
            strtoupper(trim($value))
        );
    }
}
