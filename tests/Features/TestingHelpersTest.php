<?php

use Alpayklncrsln\RuleSchema\R;
use Alpayklncrsln\RuleSchema\RuleSchema;
use Alpayklncrsln\RuleSchema\RuleSchemaRequest;
use Alpayklncrsln\RuleSchema\Testing\AssertsRuleSchema;
use Alpayklncrsln\RuleSchema\Testing\PestExpectations;
use PHPUnit\Framework\AssertionFailedError;

PestExpectations::register();

class HelperProductRequest extends RuleSchemaRequest
{
    public function ruleSchema(): RuleSchema
    {
        return RuleSchema::create(
            R::string('name')->required()->max(10)->label('Ürün adı'),
        )->putSchema(R::string('sku')->required());
    }
}

function helperSchema(): RuleSchema
{
    return RuleSchema::create(R::string('email')->required()->email(), R::numeric('age')->nullable()->integer());
}

test('Pest expectations pass and fail as expected', function () {
    expect(helperSchema())
        ->toPassValidation(['email' => 'a@b.co'])
        ->toFailValidation(['email' => 'x'], 'email')
        ->toFailValidation(['email' => 'x', 'age' => 'y'], ['email', 'age'])
        ->toFailValidation([], ['email' => 'The email field is required.'])
        ->toHaveRules(['email' => ['string', 'required', 'email']]);

    expect(HelperProductRequest::class)
        ->toPassValidation(['name' => 'Lamp'])
        ->toFailValidation(['name' => 'Lamp'], ['sku'], 'PUT')
        ->toFailValidation(['name' => str_repeat('x', 11)], ['name' => 'The Ürün adı field must not be greater than 10 characters.']);

    expect('preset:login')->toHaveRules(['remember' => ['nullable', 'boolean']]);
    expect(R::string('code')->required())->toFailValidation([], 'code');
});

test('Pest expectations report clear failures', function (Closure $assertion, string $message) {
    expect($assertion)->toThrow(AssertionFailedError::class, $message);
})->with([
    'passes but should fail' => [fn () => expect(helperSchema())->toFailValidation(['email' => 'a@b.co']), 'Expected the data to fail validation, but it passed.'],
    'fails but should pass' => [fn () => expect(helperSchema())->toPassValidation([]), 'The email field is required.'],
    'wrong field' => [fn () => expect(helperSchema())->toFailValidation([], 'age'), 'Expected [age] to fail, but it passed.'],
    'wrong message' => [fn () => expect(helperSchema())->toFailValidation([], ['email' => 'Nope']), 'Expected [email] to fail with "Nope"'],
    'wrong rules' => [fn () => expect(helperSchema())->toHaveRules(['email' => ['required']]), 'Unexpected rules for [email].'],
]);

test('the PHPUnit trait offers the same assertions', function () {
    $case = new class
    {
        use AssertsRuleSchema;
    };

    $case->assertSchemaPasses(HelperProductRequest::class, ['name' => 'Lamp'])
        ->assertSchemaFails(HelperProductRequest::class, ['name' => 'Lamp'], 'sku', 'PUT')
        ->assertSchemaRules(helperSchema(), ['age' => ['numeric', 'nullable', 'integer']]);

    expect(fn () => $case->assertSchemaPasses(helperSchema(), []))->toThrow(AssertionFailedError::class);
    expect(fn () => $case->assertSchemaFails(helperSchema(), ['email' => 'a@b.co']))->toThrow(AssertionFailedError::class);
});

test('unsupported targets are rejected', function () {
    expect(fn () => expect(123)->toPassValidation([]))->toThrow(InvalidArgumentException::class);
});
