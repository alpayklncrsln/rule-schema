<?php

namespace Alpayklncrsln\RuleSchema;

use Alpayklncrsln\RuleSchema\Default\DefaultRuleSchema;
use Alpayklncrsln\RuleSchema\Interfaces\RuleSchemaInterface;
use Alpayklncrsln\RuleSchema\Table\TableBuilder;
use Alpayklncrsln\RuleSchema\Traits\WithCacheTrait;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Validator;

class RuleSchema implements RuleSchemaInterface
{
    use WithCacheTrait;

    protected array $rules = [];

    protected array $messages = [];

    /** @var array<string, string> field path => label shown in validation messages */
    protected array $attributes = [];

    /** @var array<string, array<string, mixed>> export information by field path */
    protected array $meta = [];

    protected bool $isBail = false;

    protected array $builders = [];

    public function __construct(BaseRuleBuilder|RuleSchema|array ...$rules)
    {
        if (count($rules) > 0) {
            $this->merge(...$rules);
        }
    }

    public static function create(BaseRuleBuilder|RuleSchema|array ...$rules): self
    {
        return new RuleSchema(...$rules);
    }

    public function merge(BaseRuleBuilder|RuleSchema|array ...$rules): self
    {
        if (! $this->existsCacheData()) {
            if ($rules !== []) {
                $rules = Arr::flatten($rules);
                foreach ($rules as $rule) {
                    if ($rule instanceof BaseRuleBuilder) {
                        $this->builders[] = $rule;
                        $this->rules = array_merge($this->rules, $rule->getRule());
                        $this->messages = array_merge($this->messages, $rule->getMessage());
                        $this->attributes = array_merge($this->attributes, $rule->getAttributes());
                        $this->meta = array_merge($this->meta, $rule->getMeta());
                    } elseif ($rule instanceof RuleSchema) {
                        $this->builders = array_merge($this->builders, $rule->getBuilders());
                        $this->rules = array_merge($this->rules, $rule->getRules());
                        $this->messages = array_merge($this->messages, $rule->getMessages());
                        $this->attributes = array_merge($this->attributes, $rule->getAttributes());
                        $this->meta = array_merge($this->meta, $rule->getMeta());
                    } else {
                        throw new Exception('Invalid rule type. Must be an instance of '.BaseRuleBuilder::class.' or '.RuleSchema::class.' of them.');
                    }

                }
            }

        }

        return $this;
    }

    public function getBuilders(): array
    {
        return $this->builders;
    }

    public function getRules(): array
    {
        if ($this->isCaching()) {
            if ($this->existsCacheData()) {
                return $this->getCache()->rules;
            } else {
                $this->setCacheData();
            }
        }
        if ($this->isBail) {
            foreach ($this->rules as $key => $rule) {
                $this->rules[$key][] = 'bail';
            }
        }

        return $this->rules;
    }

    public function getMessages(): array
    {
        return $this->messages;
    }

    /**
     * Export information (type hints, oneOf, maps, key rules) by field path.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getMeta(): array
    {
        return $this->meta;
    }

    /**
     * Field labels for validation messages, as Laravel's `attributes()` expects them.
     *
     * @return array<string, string>
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    /**
     * Export as a JSON Schema (draft 2020-12) document.
     *
     * @return array<string, mixed>
     */
    public function toJsonSchema(?string $title = null, bool $withLaravelRules = false): array
    {
        return (new Support\JsonSchemaExporter(withLaravelRules: $withLaravelRules))->jsonSchema($this, $title);
    }

    /**
     * Export as an OpenAPI 3.1 schema object, e.g. for a request body.
     *
     * @return array<string, mixed>
     */
    public function toOpenApiSchema(?string $title = null, bool $withLaravelRules = false): array
    {
        return (new Support\JsonSchemaExporter(withLaravelRules: $withLaravelRules))->openApiSchema($this, $title);
    }

