<?php

namespace Alpayklncrsln\RuleSchema\Testing;

use PHPUnit\Framework\Assert;

/**
 * Pest expectations. Register once in tests/Pest.php:
 *
 *     \Alpayklncrsln\RuleSchema\Testing\PestExpectations::register();
 *
 *     expect(StoreProductRequest::class)->toPassValidation(['name' => 'Lamp']);
 *     expect($schema)->toFailValidation(['email' => 'x'], ['email']);
 *     expect($schema)->toHaveRules(['email' => ['required', 'email']]);
 */
class PestExpectations
{
    public static function register(): void
    {
        if (! function_exists('expect')) {
            return;
        }

        expect()->extend('toPassValidation', function (array $data, string $method = 'POST') {
            $errors = SchemaTester::errors($this->value, $data, $method);

            Assert::assertSame([], $errors, "Expected the data to pass validation, but it failed:\n".SchemaTester::describe($errors));

            return $this;
        });

        expect()->extend('toFailValidation', function (array $data, string|array $fields = [], string $method = 'POST') {
            $errors = SchemaTester::errors($this->value, $data, $method);

            Assert::assertNotSame([], $errors, 'Expected the data to fail validation, but it passed.');

            $problems = SchemaTester::unmetFailures($errors, $fields);
            Assert::assertSame([], $problems, implode("\n", $problems)."\nErrors:\n".SchemaTester::describe($errors));

            return $this;
        });

        expect()->extend('toHaveRules', function (array $expected, string $method = 'POST') {
            $rules = SchemaTester::schema($this->value, $method)->getRules();

            foreach ($expected as $field => $fieldRules) {
                Assert::assertArrayHasKey($field, $rules, "The schema has no rules for [{$field}].");
                Assert::assertEquals($fieldRules, $rules[$field], "Unexpected rules for [{$field}].");
            }

            return $this;
        });
    }
}
