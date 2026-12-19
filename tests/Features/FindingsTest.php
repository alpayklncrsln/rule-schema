<?php

/*
 * Regression tests for the findings reported from a real backend (docs/rule-schema-bulgular.md):
 * nested references, optional objects, regex fake data, exports, maps, oneOf, keys, Filament rules.
 */

use Alpayklncrsln\RuleSchema\BaseRuleBuilder;
use Alpayklncrsln\RuleSchema\R;
use Alpayklncrsln\RuleSchema\Rule;
use Alpayklncrsln\RuleSchema\RuleSchema;
use Alpayklncrsln\RuleSchema\Support\RegexGenerator;
use Illuminate\Support\Facades\Validator;

function findingErrors(RuleSchema $schema, array $data): array
{
    return Validator::make($data, $schema->getRules(), $schema->getMessages(), $schema->getAttributes())->errors()->toArray();
}

function requirementSchema(): RuleSchema
{
    return RuleSchema::create(
        R::string('mode'),
        R::array('scenes')->each(R::array()->children([
            R::string('kind'),
            R::array('choices')->each(R::array()->children([
                R::string('text')->required(),
                R::array('requirement')->nullable()->children([
                    R::string('type')->required()->in(['player_stat', 'global_flag']),
                    R::numeric('min')->requiredIf('type', ['player_stat']),
                    R::numeric('max')->gte('min'),
                    R::string('hint')->requiredWith(['../text']),
                    R::string('scene_note')->requiredIf('../../kind', ['boss']),
                    R::string('global')->requiredIf('/mode', ['story']),
                ]),
            ])),
        ])),
    );
}

// 8 ─ sibling references

test('references inside children() point at siblings, ../ one level up and / the root', function () {
    $rules = requirementSchema()->getRules();
    $base = 'scenes.*.choices.*.requirement';

    expect($rules["$base.min"])->toContain("required_if:$base.type,player_stat")
        ->and($rules["$base.max"])->toContain("gte:$base.min")
        ->and($rules["$base.hint"])->toContain('required_with:scenes.*.choices.*.text')
        ->and($rules["$base.scene_note"])->toContain('required_if:scenes.*.kind,boss')
        ->and($rules["$base.global"])->toContain('required_if:mode,story');
});

test('a sibling reference fires for its own item only', function () {
    $errors = findingErrors(requirementSchema(), ['scenes' => [['choices' => [
        ['text' => 'a', 'requirement' => ['type' => 'player_stat', 'hint' => 'h']],
        ['text' => 'b', 'requirement' => ['type' => 'global_flag', 'hint' => 'h']],
    ]]]]);

    expect(array_keys($errors))->toBe(['scenes.0.choices.0.requirement.min']);
});

test('full paths, root fields and values stay untouched', function () {
    $schema = RuleSchema::create(
        R::string('type'),
        R::array('order')->required()->children([
            R::string('coupon')->requiredIf('order.kind', ['promo']),
            R::string('kind'),
            R::date('ends')->after('today'),
            R::numeric('qty')->gt('10'),
        ]),
    );

    expect($schema->getRules()['order.coupon'])->toBe(['string', 'required_if:order.kind,promo'])
        ->and($schema->getRules()['order.ends'])->toBe(['date', 'after:today'])
        ->and($schema->getRules()['order.qty'])->toBe(['numeric', 'gt:10']);
});

test('a builder used at the root keeps plain names', function () {
    expect(R::numeric('min')->requiredIf('type', ['x'])->getRule())->toBe(['min' => ['numeric', 'required_if:type,x']])
        ->and(R::numeric('min')->requiredIf('/type', ['x'])->getRule())->toBe(['min' => ['numeric', 'required_if:type,x']]);
});

test('the same nested builder can be reused under different parents', function () {
    $requirement = R::array('requirement')->nullable()->children([
        R::string('type')->required(),
        R::numeric('min')->requiredIf('type', ['stat']),
    ]);

    $schema = RuleSchema::create(
        R::array('a')->required()->children([$requirement]),
        R::array('b')->each(R::array()->children([$requirement])),
    );

    expect($schema->getRules()['a.requirement.min'])->toContain('required_if:a.requirement.type,stat')
        ->and($schema->getRules()['b.*.requirement.min'])->toContain('required_if:b.*.requirement.type,stat');
});

