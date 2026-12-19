<?php

namespace Alpayklncrsln\RuleSchema\Rules;

use Alpayklncrsln\RuleSchema\BaseRuleBuilder;
use Alpayklncrsln\RuleSchema\Support\NestedValidator;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A whole builder tree as one rule object: for places that take a single field's rules, such as a
 * Filament KeyValue, TagsInput, Repeater or JSON textarea. A rule object, not a closure, because
 * Filament resolves closures in rules() through its own injection.
 */
class SchemaRule implements ValidationRule
{
    /**
     * @param  Closure(mixed): mixed|null  $decode  turns the raw value into the array to validate, e.g. json_decode
     */
    public function __construct(public readonly BaseRuleBuilder $builder, protected ?Closure $decode = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = $this->decode !== null ? ($this->decode)($value) : $value;
        $validator = NestedValidator::make($this->builder, $attribute, $value);

        foreach ($validator->errors()->all() as $message) {
            $fail($message);
        }
    }
}
