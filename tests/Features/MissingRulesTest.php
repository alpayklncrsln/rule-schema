<?php

use Alpayklncrsln\RuleSchema\R;
use Alpayklncrsln\RuleSchema\Rule;
use Alpayklncrsln\RuleSchema\RuleSchema;
use Alpayklncrsln\RuleSchema\RuleSchemaRequest;
use Alpayklncrsln\RuleSchema\Support\RuleStringConverter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;

function validates(RuleSchema $schema, array $data): Illuminate\Validation\Validator
{
    return Validator::make($data, $schema->getRules(), $schema->getMessages());
}

test('exclude rules are compiled first wherever they are called', function () {
    expect(R::string('code')->required()->min(5)->excludeIf('type', ['manual'])->getRule()['code'])
        ->toBe(['exclude_if:type,manual', 'string', 'required', 'min:5'])
        ->and(Rule::make('f')->required()->excludeWith('a')->excludeWithout('b')->getRule()['f'])
        ->toBe(['exclude_without:b', 'exclude_with:a', 'required']);
});

test('excludeIf drops the field and skips its other rules', function () {
    $schema = RuleSchema::create(
        R::string('type')->required()->in(['manual', 'auto']),
        R::string('backup_code')->required()->min(6)->excludeIf('type', ['manual']),
    );

    $manual = validates($schema, ['type' => 'manual', 'backup_code' => 'x']);
    expect($manual->passes())->toBeTrue()
        ->and($manual->validated())->toBe(['type' => 'manual']);

    $auto = validates($schema, ['type' => 'auto', 'backup_code' => 'x']);
    expect($auto->errors()->keys())->toBe(['backup_code']);
});

test('excludeUnless, excludeWith, excludeWithout and exclude', function () {
    $schema = RuleSchema::create(
        R::string('a')->excludeUnless('mode', ['full']),
        R::string('b')->excludeWith('skip'),
        R::string('c')->excludeWithout('keep'),
        R::string('d')->exclude(),
    );

    expect(validates($schema, ['mode' => 'lite', 'a' => 'x', 'b' => 'x', 'skip' => 1, 'c' => 'x', 'd' => 'x'])->validated())->toBe([])
        ->and(validates($schema, ['mode' => 'full', 'a' => 'x', 'b' => 'x', 'c' => 'x', 'keep' => 1])->validated())->toBe(['a' => 'x', 'b' => 'x', 'c' => 'x']);
});

test('excludeIf removes the field from a Form Request validated()', function () {
    $request = new class extends RuleSchemaRequest
    {
        public function ruleSchema(): RuleSchema
        {
            return RuleSchema::create(R::string('type')->required(), R::string('backup_code')->required()->excludeIf('type', ['manual']));
        }
    };

    Route::post('/missing-rules', fn () => app($request::class)->validated());

    $this->postJson('/missing-rules', ['type' => 'manual', 'backup_code' => 'ignored'])->assertOk()->assertExactJson(['type' => 'manual']);
    $this->postJson('/missing-rules', ['type' => 'auto'])->assertUnprocessable()->assertJsonValidationErrors('backup_code');
});

test('filled, inArray, prohibitedIfAccepted and prohibitedIfDeclined', function () {
    $schema = RuleSchema::create(
        R::string('nickname')->filled(),
        R::string('primary_role')->inArray('roles.*'),
        R::string('company')->prohibitedIfAccepted(['individual']),
        R::string('reason')->prohibitedIfDeclined(['terms']),
    );

    expect(validates($schema, ['roles' => ['admin', 'editor'], 'primary_role' => 'editor'])->passes())->toBeTrue()
        ->and(validates($schema, [
            'nickname' => '', 'roles' => ['admin'], 'primary_role' => 'owner',
            'individual' => 'yes', 'company' => 'Acme', 'terms' => 'no', 'reason' => 'x',
        ])->errors()->keys())->toBe(['nickname', 'primary_role', 'company', 'reason']);
});

test('extensions checks the file name', function () {
    $schema = RuleSchema::create(R::file('doc')->required()->extensions(['.pdf', 'docx']));

    expect($schema->getRules()['doc'])->toBe(['file', 'required', 'extensions:pdf,docx'])
        ->and(validates($schema, ['doc' => UploadedFile::fake()->create('a.pdf', 10)])->passes())->toBeTrue()
        ->and(validates($schema, ['doc' => UploadedFile::fake()->create('a.exe', 10)])->passes())->toBeFalse();
});

test('doesntContain and inArrayKeys (Laravel 12+)', function () {
    $schema = RuleSchema::create(
        R::array('roles')->doesntContain(['root']),
        R::array('item')->inArrayKeys(['id', 'sku']),
    );

    expect(validates($schema, ['roles' => ['admin'], 'item' => ['sku' => 'A1']])->passes())->toBeTrue()
        ->and(validates($schema, ['roles' => ['root'], 'item' => ['name' => 'x']])->errors()->keys())->toBe(['roles', 'item']);
})->skip(fn () => version_compare(app()->version(), '12.0', '<'), 'doesnt_contain / in_array_keys need Laravel 12');

test('custom messages reach the validator', function () {
    $schema = RuleSchema::create(
        R::string('type')->required(),
        R::string('nickname')->filled(message: 'Nickname cannot be empty.'),
        R::string('company')->prohibitedIfAccepted(['individual'], 'Individuals have no company.'),
    );

    expect(validates($schema, ['type' => 'x', 'nickname' => '', 'individual' => 'yes', 'company' => 'A'])->errors()->all())
        ->toBe(['Nickname cannot be empty.', 'Individuals have no company.']);
});

test('the converter turns the new rule strings into methods', function () {
    $result = (new RuleStringConverter)->convert([
        'backup_code' => 'required|string|exclude_if:type,manual',
        'a' => 'exclude_unless:mode,full|exclude_with:skip|exclude_without:keep|exclude',
        'nickname' => 'filled|in_array:roles.*|prohibited_if_accepted:individual|prohibited_if_declined:terms',
        'doc' => 'file|extensions:pdf,docx',
        'roles' => 'array|doesnt_contain:root|in_array_keys:id,sku',
    ]);

    foreach ($result['fields'] as $field => $info) {
        expect($info['exact'])->toBeTrue("{$field} was not converted exactly")
            ->and($info['code'])->not->toContain('->rule(');
    }

    expect($result['fields']['backup_code']['code'])->toContain("->excludeIf('type', ['manual'])");
});

test('fake data and JSON Schema understand the new rules', function () {
    $schema = RuleSchema::create(
        R::string('type')->required(),
        R::string('secret')->exclude(),
        R::file('doc')->required()->extensions(['pdf']),
        R::array('roles')->required()->doesntContain(['root'])->each(R::string()),
        R::array('item')->required()->inArrayKeys(['id', 'sku']),
    );
    $data = $schema->fake();
    $json = $schema->toJsonSchema();

    expect($data)->not->toHaveKey('secret')
        ->and($data['doc']->getClientOriginalExtension())->toBe('pdf')
        ->and($json['properties'])->not->toHaveKey('secret')
        ->and($json['properties']['roles']['not'])->toBe(['contains' => ['enum' => ['root']]]);

    if (version_compare(app()->version(), '12.0', '>=')) {
        expect(validates($schema, $data)->errors()->toArray())->toBe([]);
    }
});
