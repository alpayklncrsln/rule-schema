<?php

namespace Alpayklncrsln\RuleSchema;

use Alpayklncrsln\RuleSchema\Interfaces\HasRuleSchema;
use Illuminate\Foundation\Http\FormRequest;

class RuleSchemaRequest extends FormRequest implements HasRuleSchema
{
    public function rules(): array
    {
        return $this->ruleSchema()->getRules();
    }

    public function messages(): array
    {
        return $this->ruleSchema()->getMessages();
    }

    public function ruleSchema(): RuleSchema
    {
        return RuleSchema::create();
    }

    protected function passedValidation(): void
    {
        $schema = $this->ruleSchema();
        $validated = $this->validator->validated();

        foreach ($schema->getBuilders() as $builder) {
            $sanitizers = $builder->getSanitizers();
            foreach ($sanitizers as $path => $callbacks) {
                $segments = explode('.', $path);
                BaseRuleBuilder::sanitizePath($validated, $segments, function ($val) use ($callbacks) {
                    foreach ($callbacks as $callback) {
                        $val = $callback($val);
                    }

                    return $val;
                });
            }
        }

        $this->merge($validated);
    }
}
