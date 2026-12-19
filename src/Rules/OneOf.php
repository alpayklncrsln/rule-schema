<?php

namespace Alpayklncrsln\RuleSchema\Rules;

use Alpayklncrsln\RuleSchema\BaseRuleBuilder;
use Alpayklncrsln\RuleSchema\Support\NestedValidator;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Passes when the value passes at least one of the builders, e.g. a plain string or a
 * {tr, en} map.
 */
class OneOf implements ValidationRule
{
    /**
     * @param  array<int, BaseRuleBuilder>  $alternatives
     */
    public function __construct(public readonly array $alternatives, protected ?string $message = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        foreach ($this->alternatives as $alternative) {
            if (NestedValidator::make($alternative, $attribute, $value)->passes()) {
                return;
            }
        }

        $this->message !== null ? $fail($this->message) : $fail('rule-schema::validation.one_of')->translate();
    }
}