// 9 ─ optional objects

test('children of a nullable object are only checked when it is given', function () {
    $schema = requirementSchema();
    $choices = [['text' => 'no requirement'], ['text' => 'null', 'requirement' => null], ['text' => 'given', 'requirement' => ['hint' => 'h']]];
    $errors = findingErrors($schema, ['scenes' => [['choices' => $choices]]]);

    expect(array_keys($errors))->toBe(['scenes.0.choices.2.requirement.type']);
});

test('whenPresent() and sometimes() gate children; an unmarked object keeps Laravel behaviour', function () {
    $schema = RuleSchema::create(
        R::array('a')->whenPresent()->children([R::string('x')->required()]),
        R::array('b')->sometimes()->children([R::string('x')->required()]),
        R::array('c')->children([R::string('x')->required()]),
        R::array('d')->nullable()->whenPresent(false)->children([R::string('x')->required()]),
    );

    expect(array_keys(findingErrors($schema, [])))->toBe(['c.x', 'd.x'])
        ->and($schema->getRules()['c.x'])->toBe(['string', 'required']);
});

test('custom messages on children of an optional object still apply', function () {
    $schema = RuleSchema::create(R::array('profile')->nullable()->children([R::string('name')->required(message: 'Name please.')]));

    expect(findingErrors($schema, ['profile' => ['age' => 3]]))->toBe(['profile.name' => ['Name please.']]);
});

// 1, 16, 6 ─ fake() and regex

test('fake() generates values from regex patterns', function (string $pattern) {
    $schema = RuleSchema::create(R::string('f')->required()->regex($pattern));

    foreach (range(1, 5) as $ignored) {
        expect(findingErrors($schema, $schema->fake()))->toBe([]);
    }
})->with([
    '/^[a-z]{3}-[a-z]{3}$/', '/^[A-Z]{2}\d{4}$/', '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', '/^\p{Lu}\p{Ll}+$/u',
    '/^(foo|bar)_\d{2,4}$/', '/^[^\s@]+@[^\s@]+\.[a-z]{2,}$/i', '/^(?<year>\d{4})-(0[1-9]|1[0-2])$/',
    '/^(?=.*[A-Z])(?=.*\d)[A-Za-z\d]{8,}$/', '/^(\w)\w*\1$/', '~^\+90 5\d{2} \d{3} \d{2} \d{2}$~', '/^[[:alpha:]]{2,5}$/',
]);

test('fake() respects lengths and not_regex together with a pattern', function () {
    $schema = RuleSchema::create(
        R::string('slug')->required()->min(12)->max(20)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->notRegex('/--/'),
        R::string('name')->required()->min(8)->max(10)->rule('regex:/^[a-zçşğüöı]+$/u'),
    );

    foreach (range(1, 10) as $ignored) {
        expect(findingErrors($schema, $schema->fake()))->toBe([]);
    }
});

