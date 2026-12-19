<?php

namespace Alpayklncrsln\RuleSchema\Rules;

/**
 * Vergi Kimlik No (VKN): 10 digits with a checksum digit.
 */
class TurkishTaxNumber extends TranslatedRule
{
    protected function translationKey(): string
    {
        return 'turkish_tax_number';
    }

    protected function passes(mixed $value): bool
    {
        $value = self::digitsOnly($value);

        if ($value === null || ! preg_match('/^\d{10}$/', $value)) {
            return false;
        }

        return self::checkDigit(substr($value, 0, 9)) === (int) $value[9];
    }

    public static function checkDigit(string $firstNine): int
    {
        $sum = 0;

        foreach (str_split($firstNine) as $i => $digit) {
            $v1 = ((int) $digit + 9 - $i) % 10;
            $v2 = ($v1 * (2 ** (9 - $i))) % 9;

            if ($v1 !== 0 && $v2 === 0) {
                $v2 = 9;
            }

            $sum += $v2;
        }

        return (10 - $sum % 10) % 10;
    }

    public static function generate(?string $firstNine = null): string
    {
        $firstNine ??= str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT);

        return $firstNine.self::checkDigit($firstNine);
    }
}
