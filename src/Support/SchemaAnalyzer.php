<?php

namespace Alpayklncrsln\RuleSchema\Support;

use Alpayklncrsln\RuleSchema\BaseRuleBuilder;
use Alpayklncrsln\RuleSchema\Rules\Iban;
use Alpayklncrsln\RuleSchema\Rules\TurkishIdentityNumber;
use Alpayklncrsln\RuleSchema\Rules\TurkishLicensePlate;
use Alpayklncrsln\RuleSchema\Rules\TurkishPhone;
use Alpayklncrsln\RuleSchema\Rules\TurkishTaxNumber;
use Alpayklncrsln\RuleSchema\RuleSchema;
use BackedEnum;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Password;
use ReflectionProperty;
use Stringable;
use UnitEnum;

/**
 * Turns compiled Laravel rules into a tree of field descriptions.
 *
 * The JSON Schema / OpenAPI exporter, the TypeScript generator and the fake data generator
 * all read this tree, so they agree on what every rule means.
 *
 * Node shape:
 *   type        string|integer|number|boolean|array|object|file|null (unknown)
 *   format      email|uri|uuid|ulid|date|date-time|date-format (custom, see dateFormat)|ipv4|ipv6|ip|mac|hex-color|timezone|json|
 *               turkish-identity-number|turkish-tax-number|iban|turkish-phone|turkish-mobile-phone|turkish-license-plate
 *   required, nullable, prohibited (bool)
 *   min, max, size (int|float: length, value, item count or kilobytes depending on type)
 *   enum (list), pattern (PCRE string), dateFormat, decimals ([min, max]), digits ([min, max]),
 *   multipleOf, distinct, confirmed, accepted, declined, same, different, after, before, mimes, dimensions,
 *   startsWith, endsWith, lowercase, uppercase, alpha (alpha|alpha_num|alpha_dash), country, password (array)
 *   label, rules (the original rules as strings)
 *   properties (name => node), items (node)
 */
class SchemaAnalyzer
{
    /**
     * @return array<string, mixed> the root node (type object)
     */
    public function analyze(RuleSchema $schema): array
    {
        $root = ['type' => 'object', 'properties' => []];
        $labels = $schema->getAttributes();
        $meta = $schema->getMeta();

        foreach ($schema->getRules() as $path => $rules) {
            $segments = explode('.', (string) $path);
            $node = $this->describe((array) $rules, implode('.', array_slice($segments, 0, -1)));
            if (isset($labels[$path])) {
                $node['label'] = $labels[$path];
            }
            if (isset($meta[$path])) {
                $node += $this->describeMeta($meta[$path]);
            }

            $this->place($root, $segments, $node);
        }

        return $this->finalize($root);
    }

