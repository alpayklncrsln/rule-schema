<?php

namespace Alpayklncrsln\RuleSchema\Support;

use Alpayklncrsln\RuleSchema\BaseRuleBuilder;
use Alpayklncrsln\RuleSchema\R;
use Alpayklncrsln\RuleSchema\Rule;
use Throwable;

/**
 * Converts classic Laravel rules (`'required|string|max:255'`) into RuleSchema builder code.
 *
 * Every converted method is applied to a real builder and its compiled output is compared
 * with the original rule; anything that does not round-trip exactly is kept as `->rule('...')`,
 * so the generated code always validates the same way as the input.
 */
class RuleStringConverter
{
    /** @var array<string, string> rule name => method without arguments */
    protected const NO_ARGS = [
        'required' => 'required', 'nullable' => 'nullable', 'sometimes' => 'sometimes', 'bail' => 'bail',
        'accepted' => 'accepted', 'declined' => 'declined', 'boolean' => 'boolean', 'confirmed' => 'confirmed',
        'distinct' => 'distinct', 'present' => 'present', 'prohibited' => 'prohibited', 'missing' => 'missing',
        'string' => 'string', 'integer' => 'integer', 'numeric' => 'numeric', 'array' => 'array', 'date' => 'date',
        'file' => 'file', 'image' => 'image', 'email' => 'email', 'uuid' => 'uuid', 'ulid' => 'ulid', 'json' => 'json',
        'ip' => 'ip', 'ipv4' => 'ipv4', 'ipv6' => 'ipv6', 'mac_address' => 'macAddress', 'uppercase' => 'uppercase',
        'lowercase' => 'lowercase', 'hex_color' => 'hexColor', 'active_url' => 'activeUrl',
        'current_password' => 'currentPassword', 'alpha' => 'alpha', 'alpha_num' => 'alphaNumeric', 'alpha_dash' => 'alphaDash',
        'exclude' => 'exclude', 'filled' => 'filled',
    ];

    /** @var array<string, string> rule name => method taking the whole parameter string */
    protected const ONE_ARG = [
        'same' => 'same', 'different' => 'different', 'after' => 'after', 'before' => 'before',
        'date_equals' => 'dateEquals', 'date_format' => 'dateFormat', 'regex' => 'regex', 'not_regex' => 'notRegex',
        'timezone' => 'timezone', 'dimensions' => 'dimensions', 'multiple_of' => 'multipleOf',
        'gt' => 'gt', 'gte' => 'gte', 'lt' => 'lt', 'lte' => 'lte',
        'exclude_with' => 'excludeWith', 'exclude_without' => 'excludeWithout', 'in_array' => 'inArray',
    ];

    /** @var array<string, string> rule name => method taking one integer */
    protected const INT_ARG = [
        'max' => 'max', 'min' => 'min', 'size' => 'size', 'digits' => 'digits',
        'max_digits' => 'maxDigits', 'min_digits' => 'minDigits',
    ];

    /** @var array<string, string> rule name => method taking two integers */
    protected const TWO_INT_ARGS = ['between' => 'between', 'digits_between' => 'digitsBetween', 'decimal' => 'decimal'];

    /** @var array<string, string> rule name => method taking a list */
    protected const LIST_ARG = [
        'in' => 'in', 'not_in' => 'notIn', 'starts_with' => 'startsWith', 'ends_with' => 'endsWith',
        'doesnt_start_with' => 'doesntStartWith', 'doesnt_end_with' => 'doesntEndWith', 'contains' => 'contains',
        'required_with' => 'requiredWith', 'required_with_all' => 'requiredWithAll', 'required_without' => 'requiredWithout',
        'required_without_all' => 'requiredWithoutAll', 'prohibits' => 'prohibits', 'missing_with' => 'missingWith',
        'present_with' => 'presentWith', 'present_with_all' => 'presentWithAll', 'required_array_keys' => 'requiredArrayKeys',
        'url' => 'url', 'required_if_accepted' => 'requiredIfAccepted', 'required_if_declined' => 'requiredIfDeclined',
        'prohibited_if_accepted' => 'prohibitedIfAccepted', 'prohibited_if_declined' => 'prohibitedIfDeclined',
        'doesnt_contain' => 'doesntContain', 'in_array_keys' => 'inArrayKeys', 'extensions' => 'extensions',
    ];

