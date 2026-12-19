<?php

namespace Alpayklncrsln\RuleSchema;

use Alpayklncrsln\RuleSchema\Interfaces\HasRuleSchema;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\ValidatedInput;

class RuleSchemaRequest extends FormRequest implements HasRuleSchema
{
    /** Validated data after the schema's sanitizers ran (null until validation passed). */
    protected ?array $sanitizedData = null;

    public function rules(): array
    {
        return $this->ruleSchema()->getRules();
    }

    public function messages(): array
    {
        return $this->ruleSchema()->getMessages();
    }

    /**
     * Field labels from the schema's label() calls. No return type on purpose: Laravel's
     * FormRequest::attributes() has none, and subclasses that override it untyped must keep working.
     *
     * @return array<string, string>
     */
    public function attributes()
    {
        return $this->ruleSchema()->getAttributes();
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

        $this->sanitizedData = $validated;
        $this->merge($validated);
    }

    /**
     * Validated data with sanitizers / casts applied.
     */
    public function validated($key = null, $default = null)
    {
        if ($this->sanitizedData === null) {
            return parent::validated($key, $default);
        }

        return data_get($this->sanitizedData, $key, $default);
    }

    public function safe(?array $keys = null)
    {
        if ($this->sanitizedData === null) {
            return parent::safe($keys);
        }

        $input = new ValidatedInput($this->sanitizedData);

        return is_array($keys) ? $input->only($keys) : $input;
    }
}
