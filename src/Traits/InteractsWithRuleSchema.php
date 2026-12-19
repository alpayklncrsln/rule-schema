<?php

namespace Alpayklncrsln\RuleSchema\Traits;

use Alpayklncrsln\RuleSchema\RuleSchema;
use Exception;

trait InteractsWithRuleSchema
{
    protected function getRuleSchema(): RuleSchema
    {
        if (method_exists($this, 'ruleSchema')) {
            return $this->ruleSchema();
        }

        throw new Exception('Please define the ruleSchema() method returning a RuleSchema instance on your component.');
    }

    public function rules(): array
    {
        return $this->getRuleSchema()->getRules();
    }

    public function messages(): array
    {
        return $this->getRuleSchema()->getMessages();
    }

    /**
     * Livewire reads field labels from validationAttributes(). A $validationAttributes property
     * on the component is still honoured and wins over the schema's labels.
     */
    public function validationAttributes(): array
    {
        $own = property_exists($this, 'validationAttributes') && is_array($this->validationAttributes) ? $this->validationAttributes : [];

        return array_merge($this->getRuleSchema()->getAttributes(), $own);
    }
}
