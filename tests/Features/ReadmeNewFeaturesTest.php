<?php

use Alpayklncrsln\RuleSchema\R;
use Alpayklncrsln\RuleSchema\RuleSchema;
use Alpayklncrsln\RuleSchema\Testing\AssertsRuleSchema;
use Alpayklncrsln\RuleSchema\Testing\PestExpectations;
use Illuminate\Support\Facades\Validator;

/*
 * Runs the README examples of labels, Turkish rules, testing helpers, export and fake data
 * against the README's own "complete example" request.
 */

PestExpectations::register();

function readmeBlock(string $file, string $marker, string $language = 'php'): string
{
    $readme = str_replace("\r\n", "\n", file_get_contents(__DIR__.'/../../'.$file));
    preg_match_all('/```'.$language.'\n(.*?)```/s', $readme, $blocks);

    foreach ($blocks[1] as $block) {
        if (str_contains($block, $marker)) {
            return $block;
        }
    }

    throw new RuntimeException("No {$language} block containing [{$marker}] in {$file}.");
}

function readmeStoreProductRequest(): string
{
    static $class = null;

    if ($class === null) {
        $code = readmeBlock('README.en.md', '// app/Http/Requests/StoreProductRequest.php');
        $code = preg_replace(['/^\/\/.*$/m', '/^namespace .*;$/m', '/^use .*;$/m'], '', $code);
        $class = 'ReadmeStoreProductRequest';
        eval('use Alpayklncrsln\RuleSchema\R; use Alpayklncrsln\RuleSchema\Rule; use Alpayklncrsln\RuleSchema\RuleSchema; use Alpayklncrsln\RuleSchema\RuleSchemaRequest; '.str_replace('class StoreProductRequest', "class {$class}", $code));
    }

    return $class;
}

test('the TypeScript shown in the README is what toTypeScript() returns', function (string $file) {
    $class = readmeStoreProductRequest();

    expect((new $class)->ruleSchema()->toTypeScript('ProductForm'))
        ->toBe(readmeBlock($file, 'export interface ProductForm', 'ts'));
})->with(['README.en.md', 'README.tr.md']);

test('the README testing examples hold for the complete example request', function () {
    $class = readmeStoreProductRequest();

    expect($class)
        ->toPassValidation(['name' => 'Desk Lamp', 'stock' => 3, 'price' => 49.9])
        ->toFailValidation(['stock' => -1], ['name', 'stock'])
        ->toFailValidation([], ['name' => 'The name field is required.'])
        ->toHaveRules(['name' => ['string', 'required', 'max:120']]);

    expect($class)->toFailValidation(['name' => 'Lamp', 'stock' => 'x', 'price' => 1], 'stock', method: 'PUT');

    $case = new class
    {
        use AssertsRuleSchema;
    };

    $case->assertSchemaPasses($class, ['name' => 'Desk Lamp', 'stock' => 3, 'price' => 49.9])
        ->assertSchemaFails($class, ['stock' => -1], ['name', 'stock'])
        ->assertSchemaRules($class, ['stock' => ['numeric', 'required', 'integer', 'min:0']]);
});

test('the README fake() example passes the request', function () {
    $class = readmeStoreProductRequest();
    $schema = (new $class)->ruleSchema();
    $data = $schema->fake(['name' => 'Desk Lamp']);

    expect($data['name'])->toBe('Desk Lamp')
        ->and(Validator::make($data, $schema->getRules())->passes())->toBeTrue();
});

test('the README label and Turkish rule examples run', function () {
    $labels = RuleSchema::create(
        R::string('product_name')->required()->label('Product name'),
        R::array('address')->children([
            R::string('city')->required()->label('City'),
        ]),
    );

    expect($labels->getAttributes())->toBe(['product_name' => 'Product name', 'address.city' => 'City'])
        ->and(Validator::make([], $labels->getRules(), [], $labels->getAttributes())->errors()->first('product_name'))
        ->toBe('The Product name field is required.');

    $turkish = RuleSchema::create(
        R::string('tc')->required()->turkishIdentityNumber(),
        R::string('tax_number')->turkishTaxNumber(),
        R::string('iban')->required()->iban('TR'),
        R::string('phone')->turkishPhone(),
        R::string('mobile')->turkishPhone(mobileOnly: true),
        R::string('plate')->turkishLicensePlate(),
    );

    expect($turkish)
        ->toPassValidation(['tc' => '10000000146', 'iban' => 'TR33 0006 1005 1978 6457 8413 26', 'phone' => '0212 123 45 67', 'mobile' => '+90 532 123 45 67', 'plate' => '34 ABC 123'])
        ->toFailValidation(['tc' => '10000000147', 'iban' => 'DE89370400440532013000', 'mobile' => '0212 123 45 67'], ['tc', 'iban', 'mobile'])
        ->toPassValidation($turkish->fake());
});
