<?php

use Alpayklncrsln\RuleSchema\ArrayRuleBuilder;
use Alpayklncrsln\RuleSchema\DateRuleBuilder;
use Alpayklncrsln\RuleSchema\FileRuleBuilder;
use Alpayklncrsln\RuleSchema\NumericRuleBuilder;
use Alpayklncrsln\RuleSchema\R;
use Alpayklncrsln\RuleSchema\Rule;
use Alpayklncrsln\RuleSchema\RuleSchema;
use Alpayklncrsln\RuleSchema\StringRuleBuilder;
use Alpayklncrsln\RuleSchema\Testing\AssertsRuleSchema;
use Alpayklncrsln\RuleSchema\Testing\PestExpectations;

/*
 * The Boost guideline and skill teach AI assistants how to use the package.
 * Every method they mention must exist and every code sample must run.
 */

dataset('ai files', [
    'guideline' => 'resources/boost/guidelines/core.md',
    'skill' => 'resources/boost/skills/rule-schema-development/SKILL.md',
]);

function aiFile(string $path): string
{
    return str_replace("\r\n", "\n", file_get_contents(__DIR__.'/../../'.$path));
}

test('the skill has valid Boost frontmatter', function () {
    $skill = aiFile('resources/boost/skills/rule-schema-development/SKILL.md');

    expect($skill)->toStartWith("---\nname: rule-schema-development\ndescription: \"")
        ->and(substr_count(explode("\n# ", $skill, 2)[0], '---'))->toBe(2);
});

test('every method mentioned exists on a builder, R or RuleSchema', function (string $path) {
    preg_match_all('/`[^`]*`/', aiFile($path), $inline);
    preg_match_all('/```php\n(.*?)```/s', aiFile($path), $blocks);
    preg_match_all('/(?:->|::)?\b([a-z][A-Za-z]+)\(/', implode("\n", [...$inline[0], ...$blocks[1]]), $calls);

    $ignored = ['fn', 'passes', 'make', 'create', 'validate', 'getRules', 'ruleSchema', 'validated', 'safe', 'rules', 'messages', 'attributes', 'sanitize', 'expect', 'register',
        'toPassValidation', 'toFailValidation', 'toHaveRules']; // the Pest expectations are verified in TestingHelpersTest
    $classes = [StringRuleBuilder::class, NumericRuleBuilder::class, DateRuleBuilder::class, FileRuleBuilder::class, ArrayRuleBuilder::class, Rule::class, R::class, RuleSchema::class,
        AssertsRuleSchema::class, PestExpectations::class];

    $missing = collect($calls[1])->unique()
        ->reject(fn ($method) => in_array($method, $ignored, true))
        ->reject(fn ($method) => collect($classes)->contains(fn ($class) => method_exists($class, $method)))
        ->values()->all();

    expect($missing)->toBe([]);
})->with('ai files');

test('every PHP sample is valid syntax', function (string $path) {
    preg_match_all('/```php\n(.*?)```/s', aiFile($path), $blocks);

    expect($blocks[1])->not->toBeEmpty();

    foreach ($blocks[1] as $code) {
        token_get_all("<?php\n".$code, TOKEN_PARSE);
    }
})->with('ai files');

test('skill samples produce what they claim', function () {
    $items = R::array('items')->required()->min(1)->each(
        R::array()->children([
            R::numeric('product_id')->required()->integer(),
            R::numeric('qty')->required()->integer()->between(1, 99),
        ]),
    );
    $rules = RuleSchema::create($items)->getRules();

    expect(array_keys($rules))->toContain('items', 'items.*.product_id', 'items.*.qty')
        ->and(R::string('email')->required()->email()->passes('a@b.co'))->toBeTrue()
        ->and(RuleSchema::create(R::numeric('qty')->required()->integer()->castToInt())->validate(['qty' => '3']))->toBe(['qty' => 3]);

    $isBusiness = true;
    $schema = RuleSchema::create(R::string('company')->when($isBusiness, fn ($rule) => $rule->required()));
    expect($schema->getRules()['company'])->toContain('required');

    $profile = RuleSchema::create(
        R::array('address')->nullable()->children([
            R::string('city')->required()->max(80),
            R::string('zip')->required()->regex('/^\d{5}$/'),
        ]),
    )->getRules();
    expect($profile)->toHaveKeys(['address', 'address.city', 'address.zip']);
});

test('the guideline sample request compiles', function () {
    $code = aiFile('resources/boost/guidelines/core.md');
    preg_match('/```php\n(.*?)```/s', $code, $block);

    $class = 'GuidelineSample'.uniqid();
    $source = preg_replace('/^use .*;$/m', '', str_replace('class StoreProductRequest', "class {$class}", $block[1]));
    eval('use Alpayklncrsln\RuleSchema\R; use Alpayklncrsln\RuleSchema\RuleSchema; use Alpayklncrsln\RuleSchema\RuleSchemaRequest; '.$source);

    $rules = (new $class)->ruleSchema()->getRules();

    expect($rules['name'])->toBe(['string', 'required', 'max:120'])
        ->and($rules)->toHaveKeys(['price', 'tags', 'tags.*']);
});