    /**
     * @param  array<int, mixed>  $rules
     * @return array<string, mixed>
     */
    public function describe(array $rules, string $parentPath = ''): array
    {
        $optionalKey = false;

        $node = ['type' => null, 'required' => false, 'nullable' => false, 'rules' => []];
        $hints = [];

        foreach ($rules as $rule) {
            if ($rule instanceof Enum) {
                $node['enum'] = $this->enumValues($rule);
                $node['rules'][] = 'enum';

                continue;
            }

            if ($rule instanceof Password) {
                $node['password'] = $this->passwordOptions($rule);
                $node['min'] = max($node['min'] ?? 0, $node['password']['min']);
                $hints[] = 'string';
                $node['rules'][] = 'password';

                continue;
            }

            if ($format = $this->ruleObjectFormat($rule)) {
                $node['format'] = $format;
                if ($rule instanceof Iban) {
                    $node['country'] = (fn () => $this->country)->call($rule);
                }
                $hints[] = 'string';
                $node['rules'][] = $format;

                continue;
            }

            if ($rule instanceof Stringable) {
                $rule = (string) $rule;
            }

            if (! is_string($rule)) {
                $node['rules'][] = is_object($rule) ? $rule::class : gettype($rule);

                continue;
            }

            $node['rules'][] = $rule;
            [$name, $parameters] = array_pad(explode(':', $rule, 2), 2, null);
            $list = $parameters === null ? [] : str_getcsv($parameters, ',', '"', '\\');

            match ($name) {
                'required', 'accepted', 'present' => $node['required'] = true,
                'nullable' => $node['nullable'] = true,
                'prohibited', 'missing' => $node['prohibited'] = true,
                default => null,
            };

            match ($name) {
                'string' => $hints[] = 'string',
                'integer' => $hints[] = 'integer',
                'numeric', 'decimal', 'multiple_of' => $hints[] = 'number',
                // digits only means "integer" without a string rule: a zip code with `string` stays a string
                'digits', 'digits_between', 'max_digits', 'min_digits' => $hints[] = 'digits',
                'boolean' => $hints[] = 'boolean',
                // distinct sits on the items (tags.*), so it says nothing about the field's own type
                'array', 'list', 'required_array_keys', 'contains', 'doesnt_contain', 'in_array_keys' => $hints[] = 'array',
                'file', 'image', 'mimes', 'mimetypes', 'dimensions', 'extensions' => $hints[] = 'file',
                'date', 'date_format', 'date_equals', 'after', 'after_or_equal', 'before', 'before_or_equal' => $hints[] = 'date',
                'email', 'url', 'active_url', 'uuid', 'ulid', 'ip', 'ipv4', 'ipv6', 'mac_address', 'json', 'hex_color',
                'timezone', 'alpha', 'alpha_num', 'alpha_dash', 'regex', 'not_regex', 'starts_with', 'ends_with',
                'lowercase', 'uppercase', 'current_password' => $hints[] = 'string',
                default => null,
            };

            switch ($name) {
                case 'min':
                case 'max':
                case 'size':
                    $node[$name] = $this->number($list[0] ?? null);
                    break;
                case 'between':
                    $node['min'] = $this->number($list[0] ?? null);
                    $node['max'] = $this->number($list[1] ?? null);
                    break;
                case 'gt':
                case 'gte':
                case 'lt':
                case 'lte':
                    if (is_numeric($list[0] ?? null)) {
                        $node[$name] = $this->number($list[0]);
                    }
                    break;
                case 'in':
                    $node['enum'] = $list;
                    break;
                case 'email':
                case 'uuid':
                case 'ulid':
                case 'ipv4':
                case 'ipv6':
                case 'ip':
                case 'json':
                case 'timezone':
                    $node['format'] = $name;
                    break;
                case 'url':
                case 'active_url':
                    $node['format'] = 'uri';
                    if ($list !== []) {
                        $node['protocols'] = $list;
                    }
                    break;
                case 'mac_address':
                    $node['format'] = 'mac';
                    break;
                case 'hex_color':
                    $node['format'] = 'hex-color';
                    break;
                case 'regex':
                    $node['pattern'] = $parameters;
                    break;
                case 'date_format':
                    $node['dateFormat'] = $parameters;
                    break;
                case 'decimal':
                    $node['decimals'] = [(int) $list[0], isset($list[1]) ? (int) $list[1] : (int) $list[0]];
                    break;
                case 'digits':
                    $node['digits'] = [(int) $list[0], (int) $list[0]];
                    break;
                case 'digits_between':
                    $node['digits'] = [(int) $list[0], (int) $list[1]];
                    break;
                case 'min_digits':
                    $node['digits'] = [(int) $list[0], max((int) $list[0], $node['digits'][1] ?? (int) $list[0])];
                    break;
                case 'max_digits':
                    $node['digits'] = [min($node['digits'][0] ?? 1, (int) $list[0]), (int) $list[0]];
                    break;
                case 'not_regex':
                    $node['notPattern'] = $parameters;
                    break;
                case 'prohibited_if':
                case 'prohibited_unless':
                case 'prohibited_if_accepted':
                case 'prohibited_if_declined':
                case 'missing_if':
                case 'missing_unless':
                case 'missing_with':
                case 'missing_with_all':
                    $node['conditionallyProhibited'] = true;
                    break;
                case 'multiple_of':
                    $node['multipleOf'] = $this->number($list[0] ?? null);
                    break;
                case 'distinct':
                    $node['distinct'] = true;
                    break;
                case 'confirmed':
                    // confirmed:repeat_password (Laravel 11+) names the confirmation field
                    $node['confirmed'] = $list[0] ?? true;
                    break;
                case 'accepted':
                case 'declined':
                case 'lowercase':
                case 'uppercase':
                    $node[$name] = true;
                    break;
                case 'same':
                case 'different':
                case 'date_equals':
                    $node[$name] = $parameters;
                    break;
                case 'after':
                case 'after_or_equal':
                    $node['after'] = $parameters;
                    break;
                case 'before':
                case 'before_or_equal':
                    $node['before'] = $parameters;
                    break;
                case 'mimes':
                    // with extensions() too, only extensions allowed by both rules work
                    $node['mimes'] = isset($node['mimes']) ? (array_values(array_intersect($node['mimes'], $list)) ?: $list) : $list;
                    break;
                case 'image':
                    $node['image'] = true;
                    break;
                case 'dimensions':
                    $node['dimensions'] = $this->dimensions($list);
                    break;
                case 'starts_with':
                    $node['startsWith'] = $list;
                    break;
                case 'ends_with':
                    $node['endsWith'] = $list;
                    break;
                case 'alpha':
                case 'alpha_num':
                case 'alpha_dash':
                    $node['alpha'] = $name;
                    break;
                case 'required_array_keys':
                    $node['requiredKeys'] = $list;
                    break;
                case 'contains':
                    $node['contains'] = $list;
                    break;
                case 'doesnt_contain':
                    $node['doesntContain'] = $list;
                    break;
                case 'in_array_keys':
                    $node['anyKeys'] = $list;
                    break;
                case 'extensions':
                    $node['mimes'] = array_values(array_intersect($node['mimes'] ?? $list, $list)) ?: $list;
                    break;
                case 'exclude':
                    $node['prohibited'] = true; // never in validated(): nothing to generate or document
                    break;
            }
        }

        $node['type'] = $this->type($hints, $node);

        foreach ($node['rules'] as $rule) {
            // exclude_without:<parent> gates the children of an optional object: inside that
            // object the field keeps its own requiredness. Any other exclude / sometimes rule
            // means the key may be missing.
            if ($rule === 'sometimes' || (str_starts_with($rule, 'exclude') && $rule !== 'exclude_without:'.$parentPath)) {
                $optionalKey = true;
            }
            if ($rule === 'list') {
                $node['list'] = true;
            }
        }
        if ($optionalKey) {
            $node['baseRequired'] = $node['required'];
            $node['required'] = false;
        }

        // exclude_if:other,a,b / exclude_unless:other,a,b → exported as a union / if-then-else
        foreach ($node['rules'] as $rule) {
            if (preg_match('/^exclude_(if|unless):([^,]+),(.+)$/', (string) $rule, $m)) {
                $segments = explode('.', $m[2]);
                $node['excludeWhen'][] = ['field' => end($segments), 'values' => explode(',', $m[3]), 'unless' => $m[1] === 'unless'];
            }
        }

        // `in:1,2,3` arrives as strings: give numeric fields numeric enum values.
        if (isset($node['enum']) && in_array($node['type'], ['integer', 'number'], true)
            && array_filter($node['enum'], 'is_numeric') === $node['enum']) {
            $node['enum'] = array_map(fn ($value) => $node['type'] === 'integer' && ctype_digit(ltrim((string) $value, '-')) ? (int) $value : (float) $value, $node['enum']);
        }

        return $node;
    }

