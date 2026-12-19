<?php

namespace Alpayklncrsln\RuleSchema\Rules;

/**
 * Turkish phone numbers: optional +90 / 0090 / 90 / 0 prefix, 10 digits starting with 2, 3, 4, 5 or 8.
 * Spaces, dashes and parentheses are allowed: "+90 (532) 123 45 67", "05321234567".
 */
class TurkishPhone extends TranslatedRule
{
    public function __construct(protected bool $mobileOnly = false, ?string $message = null)
    {
        parent::__construct($message);
    }

    protected function translationKey(): string
    {
        return $this->mobileOnly ? 'turkish_mobile_phone' : 'turkish_phone';
    }

    protected function passes(mixed $value): bool
    {
        if (! is_string($value) && ! is_int($value)) {
            return false;
        }

        $area = $this->mobileOnly ? '5\d{2}' : '[2-58]\d{2}';

        return (bool) preg_match(
            '/^(?:\+90|0090|90|0)?[\s-]*\(?('.$area.')\)?[\s-]*\d{3}[\s-]*\d{2}[\s-]*\d{2}$/',
            trim((string) $value)
        );
    }
}
