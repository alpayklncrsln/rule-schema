<?php

namespace Alpayklncrsln\RuleSchema\Rules;

use Alpayklncrsln\RuleSchema\BaseRuleBuilder;
use Alpayklncrsln\RuleSchema\Support\NestedValidator;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Every key of the array must pass the builder's rules, e.g. snake_case stat names in a map.
 */
class ValidKeys implements ValidationRule
{
    public function __construct(public readonly BaseRuleBuilder $keys, protected ?string $message = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }

        foreach (array_keys($value) as $key) {
            if (NestedValidator::make($this->keys, 'key', (string) $key)->fails()) {
                $this->message !== null
                    ? $fail($this->message)
                    : $fail('rule-schema::validation.keys')->translate(['key' => (string) $key]);

                return;
            }
        }
    }
}
