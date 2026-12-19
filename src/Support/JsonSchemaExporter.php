<?php

namespace Alpayklncrsln\RuleSchema\Support;

use Alpayklncrsln\RuleSchema\RuleSchema;

/**
 * Exports a RuleSchema as JSON Schema (draft 2020-12) or as an OpenAPI 3.1 schema object.
 *
 * Rules without a JSON Schema equivalent (exists, unique, confirmed, required_if, ...) are kept
 * in `x-laravel-rules` when `$withLaravelRules` is true, so nothing is silently lost.
 */
class JsonSchemaExporter
{
    public function __construct(
        protected SchemaAnalyzer $analyzer = new SchemaAnalyzer,
        protected bool $withLaravelRules = false,
    ) {}

    public function withLaravelRules(bool $enabled = true): static
    {
        $this->withLaravelRules = $enabled;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSchema(RuleSchema $schema, ?string $title = null): array
    {
        return array_filter([
            '$schema' => 'https://json-schema.org/draft/2020-12/schema',
            'title' => $title,
        ]) + $this->convert($this->analyzer->analyze($schema));
    }

    /**
     * An OpenAPI 3.1 schema object (OpenAPI 3.1 schemas are JSON Schema 2020-12).
     *
     * @return array<string, mixed>
     */
    public function openApiSchema(RuleSchema $schema, ?string $title = null): array
    {
        return array_filter(['title' => $title]) + $this->convert($this->analyzer->analyze($schema));
    }

    /**
     * A complete OpenAPI 3.1 document with one component schema per entry.
     *
     * @param  array<string, RuleSchema>  $schemas  component name => schema
     * @return array<string, mixed>
     */
    public function openApiDocument(array $schemas, string $title = 'Validation schemas', string $version = '1.0.0'): array
    {
        $components = [];
        foreach ($schemas as $name => $schema) {
            $components[$name] = $this->openApiSchema($schema);
        }

        return [
            'openapi' => '3.1.0',
            'info' => ['title' => $title, 'version' => $version],
            'paths' => new \stdClass,
            'components' => ['schemas' => $components],
        ];
    }

    /**
     * A subschema: an empty one (a field with no exportable rule) must be the JSON object {},
     * which PHP's json_encode only writes for an object.
     *
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>|\stdClass
     */
    protected function schemaOf(array $node): array|\stdClass
    {
        $schema = $this->convert($node);

        return $schema === [] ? new \stdClass : $schema;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    public function convert(array $node): array
    {
        $schema = [];

        if (isset($node['label'])) {
            $schema['title'] = $node['label'];
        }

        // typeHint(jsonSchema: [...]) describes the field exactly
        if (isset($node['jsonSchemaHint'])) {
            $hint = $node['jsonSchemaHint'];
            if (! empty($node['nullable'])) {
                $hint = isset($hint['type'])
                    ? ['type' => array_values(array_unique([...(array) $hint['type'], 'null']))] + $hint
                    : ['anyOf' => [$hint, ['type' => 'null']]];
            }

            return $schema + $hint;
        }

        if (isset($node['oneOf'])) {
            $alternatives = array_map(fn (array $alternative) => $this->schemaOf($alternative), $node['oneOf']);
            if (! empty($node['nullable'])) {
                $alternatives[] = ['type' => 'null'];
            }

            return $schema + ['anyOf' => $alternatives];
        }

        $type = match ($node['type'] ?? null) {
            'file' => 'string',
            null => null,
            default => $node['type'],
        };

        if ($type !== null) {
            $types = ! empty($node['anyArray']) ? ['array', 'object'] : [$type];
            if (! empty($node['nullable'])) {
                $types[] = 'null';
            }
            $schema['type'] = count($types) === 1 ? $types[0] : $types;
        }

        if (($node['type'] ?? null) === 'file') {
            $schema['format'] = 'binary';
            $schema += $this->fileDescription($node);
        }

        if (isset($node['enum'])) {
            $schema['enum'] = ! empty($node['nullable']) ? [...$node['enum'], null] : $node['enum'];
        }

        match ($node['type'] ?? null) {
            'string' => $schema += $this->stringKeywords($node),
            'integer', 'number' => $schema += $this->numberKeywords($node),
            'array' => $schema += $this->arrayKeywords($node),
            'object' => $schema += ! empty($node['map']) ? $this->mapKeywords($node) : $this->objectKeywords($node),
            default => null,
        };

        if ($this->withLaravelRules && ! empty($node['rules'])) {
            $schema['x-laravel-rules'] = $node['rules'];
        }

        return $schema;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    protected function stringKeywords(array $node): array
    {
        $schema = [];

        $format = match ($node['format'] ?? null) {
            'email' => 'email',
            'uri' => 'uri',
            'uuid' => 'uuid',
            'date' => 'date',
            'date-time' => 'date-time',
            'ipv4' => 'ipv4',
            'ipv6' => 'ipv6',
            default => null,
        };
        if ($format !== null) {
            $schema['format'] = $format;
        }

        $pattern = match ($node['format'] ?? null) {
            'ulid' => '^[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}$',
            'hex-color' => '^#([0-9a-fA-F]{3}|[0-9a-fA-F]{4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$',
            'mac' => '^([0-9A-Fa-f]{2}[:-]){5}[0-9A-Fa-f]{2}$',
            'turkish-identity-number' => '^[1-9][0-9]{10}$',
            'turkish-tax-number' => '^[0-9]{10}$',
            default => $this->jsonPattern($node['pattern'] ?? null)
                ?? (isset($node['digits']) ? '^[0-9]{'.$node['digits'][0].($node['digits'][0] === $node['digits'][1] ? '' : ','.$node['digits'][1]).'}$' : null),
        };
        if ($pattern !== null) {
            $schema['pattern'] = $pattern;
        }

        if (isset($node['size'])) {
            $schema['minLength'] = $schema['maxLength'] = (int) $node['size'];
        } else {
            if (isset($node['min'])) {
                $schema['minLength'] = (int) $node['min'];
            }
            if (isset($node['max'])) {
                $schema['maxLength'] = (int) $node['max'];
            }
        }

        $description = match ($node['format'] ?? null) {
            'turkish-identity-number' => 'Turkish identity number (T.C. Kimlik No) with valid checksum digits.',
            'turkish-tax-number' => 'Turkish tax number (Vergi Kimlik No) with a valid checksum digit.',
            'iban' => 'IBAN with a valid checksum'.(isset($node['country']) && $node['country'] ? " ({$node['country']} only)." : '.'),
            'turkish-phone' => 'Turkish phone number.',
            'turkish-mobile-phone' => 'Turkish mobile phone number.',
            'turkish-license-plate' => 'Turkish vehicle license plate.',
            'timezone' => 'A valid timezone identifier.',
            'date-format' => "A date in the PHP date format \"{$node['dateFormat']}\".",
            'json' => 'A JSON encoded string.',
            default => null,
        };
        if ($description !== null) {
            $schema['description'] = $description;
        }

        return $schema;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    protected function numberKeywords(array $node): array
    {
        $schema = [];

        if (isset($node['size'])) {
            $schema['const'] = $node['size'];
        }
        if (isset($node['min'])) {
            $schema['minimum'] = $node['min'];
        }
        if (isset($node['max'])) {
            $schema['maximum'] = $node['max'];
        }
        if (isset($node['gte'])) {
            $schema['minimum'] = max($schema['minimum'] ?? $node['gte'], $node['gte']);
        }
        if (isset($node['lte'])) {
            $schema['maximum'] = min($schema['maximum'] ?? $node['lte'], $node['lte']);
        }
        if (isset($node['gt'])) {
            $schema['exclusiveMinimum'] = $node['gt'];
        }
        if (isset($node['lt'])) {
            $schema['exclusiveMaximum'] = $node['lt'];
        }
        if (isset($node['multipleOf'])) {
            $schema['multipleOf'] = $node['multipleOf'];
        } elseif (isset($node['decimals']) && $node['decimals'][1] > 0) {
            $schema['multipleOf'] = (float) ('0.'.str_repeat('0', $node['decimals'][1] - 1).'1');
        } elseif (isset($node['decimals'])) {
            $schema['multipleOf'] = 1;
        }

        return $schema;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    protected function arrayKeywords(array $node): array
    {
        $schema = [];

        if (isset($node['items'])) {
            $schema['items'] = $this->schemaOf($node['items']);
            if (! empty($node['items']['distinct'])) {
                $schema['uniqueItems'] = true;
            }
        }
        if (! empty($node['distinct'])) {
            $schema['uniqueItems'] = true;
        }
        if (! empty($node['contains'])) {
            $schema['allOf'] = array_map(fn ($value) => ['contains' => ['const' => $value]], $node['contains']);
        }
        if (! empty($node['doesntContain'])) {
            $schema['not'] = ['contains' => ['enum' => array_values($node['doesntContain'])]];
        }
        if (isset($node['size'])) {
            $schema['minItems'] = $schema['maxItems'] = (int) $node['size'];
        } else {
            if (isset($node['min'])) {
                $schema['minItems'] = (int) $node['min'];
            }
            if (isset($node['max'])) {
                $schema['maxItems'] = (int) $node['max'];
            }
        }

        return $schema;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    protected function mapKeywords(array $node): array
    {
        return array_filter([
            'additionalProperties' => isset($node['items']) ? $this->schemaOf($node['items']) : null,
            'propertyNames' => isset($node['keys']) ? $this->schemaOf(['type' => 'string'] + $node['keys']) : null,
            'minProperties' => isset($node['min']) ? (int) $node['min'] : null,
            'maxProperties' => isset($node['max']) ? (int) $node['max'] : null,
        ], fn ($value) => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    protected function objectKeywords(array $node): array
    {
        $properties = [];
        $required = [];

        foreach ($node['properties'] ?? [] as $name => $child) {
            if (! empty($child['prohibited'])) {
                continue;
            }

            $properties[$name] = $this->schemaOf($child);

            if (! empty($child['required'])) {
                $required[] = $name;
            }
        }

        // exclude_if:deleted,true → the fields are required only while deleted is not true
        $conditions = [];
        foreach (SchemaAnalyzer::conditionalGroups($node) as $group) {
            $members = array_values(array_filter($group['members'], fn (string $name) => ! empty($node['properties'][$name]['baseRequired'])));
            if ($members === []) {
                continue;
            }

            $matches = ['properties' => [$group['field'] => ['enum' => $group['values']]], 'required' => [$group['field']]];
            $conditions[] = $group['unless']
                ? ['if' => $matches, 'then' => ['required' => $members]]
                : ['if' => $matches, 'else' => ['required' => $members]];
        }

        return array_filter([
            'properties' => $properties === [] ? new \stdClass : $properties,
            'required' => $required,
            'allOf' => $conditions,
        ], fn ($value) => $value !== []);
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    protected function fileDescription(array $node): array
    {
        $parts = [];
        if (! empty($node['mimes'])) {
            $parts[] = 'Allowed types: '.implode(', ', $node['mimes']).'.';
        } elseif (! empty($node['image'])) {
            $parts[] = 'An image.';
        }
        if (isset($node['max'])) {
            $parts[] = "Max {$node['max']} KB.";
        }
        if (isset($node['min'])) {
            $parts[] = "Min {$node['min']} KB.";
        }

        return $parts === [] ? [] : ['description' => implode(' ', $parts)];
    }

    /**
     * Converts a PCRE rule (/^...$/u) into an ECMA-262 pattern; returns null when it cannot be expressed.
     */
    protected function jsonPattern(?string $regex): ?string
    {
        if ($regex === null || ! preg_match('/^(.)(.*)\1([a-zA-Z]*)$/s', $regex, $m)) {
            return null;
        }

        if (trim(str_replace('u', '', $m[3])) !== '') {
            return null; // flags like i, x or s have no JSON Schema equivalent
        }

        return $m[2];
    }
}
