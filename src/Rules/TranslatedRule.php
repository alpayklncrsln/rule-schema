<?php

namespace Alpayklncrsln\RuleSchema\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Base for the package's rule objects: fails with a custom message when one was given,
 * otherwise with the translated `rule-schema::validation.<key>` message.
 */
abstract class TranslatedRule implements ValidationRule
{
    public function __construct(protected ?string $message = null) {}

    abstract protected function translationKey(): string;

    abstract protected function passes(mixed $value): bool;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->passes($value)) {
            return;
        }

        if ($this->message !== null) {
            $fail($this->message);

            return;
        }

        $fail('rule-schema::validation.'.$this->translationKey())->translate();
    }

    protected static function digitsOnly(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        return (string) $value;
    }
}
