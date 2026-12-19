<?php

namespace Alpayklncrsln\RuleSchema\Testing;

use PHPUnit\Framework\Assert;

/**
 * PHPUnit assertions for schemas, builders, RuleSchemaRequest classes and presets.
 *
 *     $this->assertSchemaPasses(StoreProductRequest::class, ['name' => 'Lamp']);
 *     $this->assertSchemaFails($schema, ['email' => 'x'], ['email' => 'The email field must be a valid email address.']);
 */
trait AssertsRuleSchema
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function assertSchemaPasses(mixed $schema, array $data, string $method = 'POST'): static
    {
        $errors = SchemaTester::errors($schema, $data, $method);

        Assert::assertSame([], $errors, "Expected the data to pass validation, but it failed:\n".SchemaTester::describe($errors));

        return $this;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  string|array<int|string, string>  $fields  field, list of fields or field => expected message
     */
    public function assertSchemaFails(mixed $schema, array $data, string|array $fields = [], string $method = 'POST'): static
    {
        $errors = SchemaTester::errors($schema, $data, $method);

        Assert::assertNotSame([], $errors, 'Expected the data to fail validation, but it passed.');

        $problems = SchemaTester::unmetFailures($errors, $fields);
        Assert::assertSame([], $problems, implode("\n", $problems)."\nErrors:\n".SchemaTester::describe($errors));

        return $this;
    }

    /**
     * Assert the exact compiled rules of some fields (other fields are ignored).
     *
     * @param  array<string, array<int, mixed>>  $expected
     */
    public function assertSchemaRules(mixed $schema, array $expected, string $method = 'POST'): static
    {
        $rules = SchemaTester::schema($schema, $method)->getRules();

        foreach ($expected as $field => $fieldRules) {
            Assert::assertArrayHasKey($field, $rules, "The schema has no rules for [{$field}].");
            Assert::assertEquals($fieldRules, $rules[$field], "Unexpected rules for [{$field}].");
        }

        return $this;
    }
}