    /**
     * @param  array<int, string>  $hints
     * @param  array<string, mixed>  $node
     */
    protected function type(array $hints, array $node): ?string
    {
        foreach (['file', 'array', 'boolean', 'integer', 'number', 'date', 'string', 'digits'] as $type) {
            if (in_array($type, $hints, true)) {
                return match ($type) {
                    'date' => 'string',
                    'digits' => 'integer',
                    default => $type,
                };
            }
        }

        if (isset($node['enum']) && $node['enum'] !== []) {
            return array_filter($node['enum'], 'is_int') === $node['enum'] ? 'integer' : 'string';
        }

        // accepted / declined alone: true, "yes", 1, "on" ... a checkbox
        return ! empty($node['accepted']) || ! empty($node['declined']) ? 'boolean' : null;
    }

    /**
     * @param  array<string, mixed>  $parent
     * @param  array<int, string>  $segments
     * @param  array<string, mixed>  $node
     */
    protected function place(array &$parent, array $segments, array $node): void
    {
        $segment = array_shift($segments);

        if ($segment === '*') {
            $parent['items'] ??= ['type' => null, 'required' => false, 'nullable' => false, 'rules' => []];
            $child = &$parent['items'];
        } else {
            $parent['properties'][$segment] ??= ['type' => null, 'required' => false, 'nullable' => false, 'rules' => []];
            $child = &$parent['properties'][$segment];
        }

        if ($segments === []) {
            $child = array_replace($child, array_diff_key($node, ['properties' => 1, 'items' => 1]));
        } else {
            $this->place($child, $segments, $node);
        }
    }

