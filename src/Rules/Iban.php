<?php

namespace Alpayklncrsln\RuleSchema\Rules;

/**
 * IBAN (ISO 13616): country code, check digits, country-specific length, mod-97 checksum.
 * Spaces are allowed; letters are case-insensitive.
 */
class Iban extends TranslatedRule
{
    /** @var array<string, int> */
    public const LENGTHS = [
        'AD' => 24, 'AE' => 23, 'AL' => 28, 'AT' => 20, 'AZ' => 28, 'BA' => 20, 'BE' => 16, 'BG' => 22, 'BH' => 22,
        'BR' => 29, 'CH' => 21, 'CY' => 28, 'CZ' => 24, 'DE' => 22, 'DK' => 18, 'EE' => 20, 'ES' => 24, 'FI' => 18,
        'FR' => 27, 'GB' => 22, 'GE' => 22, 'GR' => 27, 'HR' => 21, 'HU' => 28, 'IE' => 22, 'IL' => 23, 'IS' => 26,
        'IT' => 27, 'JO' => 30, 'KW' => 30, 'KZ' => 20, 'LB' => 28, 'LI' => 21, 'LT' => 20, 'LU' => 20, 'LV' => 21,
        'MC' => 27, 'MD' => 24, 'ME' => 22, 'MK' => 19, 'MT' => 31, 'NL' => 18, 'NO' => 15, 'PK' => 24, 'PL' => 28,
        'PT' => 25, 'QA' => 29, 'RO' => 24, 'RS' => 22, 'SA' => 24, 'SE' => 24, 'SI' => 19, 'SK' => 24, 'SM' => 27,
        'TN' => 24, 'TR' => 26, 'UA' => 29, 'XK' => 20,
    ];

    public function __construct(protected ?string $country = null, ?string $message = null)
    {
        parent::__construct($message);
    }

    protected function translationKey(): string
    {
        return 'iban';
    }

    protected function passes(mixed $value): bool
    {
        if (! is_string($value)) {
            return false;
        }

        $iban = strtoupper(str_replace(' ', '', $value));

        if (! preg_match('/^([A-Z]{2})(\d{2})[A-Z0-9]{11,30}$/', $iban, $m)) {
            return false;
        }

        if ($this->country !== null && $m[1] !== strtoupper($this->country)) {
            return false;
        }

        if (isset(self::LENGTHS[$m[1]]) && strlen($iban) !== self::LENGTHS[$m[1]]) {
            return false;
        }

        return self::mod97(substr($iban, 4).substr($iban, 0, 4)) === 1;
    }

    protected static function mod97(string $value): int
    {
        $numeric = '';
        foreach (str_split($value) as $char) {
            $numeric .= ctype_alpha($char) ? (string) (ord($char) - 55) : $char;
        }

        $remainder = 0;
        foreach (str_split($numeric, 7) as $chunk) {
            $remainder = (int) ($remainder.$chunk) % 97;
        }

        return $remainder;
    }

    /** Builds a valid IBAN for a country from its BBAN; useful for tests and fake data. */
    public static function generate(string $country = 'TR', ?string $bban = null): string
    {
        $country = strtoupper($country);
        $bban ??= str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT).'0'
            .implode('', array_map(fn () => (string) random_int(0, 9), range(1, (self::LENGTHS[$country] ?? 26) - 10)));

        $check = 98 - self::mod97($bban.$country.'00');

        return $country.str_pad((string) $check, 2, '0', STR_PAD_LEFT).$bban;
    }
}
