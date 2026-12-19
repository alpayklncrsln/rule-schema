<?php

namespace Alpayklncrsln\RuleSchema;

class ArrayRuleBuilder extends BaseRuleBuilder
{
    use Concerns\ArrayRules;
    use Concerns\SizeRules;

    public ?BaseRuleBuilder $eachBuilder = null;

    public ?array $childBuilders = null;

    public function __construct(string $attribute = '')
    {
        parent::__construct($attribute);
        $this->array();
    }

    public function each(BaseRuleBuilder $builder): self
    {
        $this->eachBuilder = $builder;

        return $this;
    }

    public function children(array $builders): self
    {
        $this->childBuilders = $builders;

        return $this;
    }
}
