<?php

namespace Alpayklncrsln\RuleSchema\Rules;

/**
 * T.C. Kimlik No: 11 digits, first digit not 0, two checksum digits.
 */
class TurkishIdentityNumber extends TranslatedRule
{
    protected function translationKey(): string
    {
        return 'turkish_identity_number';
    }

    protected function passes(mixed $value): bool
    {
        $value = self::digitsOnly($value);

        if ($value === null || ! preg_match('/^[1-9]\d{10}$/', $value)) {
            return false;
        }

        $d = array_map('intval', str_split($value));
        $odd = $d[0] + $d[2] + $d[4] + $d[6] + $d[8];
        $even = $d[1] + $d[3] + $d[5] + $d[7];

        return (($odd * 7 - $even) % 10 + 10) % 10 === $d[9]
            && array_sum(array_slice($d, 0, 10)) % 10 === $d[10];
    }

    /** Builds a valid number from 9 leading digits (first digit 1-9); useful for tests and fake data. */
    public static function generate(?string $firstNine = null): string
    {
        $firstNine ??= (string) random_int(1, 9).str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $d = array_map('intval', str_split($firstNine));
        $tenth = ((($d[0] + $d[2] + $d[4] + $d[6] + $d[8]) * 7 - ($d[1] + $d[3] + $d[5] + $d[7])) % 10 + 10) % 10;
        $eleventh = (array_sum($d) + $tenth) % 10;

        return $firstNine.$tenth.$eleventh;
    }
}
