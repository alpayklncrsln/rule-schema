<?php

namespace Alpayklncrsln\RuleSchema;

class ArrayRuleBuilder extends BaseRuleBuilder
{
    use Concerns\ArrayRules;
    use Concerns\SizeRules;

    public ?BaseRuleBuilder $eachBuilder = null;

    public ?array $childBuilders = null;

    /** null: automatic (nullable / sometimes) */
    public ?bool $whenPresent = null;

    public function __construct(string $attribute = '')
    {
        parent::__construct($attribute);
        $this->array();
    }

    /**
     * A map: keys are data ({"dikkat": 40}), each() describes the values. Validates as `field.*`
     * like each(); exported as an object with additionalProperties / Record<string, T>.
     */
    public function asMap(bool $check = true): self
    {
        $this->meta['map'] = $check ?: null;

        return $this;
    }

    /**
     * Every key must pass these rules: ->keys(R::string()->regex('/^[a-z_]+$/')).
     * Exported as propertyNames.
     */
    public function keys(BaseRuleBuilder $keys, ?string $message = null): self
    {
        $this->meta['keys'] = $keys;
        $this->rule['valid_keys_rule'] = new Rules\ValidKeys($keys, $message);
        $this->compiledRules = null;

        return $this;
    }

    public function each(BaseRuleBuilder $builder): self
    {
        $this->eachBuilder = $builder;

        return $this;
    }

    public function children(array $builders): self
    {
        $this->childBuilders = $builders;
        $this->compiledRules = null;
        $this->compiledMessages = null;

        return $this;
    }

    /**
     * The children's rules apply only when this object is given: every child key is gated with
     * `exclude_without:<this path>`. Automatic for nullable() and sometimes() objects.
     */
    public function whenPresent(bool $check = true): self
    {
        $this->whenPresent = $check;
        $this->compiledRules = null;

        return $this;
    }

    /**
     * An object marked optional (nullable, sometimes or whenPresent): its children only count when
     * it is given. A parent that is merely not required keeps Laravel's behaviour, so its required
     * children still make it effectively required.
     */
    public function gatesChildren(): bool
    {
        return $this->attribute !== '' && ($this->whenPresent ?? (! empty($this->rule['nullable']) || ! empty($this->rule['sometimes'])));
    }

    protected function compileTree(): array
    {
        ['rules' => $rules, 'refs' => $refs] = parent::compileTree();

        if ($this->eachBuilder) {
            $prefix = $this->attribute !== '' ? $this->attribute.'.*' : '*';
            ['rules' => $subRules, 'refs' => $subRefs] = $this->eachBuilder->compileTree();

            foreach ($subRules as $subKey => $value) {
                $rules[$prefix.($subKey !== '' ? '.'.$subKey : '')] = $value;
            }

            foreach ($subRefs as $ref) {
                $ref['key'] = $prefix.($ref['key'] !== '' ? '.'.$ref['key'] : '');
                if ($ref['state'] === 'resolved') {
                    $rules = static::rewriteParameter($rules, $ref, $prefix.'.'.static::parameter($rules, $ref));
                }
                $refs[] = $ref;
            }
        }

        if ($this->childBuilders) {
            $prefix = $this->attribute !== '' ? $this->attribute.'.' : '';
            $siblings = array_map(fn (BaseRuleBuilder $child) => explode('.', $child->getAttribute())[0], $this->childBuilders);
            foreach ($this->childBuilders as $child) {
                ['rules' => $subRules, 'refs' => $subRefs] = $child->compileTree();

                foreach ($subRules as $subKey => $value) {
                    $rules[$prefix.$subKey] = $value;
                }

                foreach ($subRefs as $position => $ref) {
                    $ref['key'] = $prefix.$ref['key'];
                    $parameter = static::parameter($rules, $ref);

                    if ($ref['state'] === 'resolved') {
                        $rules = static::rewriteParameter($rules, $ref, $prefix.$parameter);
                    } elseif ($ref['state'] === 'pending' && $ref['ups'] > 0) {
                        $ref['ups']--;
                        $rules = static::rewriteParameter($rules, $ref, substr($parameter, 3));
                    } elseif ($ref['state'] === 'pending') {
                        if (str_starts_with($parameter, '/')) {
                            $ref['state'] = 'root';
                            $rules = static::rewriteParameter($rules, $ref, ltrim($parameter, '/'));
                        } elseif (in_array(explode('.', $parameter)[0], $siblings, true)) {
                            $ref['state'] = 'resolved';
                            $rules = static::rewriteParameter($rules, $ref, $prefix.$parameter);
                        } else {
                            $ref['state'] = 'root';
                        }
                    }

                    $refs[] = $ref;
                }
            }

            if ($this->gatesChildren()) {
                [$rules, $refs] = $this->gateChildren($rules, $refs, $prefix);
            }
        }

        return ['rules' => $rules, 'refs' => $refs];
    }

    /**
     * Prepends `exclude_without:<this path>` to every key below this object, unless a nearer
     * optional object already gated it.
     *
     * @param  array<string, array<int, mixed>>  $rules
     * @param  array<int, array<string, mixed>>  $refs
     * @return array{0: array<string, array<int, mixed>>, 1: array<int, array<string, mixed>>}
     */
    protected function gateChildren(array $rules, array $refs, string $prefix): array
    {
        $gated = array_column(array_filter($refs, fn (array $ref) => ! empty($ref['gate'])), 'key');

        foreach (array_keys($rules) as $key) {
            if (! str_starts_with($key, $prefix) || in_array($key, $gated, true)) {
                continue;
            }

            array_unshift($rules[$key], 'exclude_without:'.$this->attribute);

            foreach ($refs as $position => $ref) {
                if ($ref['key'] === $key) {
                    $refs[$position]['rule']++;
                }
            }

            $refs[] = ['key' => $key, 'rule' => 0, 'param' => 0, 'state' => 'resolved', 'ups' => 0, 'gate' => true];
        }

        return [$rules, $refs];
    }
}
