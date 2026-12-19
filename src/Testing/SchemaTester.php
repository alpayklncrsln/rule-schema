<?php

namespace Alpayklncrsln\RuleSchema\Testing;

use Alpayklncrsln\RuleSchema\BaseRuleBuilder;
use Alpayklncrsln\RuleSchema\Default\MultiStepSchema;
use Alpayklncrsln\RuleSchema\RuleSchema;
use Alpayklncrsln\RuleSchema\RuleSchemaRequest;
use Alpayklncrsln\RuleSchema\Support\SchemaInspector;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

/**
 * Runs a schema, builder, MultiStepSchema, RuleSchemaRequest class or `preset:<name>` against data.
 * Shared by the PHPUnit assertions and the Pest expectations.
 */
class SchemaTester
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, array<int, string>> errors keyed by field
     */
    public static function errors(mixed $target, array $data, string $method = 'POST'): array
    {
        $schema = self::schema($target, $method, $data);

        return Validator::make($data, $schema->getRules(), $schema->getMessages(), $schema->getAttributes())
            ->errors()->toArray();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function schema(mixed $target, string $method = 'POST', array $data = []): RuleSchema
    {
        return match (true) {
            $target instanceof RuleSchema => $target,
            $target instanceof MultiStepSchema => $target->getSchema(),
            $target instanceof BaseRuleBuilder => RuleSchema::create($target),
            $target instanceof RuleSchemaRequest => $target->ruleSchema(),
            is_string($target) && (str_starts_with($target, 'preset:') || is_subclass_of($target, RuleSchemaRequest::class)) => app(SchemaInspector::class)->resolve($target, $method, $data),
            default => throw new InvalidArgumentException('Expected a RuleSchema, rule builder, MultiStepSchema, RuleSchemaRequest (class) or "preset:<name>".'),
        };
    }

    /**
     * Checks expected failures. `$expected` is a field, a list of fields, or field => message.
     *
     * @param  array<string, array<int, string>>  $errors
     * @param  string|array<int|string, string>  $expected
     * @return array<int, string> problems; empty when everything matched
     */
    public static function unmetFailures(array $errors, string|array $expected): array
    {
        $problems = [];

        foreach ((array) $expected as $key => $value) {
            $field = is_int($key) ? $value : $key;

            if (! isset($errors[$field])) {
                $problems[] = "Expected [{$field}] to fail, but it passed.";

                continue;
            }

            if (! is_int($key) && ! in_array($value, $errors[$field], true)) {
                $problems[] = "Expected [{$field}] to fail with \"{$value}\", got: \"".implode('", "', $errors[$field]).'".';
            }
        }

        return $problems;
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     */
    public static function describe(array $errors): string
    {
        return json_encode($errors, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
    }
}