test('fake() varies pattern values', function () {
    $schema = RuleSchema::create(R::string('slug')->required()->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/'));
    $values = array_map(fn () => $schema->fake()['slug'], range(1, 10));

    expect(count(array_unique($values)))->toBeGreaterThan(5);
});

test('fake() fails loudly on an unsatisfiable pattern and skips overridden fields', function () {
    $schema = RuleSchema::create(R::array('a')->required()->children([R::string('code')->required()->regex('/^(?=x)y$/')]));

    expect(fn () => $schema->fake())->toThrow(RuntimeException::class, '[a.code]')
        ->and($schema->fake(['a.code' => 'manual'])['a']['code'])->toBe('manual');
});

test('the regex generator honours length bounds and counts characters', function () {
    $value = (new RegexGenerator)->generate('/^[çşğ]+$/u', 5, 5);

    expect(mb_strlen($value))->toBe(5)
        ->and(fn () => (new RegexGenerator)->generate('/^\d{3}$/', 5, 10))->toThrow(RuntimeException::class);
});

// 2, 3, 10 ─ exports

test('a plain array exports as object or list; list keeps a list', function () {
    $schema = RuleSchema::create(R::array('payload')->required(), R::array('ids')->required()->rule('list'));

    expect($schema->toTypeScript('T'))->toContain('payload: Record<string, unknown> | unknown[];')->toContain('ids: unknown[];')
        ->and($schema->toJsonSchema()['properties']['payload'])->toBe(['type' => ['array', 'object']])
        ->and(findingErrors($schema, ['payload' => ['currentSceneId' => 'intro'], 'ids' => [1]]))->toBe([]);
});

test('exclude and sometimes fields are optional keys; the optional-object gate is not', function () {
    $schema = RuleSchema::create(
        Rule::make('deleted')->boolean(),
        R::numeric('season_index')->required()->integer()->excludeIf('deleted', ['true']),
        R::string('nick')->sometimes()->required(),
        R::array('requirement')->nullable()->children([R::string('type')->required()]),
    );
    $ts = $schema->toTypeScript('T');

    expect($ts)->toContain('{ deleted: true } | {')->toContain('season_index: number;')->toContain('nick?: string;')->toContain('type: string;')
        ->and($schema->toJsonSchema()['required'] ?? [])->toBe([])
        ->and($schema->toJsonSchema()['properties']['requirement']['required'])->toBe(['type']);
});

test('a field without exportable rules is the empty schema {}', function () {
    $json = json_encode(RuleSchema::create(Rule::make('title')->required(), R::array('list')->each(Rule::make()))->toJsonSchema());

    expect($json)->toContain('"title":{}')->toContain('"items":{}')->not->toContain('[]');
});

// 11-14 ─ maps, keys, oneOf, type hints

test('maps validate keyed data and export as objects', function () {
    $schema = RuleSchema::create(
        R::map('stats', R::numeric()->integer()->between(0, 100))->required()->keys(R::string()->regex('/^[a-z_]+$/')),
        R::array('characters')->nullable()->each(R::array()->children([R::string('name')->required()]))->asMap(),
    );

    expect(findingErrors($schema, ['stats' => ['dikkat' => 40], 'characters' => ['nergiz' => ['name' => 'Nergiz']]]))->toBe([])
        ->and(array_keys(findingErrors($schema, ['stats' => ['Dikkat' => 40, 'odak' => 500]])))->toBe(['stats', 'stats.odak'])
        ->and($schema->toTypeScript('T'))->toContain('stats: Record<string, number>;')->toContain('characters?: Record<string, {')
        ->and($schema->toJsonSchema()['properties']['stats'])->toBe([
            'type' => 'object',
            'additionalProperties' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
            'propertyNames' => ['type' => 'string', 'pattern' => '^[a-z_]+$'],
        ])
        ->and(findingErrors($schema, $schema->fake()))->toBe([]);
});

test('oneOf accepts any alternative, also from a macro, and exports a union', function () {
    BaseRuleBuilder::macro('localizedText', fn () => $this->oneOf([
        R::string()->max(20),
        R::map(values: R::string()->max(20))->keys(R::string()->in(['tr', 'en'])),
    ]));

    $schema = RuleSchema::create(Rule::make('title')->required()->localizedText());

    expect(findingErrors($schema, ['title' => 'Merhaba']))->toBe([])
        ->and(findingErrors($schema, ['title' => ['tr' => 'Merhaba', 'en' => 'Hello']]))->toBe([])
        ->and(findingErrors($schema, ['title' => ['de' => 'Hallo']]))->toBe(['title' => ['The title field does not match any of the allowed formats.']])
        ->and($schema->toTypeScript('T'))->toContain('title: string | Record<string, string>;')
        ->and(array_column($schema->toJsonSchema()['properties']['title']['anyOf'], 'type'))->toBe(['string', 'object'])
        ->and(findingErrors($schema, $schema->fake()))->toBe([]);
});

test('oneOf and keys messages are translated', function () {
    app()->setLocale('tr');
    $schema = RuleSchema::create(R::oneOf('title', R::string(), R::map(values: R::string())), R::map('stats')->keys(R::string()->regex('/^[a-z]+$/')));

    expect(findingErrors($schema, ['title' => 5, 'stats' => ['A B' => 1]]))->toBe([
        'title' => ['title izin verilen biçimlerin hiçbirine uymuyor.'],
        'stats' => ['stats geçersiz bir anahtar içeriyor: A B.'],
    ]);
});

test('typeHint() describes custom rules for the exporters', function () {
    $schema = RuleSchema::create(Rule::make('body')->rule(fn ($a, $v, $f) => null)->typeHint(ts: 'string | Record<string, string>', jsonSchema: ['type' => ['string', 'object']]));

    expect($schema->toTypeScript('T'))->toContain('body?: string | Record<string, string>;')
        ->and($schema->toJsonSchema()['properties']['body'])->toBe(['type' => ['string', 'object']]);
});

// 15, 5 ─ Filament and rule order

test('fieldRules() and asRule() for Filament', function () {
    $settings = R::array('settings')->children([R::string('theme')->required()->in(['dark', 'light'])]);

    expect(R::string('title')->required()->max(200)->fieldRules())->toBe(['string', 'required', 'max:200'])
        ->and(Validator::make(['data' => ['settings' => '{"theme":"dark"}']], ['data.settings' => [$settings->asRule('json_decode')]])->passes())->toBeTrue()
        ->and(Validator::make(['data' => ['settings' => '{"theme":"blue"}']], ['data.settings' => [$settings->asRule('json_decode')]])->errors()->first('data.settings'))
        ->toBe('The selected data.settings.theme is invalid.');
});

test('prependRule() puts a rule first', function () {
    expect(R::numeric('season_index')->required()->prependRule('bail')->getRule()['season_index'])->toBe(['bail', 'numeric', 'required']);
});

test('builders with the new features survive serialization', function () {
    $builder = R::map('stats', R::numeric())->nullable()->whenPresent()->keys(R::string()->regex('/^[a-z]+$/'))->typeHint(ts: 'Stats');
    $copy = unserialize(serialize($builder));

    expect($copy->getRule())->toEqual($builder->getRule())
        ->and($copy->getMeta()['stats']['ts'])->toBe('Stats');
});

test('nullable typeHint fields allow null in JSON Schema', function () {
    $schema = RuleSchema::create(
        Rule::make('a')->nullable()->typeHint(jsonSchema: ['type' => ['string', 'object']]),
        Rule::make('b')->nullable()->typeHint(jsonSchema: ['enum' => ['x']]),
    );

    expect($schema->toJsonSchema()['properties'])->toBe([
        'a' => ['type' => ['string', 'object', 'null']],
        'b' => ['anyOf' => [['enum' => ['x']], ['type' => 'null']]],
    ]);
});

test('an unmarked object with a required child exports as required; optional ones do not', function () {
    $schema = RuleSchema::create(
        R::array('plain')->children([R::string('x')->required()]),
        R::array('maybe')->nullable()->children([R::string('x')->required()]),
        R::array('present')->whenPresent()->children([R::string('x')->required()]),
        R::array('loose')->children([R::string('x')]),
    );

    expect($schema->toJsonSchema()['required'])->toBe(['plain'])
        ->and($schema->toTypeScript('T'))->toContain('    plain: {')->toContain('present?: {')->toContain('loose?: {');
});

test('exclude_if exports a discriminated union and an if/else condition', function () {
    $schema = RuleSchema::create(
        R::string('device_id')->required(),
        Rule::make('deleted')->boolean(),
        R::numeric('season_index')->required()->integer()->excludeIf('deleted', ['true']),
        R::array('payload')->required()->excludeIf('deleted', ['true']),
        R::string('note')->excludeIf('deleted', ['true']),
    );

    expect($schema->toTypeScript('SyncSave'))->toBe(<<<'TS'
        export type SyncSave = {
            device_id: string;
            deleted?: boolean;
        } & ({ deleted: true } | {
            season_index: number;
            payload: Record<string, unknown> | unknown[];
            note?: string;
            deleted?: false;
        });

        TS)
        ->and($schema->toJsonSchema()['allOf'])->toBe([[
            'if' => ['properties' => ['deleted' => ['enum' => [true]]], 'required' => ['deleted']],
            'else' => ['required' => ['season_index', 'payload']],
        ]]);
});

test('exclude_unless with an enum sibling exports the complement', function () {
    $schema = RuleSchema::create(
        R::string('kind')->required()->in(['stat', 'flag', 'item']),
        R::numeric('min')->required()->excludeUnless('kind', ['stat']),
    );

    expect($schema->toTypeScript('T'))->toContain("} & ({ kind: 'flag' | 'item' } | {\n    min: number;\n    kind: 'stat';\n});")
        ->and($schema->toJsonSchema()['allOf'][0])->toBe([
            'if' => ['properties' => ['kind' => ['enum' => ['stat']]], 'required' => ['kind']],
            'then' => ['required' => ['min']],
        ]);
});

test('fieldRules() resolves references against the objects around a field', function () {
    $min = R::numeric('min')->requiredIf('type', ['stat'])->gte('../floor')->requiredWith(['/mode']);

    expect($min->fieldRules(['data.choices.abc', 'data', '']))->toBe(['numeric', 'required_if:data.choices.abc.type,stat', 'gte:data.floor', 'required_with:mode'])
        ->and($min->fieldRules('order.items.0'))->toBe(['numeric', 'required_if:order.items.0.type,stat', 'gte:order.items.floor', 'required_with:mode'])
        ->and($min->fieldRules())->toBe(['numeric', 'required_if:type,stat', 'gte:floor', 'required_with:mode']);
});

test('filamentRules() reads the field position from the component tree, also in a Repeater', function () {
    $form = new class
    {
        public function getStatePath(): string
        {
            return 'data';
        }

        public function getParentComponent(): mixed
        {
            return null;
        }
    };
    $repeater = new class($form)
    {
        public function __construct(public object $container) {}

        public function getContainer(): object
        {
            return $this->container;
        }
    };
    $item = new class($repeater)
    {
        public function __construct(public object $parent) {}

        public function getStatePath(): string
        {
            return 'data.choices.3f2a';
        }

        public function getParentComponent(): object
        {
            return $this->parent;
        }
    };
    $field = new class($item)
    {
        public function __construct(public object $container) {}

        public function getContainer(): object
        {
            return $this->container;
        }
    };

    $rules = (R::numeric('min')->requiredIf('type', ['stat'])->requiredWith(['../title', '/mode'])->filamentRules())($field);

    expect($rules)->toBe(['numeric', 'required_if:data.choices.3f2a.type,stat', 'required_with:data.title,data.mode'])
        ->and(Validator::make(['data' => ['choices' => ['3f2a' => ['type' => 'stat']]]], ['data.choices.3f2a.min' => $rules])->errors()->keys())
        ->toBe(['data.choices.3f2a.min']);
});

test('fieldMessages() gives custom messages keyed by rule for validationMessages()', function () {
    expect(R::string('title')->required(message: 'Başlık şart.')->max(5, 'Kısa tut.')->fieldMessages())
        ->toBe(['required' => 'Başlık şart.', 'max' => 'Kısa tut.']);
});

test("asRule('key_value') validates Filament KeyValue rows as a map", function () {
    $rule = R::map('stats', R::numeric()->between(0, 100))->keys(R::string()->regex('/^[a-z]+$/'))->asRule('key_value');
    $validate = fn (mixed $value) => Validator::make(['data' => ['stats' => $value]], ['data.stats' => [$rule]])->errors()->get('data.stats');

    expect($validate([['key' => 'cesaret', 'value' => 50]]))->toBe([])
        ->and($validate(['cesaret' => 50]))->toBe([])
        ->and($validate([['key' => 'Cesaret', 'value' => 'yüz']]))->toBe([
            'The data.stats field has an invalid key: Cesaret.',
            'The data.stats.Cesaret field must be a number.',
        ]);
});
