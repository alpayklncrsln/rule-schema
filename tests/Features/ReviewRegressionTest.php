<?php

use Alpayklncrsln\RuleSchema\R;
use Alpayklncrsln\RuleSchema\RuleSchema;
use Alpayklncrsln\RuleSchema\RuleSchemaRequest;
use Alpayklncrsln\RuleSchema\Traits\InteractsWithRuleSchema;
use Illuminate\Support\Facades\Validator;

function passesOwnFake(RuleSchema $schema): array
{
    $data = $schema->fake();

    return [$data, Validator::make($data, $schema->getRules())->errors()->toArray()];
}

test('a request that overrides attributes() without a return type still loads', function () {
    $request = new class extends RuleSchemaRequest
    {
        public function attributes()
        {
            return ['name' => 'Name'];
        }
    };

    expect($request->attributes())->toBe(['name' => 'Name']);
});

test('a Livewire $validationAttributes property is merged over schema labels', function () {
    $component = new class
    {
        use InteractsWithRuleSchema;

        protected $validationAttributes = ['email' => 'E-posta adresi'];

        public function ruleSchema(): RuleSchema
        {
            return RuleSchema::create(R::string('name')->label('Ad'), R::string('email')->label('E-posta'));
        }
    };

    expect($component->validationAttributes())->toBe(['name' => 'Ad', 'email' => 'E-posta adresi']);
});

test('distinct on items keeps them scalar', function () {
    $schema = RuleSchema::create(R::array('tags')->required()->each(R::string()->distinct()));
    [$data, $errors] = passesOwnFake($schema);

    expect($errors)->toBe([])
        ->and($data['tags'][0])->toBeString()
        ->and($schema->toJsonSchema()['properties']['tags'])->toBe(['type' => 'array', 'items' => ['type' => 'string'], 'uniqueItems' => true])
        ->and($schema->toTypeScript('T'))->toContain('tags: string[];');
});

test('numeric in lists export as numbers', function () {
    $schema = RuleSchema::create(R::numeric('qty')->required()->integer()->in([1, 2, 3]), R::numeric('rate')->required()->in(['0.5', '1.5']));
    [$data, $errors] = passesOwnFake($schema);

    expect($errors)->toBe([])
        ->and($schema->toJsonSchema()['properties']['qty'])->toBe(['type' => 'integer', 'enum' => [1, 2, 3]])
        ->and($schema->toJsonSchema()['properties']['rate']['enum'])->toBe([0.5, 1.5])
        ->and($schema->toTypeScript('T'))->toContain('qty: 1 | 2 | 3;');
});

test('digits on a string field stays a string', function () {
    $schema = RuleSchema::create(R::string('zip')->required()->rule('digits:5'), R::numeric('code')->required()->digits(4));
    [$data, $errors] = passesOwnFake($schema);

    expect($errors)->toBe([])
        ->and($data['zip'])->toBeString()->toHaveLength(5)
        ->and($schema->toJsonSchema()['properties']['zip'])->toBe(['type' => 'string', 'pattern' => '^[0-9]{5}$'])
        ->and($schema->toTypeScript('T'))->toContain('zip: string;');
});

test('fake respects a short email max and confirmed:other_field', function () {
    $schema = RuleSchema::create(
        R::string('email')->required()->email()->max(12),
        R::string('password')->required()->min(8)->rule('confirmed:repeat_password'),
    );
    [$data, $errors] = passesOwnFake($schema);

    expect($errors)->toBe([])
        ->and($data)->toHaveKey('repeat_password')
        ->and($schema->toTypeScript('T'))->toContain('repeat_password: string;');
});

test('add() copies messages and labels', function () {
    $schema = RuleSchema::create()->add(R::string('name')->required(message: 'Name is needed.')->label('Ad'));

    expect($schema->getMessages())->toBe(['name.required' => 'Name is needed.'])
        ->and($schema->getAttributes())->toBe(['name' => 'Ad']);
});

test('TypeScript doc comments survive a label containing */', function () {
    expect(RuleSchema::create(R::string('a')->label('x */ y'))->toTypeScript('T'))->toContain('/** x * / y */');
});