    /** @var array<string, string> rule name => method taking a field and a list */
    protected const FIELD_LIST_ARGS = [
        'required_if' => 'requiredIf', 'required_unless' => 'requiredUnless', 'present_if' => 'presentIf',
        'present_unless' => 'presentUnless', 'prohibited_if' => 'prohibitedIf', 'prohibited_unless' => 'prohibitedUnless',
        'exclude_if' => 'excludeIf', 'exclude_unless' => 'excludeUnless',
    ];

    /** @var array<string, string> rule name => method taking a field and a value */
    protected const FIELD_VALUE_ARGS = [
        'accepted_if' => 'acceptedIf', 'declined_if' => 'declinedIf', 'missing_if' => 'missingIf', 'missing_unless' => 'missingUnless',
    ];

    /** @var array<string, string> type rule => typed builder factory */
    protected const TYPED = ['string' => 'string', 'numeric' => 'numeric', 'date' => 'date', 'file' => 'file', 'array' => 'array'];

    /**
     * @param  array<string, string|array<int, mixed>>  $rules
     * @param  array<string, string>  $labels  field => label, from a FormRequest's attributes()
     * @return array{code: string, fields: array<string, array{code: string, exact: bool, raw: array<int, string>}>}
     */
    public function convert(array $rules, array $labels = []): array
    {
        $fields = [];

        foreach ($rules as $field => $definition) {
            $fields[$field] = $this->convertField((string) $field, $definition);

            if (isset($labels[$field])) {
                $fields[$field]['code'] .= "\n    ->label(".var_export($labels[$field], true).')';
            }
        }

        $body = implode(",\n", array_map(
            fn (array $field): string => '    '.str_replace("\n", "\n    ", $field['code']),
            $fields
        ));

        return [
            'code' => "RuleSchema::create(\n{$body}\n);",
            'fields' => $fields,
        ];
    }

    /**
     * @param  string|array<int, mixed>  $definition
     * @return array{code: string, exact: bool, raw: array<int, string>}
     */
    public function convertField(string $field, string|array $definition): array
    {
        $tokens = is_string($definition) ? explode('|', $definition) : $definition;
        $tokens = array_values(array_filter(array_map(
            fn (mixed $token): mixed => is_string($token) ? trim($token) : $token,
            $tokens
        ), fn (mixed $token): bool => $token !== '' && $token !== null));

        $strings = array_values(array_filter($tokens, 'is_string'));
        $typed = $this->typedFactory($strings);

        $result = $typed !== null ? $this->build($field, $strings, $typed) : null;

        if ($result === null || ! $result['exact']) {
            $result = $this->build($field, $strings, null);
        }

        $skipped = count($tokens) - count($strings);
        if ($skipped > 0) {
            $result['code'] = "// {$skipped} rule object(s) could not be converted: add them with ->rule(...)\n".$result['code'];
            $result['exact'] = false;
        }

        return $result;
    }

    /**
     * @param  array<int, string>  $tokens
     * @return array{code: string, exact: bool, raw: array<int, string>}
     */
    protected function build(string $field, array $tokens, ?string $typed): array
    {
        $builder = $typed !== null ? R::$typed($field) : Rule::make($field);
        $code = $typed !== null ? "R::{$typed}('{$field}')" : "Rule::make('{$field}')";
        $raw = [];
        $expected = $this->compiled($builder, $field);

        foreach ($tokens as $token) {
            if ($typed !== null && $token === $typed) {
                continue; // added by the typed builder itself
            }

            $expected[] = $token;
            $call = $this->methodCall($token);

            if ($call !== null) {
                [$method, $arguments] = $call;
                $candidate = clone $builder;

                try {
                    $candidate->{$method}(...$arguments);

                    if ($this->sameRules($this->compiled($candidate, $field), $expected)) {
                        $builder = $candidate;
                        $code .= "\n    ->{$method}(".$this->exportArguments($arguments).')';

                        continue;
                    }
                } catch (Throwable) {
                    // fall back to the raw rule below
                }
            }

            $builder->rule($token);
            $raw[] = $token;
            $code .= "\n    ->rule(".var_export($token, true).')';
        }

        $original = $typed !== null ? array_merge([$typed], array_values(array_diff($tokens, [$typed]))) : $tokens;

        return [
            'code' => $code,
            'exact' => $this->sameRules($this->compiled($builder, $field), $original),
            'raw' => $raw,
        ];
    }