    /**
     * Containers become `object` when they have named keys and `array` when they have items.
     *
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    protected function finalize(array $node): array
    {
        if (! empty($node['properties'])) {
            $node['type'] = 'object';
            foreach ($node['properties'] as $name => $child) {
                $node['properties'][$name] = $this->finalize($child);
            }

            // An object that is not marked optional but has a required child is effectively
            // required (Laravel reports the child as missing). Gated children (exclude_without,
            // from nullable / sometimes / whenPresent objects) don't count.
            $optionalMarker = ! empty($node['nullable']) || in_array('sometimes', $node['rules'] ?? [], true);
            if (empty($node['required']) && ! $optionalMarker && isset($node['rules'])) {
                foreach ($node['properties'] as $child) {
                    $gated = array_filter($child['rules'] ?? [], fn ($rule) => is_string($rule) && str_starts_with($rule, 'exclude'));
                    if (! empty($child['required']) && $gated === []) {
                        $node['required'] = true;

                        break;
                    }
                }
            }
            foreach ($node['requiredKeys'] ?? [] as $key) {
                if (isset($node['properties'][$key])) {
                    $node['properties'][$key]['required'] = true;
                }
            }
        }

        if (isset($node['items'])) {
            $node['type'] = 'array';
            $node['items'] = $this->finalize($node['items']);
        }

        if (! empty($node['map'])) {
            $node['type'] = 'object';
            unset($node['anyArray']);
        }

        // Laravel's `array` also accepts an associative array (a JSON object): without each(),
        // children() or `list`, the value may be either.
        if (($node['type'] ?? null) === 'array' && ! isset($node['items']) && empty($node['list']) && empty($node['map'])) {
            $node['anyArray'] = true;
        }

        $isDate = in_array('date', $node['rules'] ?? [], true)
            || isset($node['dateFormat']) || isset($node['after']) || isset($node['before']) || isset($node['date_equals']);

        if ($isDate && in_array($node['type'] ?? null, ['string', null], true)) {
            $node['type'] = 'string';
            $node['format'] ??= match ($node['dateFormat'] ?? null) {
                null, 'Y-m-d' => 'date',
                'Y-m-d\\TH:i:sP', 'Y-m-d\\TH:i:s\\Z', 'c', DATE_ATOM => 'date-time',
                default => 'date-format', // a custom PHP date format: see dateFormat
            };
        }

        return $node;
    }

    /**
     * Fields of an object that are left out when a sibling has (exclude_if) or lacks
     * (exclude_unless) certain values, grouped by that condition. The values are typed like
     * the sibling: booleans for a boolean field, numbers for a numeric one.
     *
     * @param  array<string, mixed>  $object
     * @return array<int, array{field: string, values: array<int, mixed>, unless: bool, members: array<int, string>}>
     */
    public static function conditionalGroups(array $object): array
    {
        $groups = [];

        foreach ($object['properties'] ?? [] as $name => $child) {
            if (count($child['excludeWhen'] ?? []) !== 1) {
                continue;
            }

            $condition = $child['excludeWhen'][0];
            $other = $object['properties'][$condition['field']] ?? null;
            if ($other === null || $condition['field'] === $name) {
                continue;
            }

            $values = array_map(fn (string $value) => match ($other['type'] ?? null) {
                'boolean' => in_array(strtolower($value), ['true', '1'], true),
                'integer' => is_numeric($value) ? (int) $value : $value,
                'number' => is_numeric($value) ? (float) $value : $value,
                default => $value,
            }, $condition['values']);

            $key = $condition['field'].'|'.($condition['unless'] ? 'u' : 'i').'|'.json_encode($values);
            $groups[$key] ??= ['field' => $condition['field'], 'values' => array_values(array_unique($values, SORT_REGULAR)), 'unless' => $condition['unless'], 'members' => []];
            $groups[$key]['members'][] = (string) $name;
        }

        return array_values($groups);
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    protected function describeMeta(array $meta): array
    {
        $node = [];

        if (isset($meta['ts'])) {
            $node['tsHint'] = $meta['ts'];
        }
        if (isset($meta['jsonSchema'])) {
            $node['jsonSchemaHint'] = $meta['jsonSchema'];
        }
        if (! empty($meta['map'])) {
            $node['map'] = true;
        }
        if (isset($meta['keys'])) {
            $node['keys'] = $this->subtree($meta['keys']);
        }
        if (isset($meta['oneOf'])) {
            $node['oneOf'] = array_map(fn (BaseRuleBuilder $alternative) => $this->subtree($alternative), $meta['oneOf']);
        }

        return $node;
    }

    /**
     * The node of a standalone builder (a oneOf alternative, a key rule).
     *
     * @return array<string, mixed>
     */
    protected function subtree(BaseRuleBuilder $builder): array
    {
        return $this->analyze(RuleSchema::create($builder->withAttribute('value')))['properties']['value'] ?? ['type' => null];
    }

    protected function ruleObjectFormat(mixed $rule): ?string
    {
        return match (true) {
            $rule instanceof TurkishIdentityNumber => 'turkish-identity-number',
            $rule instanceof TurkishTaxNumber => 'turkish-tax-number',
            $rule instanceof Iban => 'iban',
            $rule instanceof TurkishPhone => (fn () => $this->mobileOnly)->call($rule) ? 'turkish-mobile-phone' : 'turkish-phone',
            $rule instanceof TurkishLicensePlate => 'turkish-license-plate',
            default => null,
        };
    }

    /**
     * @return array<int, int|string>
     */
    protected function enumValues(Enum $rule): array
    {
        $type = (new ReflectionProperty($rule, 'type'))->getValue($rule);
        $only = (new ReflectionProperty($rule, 'only'))->getValue($rule);
        $except = (new ReflectionProperty($rule, 'except'))->getValue($rule);

        if (! enum_exists($type)) {
            return [];
        }

        $cases = array_filter($type::cases(), fn (UnitEnum $case): bool => ($only === [] || in_array($case, $only, true)) && ! in_array($case, $except, true));

        return array_values(array_map(fn (UnitEnum $case): int|string => $case instanceof BackedEnum ? $case->value : $case->name, $cases));
    }

    /**
     * @return array{min: int, mixedCase: bool, letters: bool, numbers: bool, symbols: bool}
     */
    protected function passwordOptions(Password $rule): array
    {
        $read = fn (string $property): mixed => (new ReflectionProperty($rule, $property))->getValue($rule);

        return [
            'min' => (int) $read('min'),
            'mixedCase' => (bool) $read('mixedCase'),
            'letters' => (bool) $read('letters'),
            'numbers' => (bool) $read('numbers'),
            'symbols' => (bool) $read('symbols'),
        ];
    }

    /**
     * @param  array<int, string>  $list
     * @return array<string, string>
     */
    protected function dimensions(array $list): array
    {
        $dimensions = [];
        foreach ($list as $item) {
            [$key, $value] = array_pad(explode('=', $item, 2), 2, null);
            $dimensions[$key] = (string) $value;
        }

        return $dimensions;
    }

    protected function number(mixed $value): int|float|null
    {
        if (! is_numeric($value)) {
            return null;
        }

        return str_contains((string) $value, '.') ? (float) $value : (int) $value;
    }
}
