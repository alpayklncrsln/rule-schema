<?php

namespace Alpayklncrsln\RuleSchema\Support;

use Alpayklncrsln\RuleSchema\BaseRuleBuilder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as LaravelValidator;

/**
 * Validates one value against a whole builder tree (children, each, messages, labels) under the
 * attribute it is found at. Used by oneOf(), keys() and asRule().
 */
class NestedValidator
{
    public static function make(BaseRuleBuilder $builder, string $attribute, mixed $value): LaravelValidator
    {
        $builder = $builder->withAttribute($attribute);
        $data = [];
        data_set($data, $attribute, $value);

        return Validator::make($data, $builder->getRule(), $builder->getMessage(), $builder->getAttributes());
    }
}
