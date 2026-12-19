<?php

namespace Alpayklncrsln\RuleSchema;

use Illuminate\Support\Carbon;

class DateRuleBuilder extends BaseRuleBuilder
{
    use Concerns\DateRules;

    public function __construct(string $attribute = '')
    {
        parent::__construct($attribute);
        $this->date();
    }

    public function castToCarbon(): self
    {
        return $this->sanitize(fn ($val) => ! is_null($val) ? Carbon::parse($val) : $val);
    }
}