    /**
     * @return array{0: string, 1: array<int|string, mixed>}|null
     */
    protected function methodCall(string $token): ?array
    {
        [$name, $parameters] = array_pad(explode(':', $token, 2), 2, null);

        if ($parameters === null) {
            return isset(self::NO_ARGS[$name]) ? [self::NO_ARGS[$name], []] : null;
        }

        if (isset(self::ONE_ARG[$name])) {
            return [self::ONE_ARG[$name], [$parameters]];
        }

        $list = str_getcsv($parameters, ',', '"', '\\');

        $emailFlags = ['rfc' => 'rfcCheck', 'strict' => 'strictCheck', 'dns' => 'dnsCheck', 'spoof' => 'spoofCheck'];

        return match (true) {
            $token === 'distinct:ignore_case' => ['distinctIgnoreCase', []],
            $name === 'email' && array_diff($list, array_keys($emailFlags)) === [] => ['email', array_fill_keys(
                array_map(fn (string $flag): string => $emailFlags[$flag], $list),
                true
            )],
            in_array($name, ['alpha', 'alpha_num', 'alpha_dash'], true) => [self::NO_ARGS[$name], [$parameters]],
            isset(self::INT_ARG[$name]) && ctype_digit($parameters) => [self::INT_ARG[$name], [(int) $parameters]],
            isset(self::TWO_INT_ARGS[$name]) && count($list) <= 2 && array_filter($list, 'ctype_digit') === $list => [self::TWO_INT_ARGS[$name], array_map('intval', $list)],
            isset(self::LIST_ARG[$name]) => [self::LIST_ARG[$name], [$list]],
            isset(self::FIELD_LIST_ARGS[$name]) && count($list) > 1 => [self::FIELD_LIST_ARGS[$name], [array_shift($list), $list]],
            isset(self::FIELD_VALUE_ARGS[$name]) && count($list) === 2 => [self::FIELD_VALUE_ARGS[$name], $list],
            in_array($name, ['mimes', 'mimetypes'], true) => [$name, [null, ...$list]],
            $name === 'exists' && count($list) <= 2 => ['exists', $list],
            $name === 'unique' && count($list) <= 3 => ['unique', $list],
            default => null,
        };
    }

    /**
     * @param  array<int, string>  $tokens
     */
    protected function typedFactory(array $tokens): ?string
    {
        foreach (self::TYPED as $rule => $factory) {
            if (in_array($rule, $tokens, true)) {
                return $factory;
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    protected function compiled(BaseRuleBuilder $builder, string $field): array
    {
        return array_map(
            fn (mixed $rule): string => is_string($rule) ? $rule : serialize($rule),
            $builder->getRule()[$field] ?? []
        );
    }

    /**
     * Laravel applies rules independently of their order, except for `bail`.
     *
     * @param  array<int, string>  $actual
     * @param  array<int, string>  $expected
     */
    protected function sameRules(array $actual, array $expected): bool
    {
        sort($actual);
        sort($expected);

        return $actual === $expected;
    }

    /**
     * @param  array<int|string, mixed>  $arguments
     */
    protected function exportArguments(array $arguments): string
    {
        $exported = [];

        foreach ($arguments as $key => $argument) {
            $value = match (true) {
                is_array($argument) => '['.implode(', ', array_map(fn (mixed $item): string => var_export($item, true), $argument)).']',
                $argument === null => 'null',
                default => var_export($argument, true),
            };

            $exported[] = is_string($key) ? "{$key}: {$value}" : $value;
        }

        return implode(', ', $exported);
    }
}