    /**
     * A TypeScript interface describing the data this schema accepts.
     */
    public function toTypeScript(string $name = 'FormData'): string
    {
        return (new Support\TypeScriptGenerator)->interface($name, $this);
    }

    /**
     * Data that passes this schema, for tests, seeders and API examples.
     * Values checked against the database (exists, unique) cannot be guaranteed: override them.
     *
     * @param  array<string, mixed>  $overrides  dot-notation paths => values
     * @return array<string, mixed>
     */
    public function fake(array $overrides = []): array
    {
        return (new Support\FakeDataGenerator)->generate($this, $overrides);
    }

    /**
     * Set or override labels for several fields at once.
     *
     * @param  array<string, string>  $labels  field path => label
     */
    public function labels(array $labels): self
    {
        $this->attributes = array_merge($this->attributes, $labels);

        return $this;
    }

    public function when(bool $condition, BaseRuleBuilder|RuleSchema|array ...$rules): self
    {
        if ($condition && ! $this->existsCacheData()) {
            $this->merge($rules);
        }

        return $this;
    }

    public function expect(array $attributes): self
    {
        if (! $this->existsCacheData()) {
            $rules = $this->rules;
            foreach ($attributes as $attribute) {
                unset($rules[$attribute]);
            }
            $this->rules = $rules;
        }

        return $this;
    }

    public function existsMerge($attribute, BaseRuleBuilder|RuleSchema|array ...$rules): self
    {
        if (! $this->existsCacheData()) {
            $this->when(isset($this->rules[$attribute]), $rules);
        }

        return $this;
    }

    public function auth(BaseRuleBuilder|RuleSchema|array ...$rules): self
    {
        if (! $this->existsCacheData()) {
            $this->when(Auth::check(), $rules);
        }

        return $this;
    }

    public function notAuth(BaseRuleBuilder|RuleSchema|array ...$rules): self
    {
        if (! $this->existsCacheData()) {
            $this->when(! Auth::check(), ...$rules);
        }

        return $this;
    }

    public static function model(string|Model $table): RuleSchema
    {
        return TableBuilder::create($table)->getTableRuleSchema();

    }

    public function bailed(): self
    {
        if (! $this->existsCacheData()) {
            $this->isBail = true;
        }

        return $this;
    }

    public function arraySchema(string $attribute, array $rules, bool $isMultiple = true, array $methods = ['POST', 'PUT', 'PATCH', 'DELETE', 'GET']): self
    {
        if (! $this->existsCacheData() && in_array(Request::method(), $methods)) {
            foreach ($rules as $rule) {
                if ($rule instanceof BaseRuleBuilder) {
                    $prefixedRule = clone $rule;
                    $prefixedRule->attribute = $attribute.($isMultiple ? '.*' : '').($rule->getAttribute() !== '' ? '.'.$rule->getAttribute() : '');
                    $this->builders[] = $prefixedRule;

                    $this->rules[$attribute.($isMultiple ? '.*' : '').'.'.$rule->getAttribute()] = $rule->getRule()[$rule->getAttribute()];
                    if ($rule->getMessage() !== []) {
                        foreach ($rule->getMessage() as $key => $message) {
                            $this->messages[$attribute.($isMultiple ? '.*' : '').'.'.$key] = $message;
                        }
                    }
                    foreach ($rule->getAttributes() as $key => $label) {
                        $this->attributes[$attribute.($isMultiple ? '.*' : '').'.'.$key] = $label;
                    }
                    foreach ($rule->getMeta() as $key => $value) {
                        $this->meta[$attribute.($isMultiple ? '.*' : '').'.'.$key] = $value;
                    }
                } elseif ($rule instanceof RuleSchema) {
                    foreach ($rule->getBuilders() as $subBuilder) {
                        $prefixedRule = clone $subBuilder;
                        $prefixedRule->attribute = $attribute.($isMultiple ? '.*' : '').($subBuilder->getAttribute() !== '' ? '.'.$subBuilder->getAttribute() : '');
                        $this->builders[] = $prefixedRule;
                    }

                    foreach ($rule->getRules() as $key => $value) {
                        $this->rules[$attribute.($isMultiple ? '.*' : '').'.'.$key] = $value;
                    }
                    if ($rule->getMessages() !== []) {
                        foreach ($rule->getMessages() as $key => $message) {
                            $this->messages[$attribute.($isMultiple ? '.*' : '').'.'.$key] = $message;
                        }
                    }
                    foreach ($rule->getAttributes() as $key => $label) {
                        $this->attributes[$attribute.($isMultiple ? '.*' : '').'.'.$key] = $label;
                    }
                    foreach ($rule->getMeta() as $key => $value) {
                        $this->meta[$attribute.($isMultiple ? '.*' : '').'.'.$key] = $value;
                    }
                } else {
                    throw new Exception('Invalid rule type. Must be an instance of '.BaseRuleBuilder::class.' of them.');
                }

            }
        }

        return $this;
    }

