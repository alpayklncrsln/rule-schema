<?php

namespace Alpayklncrsln\RuleSchema;

class NumericRuleBuilder extends BaseRuleBuilder
{
    use Concerns\NumericRules;
    use Concerns\SizeRules;

    public function __construct(string $attribute = '')
    {
        parent::__construct($attribute);
        $this->numeric();
    }

    public function castToInt(): self
    {
        return $this->sanitize(fn ($val) => is_numeric($val) ? (int) $val : $val);
    }

    public function castToFloat(): self
    {
        return $this->sanitize(fn ($val) => is_numeric($val) ? (float) $val : $val);
    }
}