    public function add(BaseRuleBuilder $rule): self
    {
        if (! $this->existsCacheData()) {
            $this->builders[] = $rule;
            $this->rules[$rule->getAttribute()] = $rule->getRule()[$rule->getAttribute()];
            $this->messages = array_merge($this->messages, $rule->getMessage());
            $this->attributes = array_merge($this->attributes, $rule->getAttributes());
            $this->meta = array_merge($this->meta, $rule->getMeta());
        }

        return $this;
    }

    public function ruleClass(string $attribute, mixed $rule): self
    {
        if (! $this->existsCacheData()) {
            if (! isset($this->rules[$attribute])) {
                $this->rules[$attribute] = [];
            }
            $this->rules[$attribute][] = $rule;
        }

        return $this;
    }

    public function postSchema(BaseRuleBuilder|RuleSchema|array ...$rules): self
    {
        $this->when(Request::isMethod('POST'), ...$rules);

        return $this;
    }

    public function putSchema(BaseRuleBuilder|RuleSchema|array ...$rules): self
    {
        $this->when(Request::isMethod('PUT'), $rules);

        return $this;
    }

    public function patchSchema(BaseRuleBuilder|RuleSchema|array ...$rules): self
    {
        $this->when(Request::isMethod('PATCH'), ...$rules);

        return $this;
    }

    public function matchSchema(array $methods = ['put', 'patch'], BaseRuleBuilder|RuleSchema|array ...$rules): self
    {
        $this->when(in_array(Request::method(), array_map('strtoupper', $methods), true), ...$rules);

        return $this;
    }

    public function deleteSchema(BaseRuleBuilder|RuleSchema|array ...$rules): self
    {
        $this->when(Request::isMethod('DELETE'), ...$rules);

        return $this;
    }

    public function validate(?array $data = null): array
    {
        if (is_null($data)) {
            $validated = Request::validate($this->getRules(), $this->getMessages(), $this->getAttributes());
        } else {
            $validated = Validator::make($data, $this->getRules(), $this->getMessages(), $this->getAttributes())->validate();
        }

        foreach ($this->builders as $builder) {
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

        return $validated;
    }

    public static function login(bool $remember = true, bool $emailExists = true): self
    {
        return DefaultRuleSchema::login($remember, $emailExists);
    }

    public static function register(bool $passwordConfirmation = true): self
    {
        return DefaultRuleSchema::register($passwordConfirmation);
    }

    public static function resetPassword(): self
    {
        return DefaultRuleSchema::resetPassword();
    }

    public static function updatePassword(): self
    {
        return DefaultRuleSchema::updatePassword();
    }

    public static function contact(): self
    {
        return DefaultRuleSchema::contact();
    }

    public static function feedback(): self
    {
        return DefaultRuleSchema::feedback();
    }
}
