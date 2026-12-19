<?php

/*
 * Every code example in README.en.md / README.tr.md is executed here, and the
 * "Compiled Laravel Rules" shown in the docs are asserted. If a README example
 * changes, change the matching test (and vice versa).
 */

use Alpayklncrsln\RuleSchema\BaseRuleBuilder;
use Alpayklncrsln\RuleSchema\Default\DefaultRule;
use Alpayklncrsln\RuleSchema\Default\MultiStepSchema;
use Alpayklncrsln\RuleSchema\R;
use Alpayklncrsln\RuleSchema\Rule;
use Alpayklncrsln\RuleSchema\RuleSchema;
use Alpayklncrsln\RuleSchema\RuleSchemaRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;

enum ReadmeUserRole: string
{
    case Admin = 'admin';
    case User = 'user';
    case Editor = 'editor';
}

test('quick start: classic usage', function () {
    $rules = RuleSchema::create(
        Rule::make('email')->required()->email()->max(255),
        Rule::make('password')->required()->min(8)
    )->getRules();

    expect($rules)->toBe([
        'email' => ['required', 'email', 'max:255'],
        'password' => ['required', 'min:8'],
    ]);
});

test('quick start: type-safe usage', function () {
    $rules = RuleSchema::create(
        R::string('username')->required()->min(3)->max(30),
        R::numeric('age')->required()->integer()->min(18),
        R::date('birthday')->required()->dateFormat('Y-m-d')
    )->getRules();

    expect($rules)->toBe([
        'username' => ['string', 'required', 'min:3', 'max:30'],
        'age' => ['numeric', 'required', 'integer', 'min:18'],
        'birthday' => ['date', 'required', 'date_format:Y-m-d'],
    ]);
});

test('typed builders', function () {
    $rules = RuleSchema::create(
        R::string('bio')->required()->min(10)->max(500)->noHtml(),
        R::numeric('price')->required()->decimal(2)->min(10)->max(1000)->multipleOf('5'),
        R::date('published_at')->required()->dateFormat('Y-m-d H:i:s')->after('today'),
        R::file('avatar')->required()->image()->mimes(null, 'png', 'jpg', 'webp')->max(2048),
        R::array('categories')->required()->min(1)->max(5),
    )->getRules();

    expect($rules['bio'])->toBe(['string', 'required', 'min:10', 'max:500', 'not_regex:/<[^>]*>/'])
        ->and($rules['price'])->toBe(['numeric', 'required', 'decimal:2', 'min:10', 'max:1000', 'multiple_of:5'])
        ->and($rules['published_at'])->toBe(['date', 'required', 'date_format:Y-m-d H:i:s', 'after:today'])
        ->and($rules['avatar'])->toBe(['file', 'required', 'image', 'mimes:png,jpg,webp', 'max:2048'])
        ->and($rules['categories'])->toBe(['array', 'required', 'min:1', 'max:5']);
})->skip(fn () => ! method_exists(R::string(), 'noHtml'), 'noHtml missing');

test('nested arrays: children', function () {
    $rules = RuleSchema::create(
        R::array('profile')->required()->children([
            R::string('first_name')->required()->max(50),
            R::string('last_name')->required()->max(50),
            R::string('email')->required()->email(),
        ])
    )->getRules();

    expect($rules)->toBe([
        'profile' => ['array', 'required'],
        'profile.first_name' => ['string', 'required', 'max:50'],
        'profile.last_name' => ['string', 'required', 'max:50'],
        'profile.email' => ['string', 'required', 'email'],
    ]);
});

test('nested arrays: each', function () {
    $rules = RuleSchema::create(
        R::array('tags')->required()->each(R::string()->min(3)->max(20))
    )->getRules();

    expect($rules)->toBe([
        'tags' => ['array', 'required'],
        'tags.*' => ['string', 'min:3', 'max:20'],
    ]);
});

test('nested arrays: deep nesting compiles and validates', function () {
    $schema = RuleSchema::create(
        R::array('order')->children([
            R::string('coupon_code')->nullable(),
            R::array('items')->required()->each(
                R::array()->children([
                    R::string('product_id')->required()->uuid(),
                    R::numeric('quantity')->required()->integer()->min(1),
                    R::numeric('price')->required()->decimal(2),
                ])
            ),
        ])
    );

    expect($schema->getRules())->toBe([
        'order' => ['array'],
        'order.coupon_code' => ['string', 'nullable'],
        'order.items' => ['array', 'required'],
        'order.items.*' => ['array'],
        'order.items.*.product_id' => ['string', 'required', 'uuid'],
        'order.items.*.quantity' => ['numeric', 'required', 'integer', 'min:1'],
        'order.items.*.price' => ['numeric', 'required', 'decimal:2'],
    ]);

    $valid = ['order' => ['items' => [['product_id' => '9b2e0b8e-3c1a-4c8e-9a8e-0a3c5f6b7d21', 'quantity' => 2, 'price' => '9.99']]]];
    $invalid = ['order' => ['items' => [['product_id' => 'x', 'quantity' => 0, 'price' => '9.9']]]];

    expect(Validator::make($valid, $schema->getRules())->passes())->toBeTrue()
        ->and(Validator::make($invalid, $schema->getRules())->errors()->keys())->toBe([
            'order.items.0.product_id', 'order.items.0.quantity', 'order.items.0.price',
        ]);
});

test('multiple images and files', function () {
    $rules = RuleSchema::create(
        R::images('gallery')->min(1)->max(5),
        R::images('photos', function ($file) {
            $file->max(4096)->mimes(null, 'png', 'jpg');
        }),
        R::files('attachments')->max(3)
    )->getRules();

    expect($rules)->toBe([
        'gallery' => ['array', 'min:1', 'max:5'],
        'gallery.*' => ['file', 'image'],
        'photos' => ['array'],
        'photos.*' => ['file', 'image', 'max:4096', 'mimes:png,jpg'],
        'attachments' => ['array', 'max:3'],
        'attachments.*' => ['file'],
    ]);
});

test('backed enum helpers', function () {
    $rules = RuleSchema::create(
        R::string('role')->required()->inEnum(ReadmeUserRole::class),
        R::string('invalid_role')->notInEnum(ReadmeUserRole::class)
    )->getRules();

    expect($rules['role'][0])->toBe('string')
        ->and($rules['role'][1])->toBe('required')
        ->and($rules['role'][2])->toBeInstanceOf(Enum::class)
        ->and(Validator::make(['role' => 'admin'], $rules)->passes())->toBeTrue()
        ->and(Validator::make(['role' => 'guest'], $rules)->fails())->toBeTrue()
        ->and(Validator::make(['role' => 'admin', 'invalid_role' => 'editor'], $rules)->fails())->toBeTrue()
        ->and(Validator::make(['role' => 'admin', 'invalid_role' => 'guest'], $rules)->passes())->toBeTrue();
});

test('macros', function () {
    BaseRuleBuilder::macro('tcKimlikNo', function (?string $message = null) {
        return $this->regex('/^[1-9][0-9]{9}[02468]$/', $message);
    });

    $schema = RuleSchema::create(
        R::string('identity_number')->required()->tcKimlikNo('Invalid ID number.')
    );

    expect($schema->getRules())->toBe(['identity_number' => ['string', 'required', 'regex:/^[1-9][0-9]{9}[02468]$/']])
        ->and($schema->getMessages())->toBe(['identity_number.regex' => 'Invalid ID number.']);
});

test('file type groups', function () {
    $rules = RuleSchema::create(
        R::file('music_file')->audioOnly(),
        R::file('user_photo')->imageOnly(),
        R::file('cv_document')->documentOnly(),
        R::file('backup_file')->archiveOnly()
    )->getRules();

    expect($rules['cv_document'])->toContain('file')
        ->and(implode('|', $rules['cv_document']))->toContain('pdf', 'docx')
        ->and(implode('|', $rules['backup_file']))->toContain('zip')
        ->and(implode('|', $rules['user_photo']))->toContain('png')
        ->and(implode('|', $rules['music_file']))->toContain('mp3');
});

test('security helpers', function () {
    $schema = RuleSchema::create(
        R::string('display_name')->required()->alphaDashOrSpace(),
        R::string('user_comment')->required()->noHtml('HTML tags are not allowed.'),
        R::string('password')->required()->passwordSecurity(min: 10, mixedCase: true, symbols: true)
    );
    $rules = $schema->getRules();

    expect(Validator::make(['display_name' => 'Alpay K_1-x', 'user_comment' => 'hi', 'password' => 'Abcdefgh1!'], $rules)->passes())->toBeTrue()
        ->and(Validator::make(['display_name' => 'Alpay!', 'user_comment' => '<b>hi</b>', 'password' => 'short'], $rules)->errors()->keys())
        ->toBe(['display_name', 'user_comment', 'password'])
        ->and(Validator::make(['display_name' => 'a', 'user_comment' => '<b>x</b>', 'password' => 'Abcdefgh1!'], $rules, $schema->getMessages())->errors()->first('user_comment'))
        ->toBe('HTML tags are not allowed.');
});

test('database modifiers build a unique rule object', function () {
    $rules = RuleSchema::create(
        R::string('email')->required()->unique('users')->where('status', 'active')->whereNull('banned_at')
    )->getRules();

    expect((string) $rules['email'][2])->toStartWith('unique:users,email')
        ->toContain('status', 'active', 'banned_at', 'NULL');
});

test('conditional rules', function (bool $isPremium, string $max) {
    $rules = RuleSchema::create(
        R::string('bio')->nullable()
            ->when($isPremium, fn ($rule) => $rule->max(1000))
            ->unless($isPremium, fn ($rule) => $rule->max(100))
    )->getRules();

    expect($rules['bio'])->toBe(['string', 'nullable', $max]);
})->with([[true, 'max:1000'], [false, 'max:100']]);

test('custom rules and closures', function () {
    $rules = RuleSchema::create(
        R::string('identity_number')->required()->custom(
            fn ($attribute, $value, $fail) => str_starts_with($value, '0') ? $fail('Cannot start with 0.') : null
        )
    )->getRules();

    expect(Validator::make(['identity_number' => '0123'], $rules)->errors()->first('identity_number'))->toBe('Cannot start with 0.')
        ->and(Validator::make(['identity_number' => '1234'], $rules)->passes())->toBeTrue();
});

test('prepackaged schemas can be extended', function () {
    $rules = RuleSchema::create(
        R::login(),
        R::string('captcha_token')->required()
    )->getRules();

    expect($rules)->toHaveKeys(['email', 'password', 'remember', 'captcha_token'])
        ->and($rules['captcha_token'])->toBe(['string', 'required'])
        ->and(RuleSchema::login()->getRules())->toBe(R::login()->getRules());
});

test('direct value validation', function () {
    expect(R::string()->email()->fails('not-an-email'))->toBeTrue()
        ->and(R::string()->email()->passes('test@example.com'))->toBeTrue()
        ->and(R::string()->email()->validate('user@domain.com'))->toBe('user@domain.com');

    $profileRule = R::array()->children([
        R::string('name')->required(),
        R::string('email')->required()->email(),
    ]);

    expect($profileRule->passes(['name' => 'Alpay', 'email' => 'alpay@example.com']))->toBeTrue()
        ->and($profileRule->fails(['name' => 'Alpay', 'email' => 'nope']))->toBeTrue();

    R::string()->email()->validate('nope');
})->throws(ValidationException::class);

test('inline array validation', function () {
    $schema = RuleSchema::create(
        R::string('name')->required(),
        R::numeric('age')->required()->integer()->min(18)
    );

    expect($schema->validate(['name' => 'Alpay', 'age' => 25]))->toBe(['name' => 'Alpay', 'age' => 25]);

    $schema->validate(['name' => 'Alpay', 'age' => 12]);
})->throws(ValidationException::class);

test('multi-step schema picks rules by step', function () {
    request()->merge(['step' => 2]);

    $rules = MultiStepSchema::make('step')
        ->step(1, R::string('name')->required(), R::email())
        ->step(2, R::password())
        ->getRules();

    expect($rules)->toHaveKey('password')->not->toHaveKey('name');
});

test('sanitization and casting', function () {
    $validated = RuleSchema::create(
        R::string('name')->required()->trim()->lower(),
        R::numeric('age')->nullable()->default(18)->castToInt(),
        R::date('published_at')->castToCarbon(),
        R::array('tags')->each(R::string()->trim()->lower())
    )->validate([
        'name' => '  JOHN  ',
        'age' => null,
        'published_at' => '2026-06-21',
        'tags' => ['  PHP ', ' Laravel '],
    ]);

    expect($validated['name'])->toBe('john')
        ->and($validated['age'])->toBe(18)
        ->and($validated['published_at'])->toBeInstanceOf(Carbon::class)
        ->and($validated['tags'])->toBe(['php', 'laravel']);
});

test('alpha rules work without an argument and with ascii', function () {
    expect(R::string('f')->alpha()->alphaNumeric()->alphaDash()->getRule()['f'])->toBe(['string', 'alpha', 'alpha_num', 'alpha_dash'])
        ->and(R::string('f')->alphaAscii()->getRule()['f'])->toBe(['string', 'alpha:ascii']);
});

test('image and file shortcuts limit size to 2 MB instead of requiring exactly 2 MB', function () {
    expect(R::image()->getRule()['image'])->toBe(['image', 'max:2048'])
        ->and(DefaultRule::file()->getRule()['file'])->toBe(['file', 'max:2048']);
});

test('schema-level helpers: when, expect, existsMerge, bailed', function () {
    $schema = RuleSchema::create(
        R::string('name')->required(),
        R::string('nickname')->nullable(),
    )
        ->when(true, R::string('bio')->nullable())
        ->when(false, R::string('never')->required())
        ->existsMerge('name', R::string('surname')->required())
        ->existsMerge('missing', R::string('ghost')->required())
        ->expect(['nickname']);

    expect(array_keys($schema->getRules()))->toBe(['name', 'bio', 'surname'])
        ->and(RuleSchema::create(R::string('a')->required()->max(3))->bailed()->getRules()['a'])->toContain('bail');
});

test('schema-level helpers: HTTP method specific rules', function (string $method, array $keys) {
    request()->setMethod($method);

    $schema = RuleSchema::create(R::string('title')->required())
        ->postSchema(R::string('slug')->required())
        ->putSchema(R::string('put_only')->required())
        ->patchSchema(R::string('patch_only')->required())
        ->matchSchema(rules: R::string('put_or_patch')->required())
        ->deleteSchema(R::string('reason')->required());

    expect(array_keys($schema->getRules()))->toBe($keys);
})->with([
    'POST' => ['POST', ['title', 'slug']],
    'PUT' => ['PUT', ['title', 'put_only', 'put_or_patch']],
    'PATCH' => ['PATCH', ['title', 'patch_only', 'put_or_patch']],
    'DELETE' => ['DELETE', ['title', 'reason']],
]);

test('text shortcuts return a plain list of rules', function () {
    expect(R::text()->getRule()['text'])->toBe(['required', 'string', 'max:16000'])
        ->and(R::text(isRequired: false)->getRule()['text'])->toBe(['nullable', 'string', 'max:16000'])
        ->and(R::longText()->getRule()['long_text'])->toBe(['required', 'string', 'max:65000']);
});

test('intro, messages, raw rules and classic unique', function () {
    $schema = RuleSchema::create(
        R::string('email')->required()->email(rfcCheck: true, dnsCheck: true)->max(255),
        R::string('name')->required(message: 'Please enter your name.'),
    );

    expect($schema->getRules()['email'])->toBe(['string', 'required', 'email:rfc,dns', 'max:255'])
        ->and($schema->getRules()['name'])->toBe(['string', 'required'])
        ->and($schema->getMessages())->toBe(['name.required' => 'Please enter your name.'])
        ->and(Rule::make('code')->rule('alpha:ascii')->getRule()['code'])->toBe(['alpha:ascii'])
        ->and(Rule::make('email')->unique('users', 'email')->getRule()['email'])->toBe(['unique:users,email'])
        ->and((string) R::string('email')->unique('users', 'email', '5')->getRule()['email'][1])->toBe('unique:users,email,"5",id');
});

test('form request example schema', function () {
    $request = new class extends RuleSchemaRequest
    {
        public function ruleSchema(): RuleSchema
        {
            return RuleSchema::create(
                R::string('name')->required()->max(50)->trim(),
                R::string('email')->required()->email(message: 'Email is invalid.')->lower(),
                R::numeric('age')->nullable()->integer()->min(18)->default(18)->castToInt(),
                R::array('address')->required()->children([
                    R::string('city')->required(),
                    R::string('zip')->required()->regex('/^\d{5}$/'),
                ]),
            );
        }
    };

    $request->setContainer(app());
    $request->initialize(['name' => '  Alpay ', 'email' => 'ALPAY@Example.com', 'age' => null, 'address' => ['city' => 'Ankara', 'zip' => '06000']]);
    $request->validateResolved();

    expect($request->validated())->toBe([
        'name' => 'Alpay',
        'email' => 'alpay@example.com',
        'age' => 18,
        'address' => ['city' => 'Ankara', 'zip' => '06000'],
    ]);
});

/** The `// ...` comment lines of the README code block that contains $marker, without the slashes. */
function readmeComment(string $file, string $marker): string
{
    $readme = str_replace("\r\n", "\n", (string) file_get_contents(__DIR__.'/../../'.$file));
    preg_match_all('/```php\n(.*?)```/s', $readme, $blocks);
    $block = collect($blocks[1])->first(fn (string $code) => str_contains($code, $marker));
    expect($block)->not->toBeNull();

    preg_match_all('/^\/\/ ?(.*)$/m', (string) $block, $lines);

    return implode("\n", $lines[1]);
}

test('nested references and optional objects: shown rules match', function () {
    $rules = RuleSchema::create(
        R::array('choices')->each(R::array()->children([
            R::string('text')->required(),
            R::array('requirement')->nullable()->children([
                R::string('type')->required()->in(['stat', 'flag']),
                R::numeric('min')->requiredIf('type', ['stat']),
                R::string('hint')->requiredWith(['../text']),
                R::string('season')->requiredIf('/mode', ['story']),
            ]),
        ])),
    )->getRules();

    foreach (['README.en.md', 'README.tr.md'] as $file) {
        $shown = readmeComment($file, "R::string('season')->requiredIf('/mode', ['story'])");
        expect(eval('return '.preg_replace('/,\s*\]\s*$/', ']', $shown).';'))->toBe($rules);
    }
});

test('maps, keys and oneOf example', function () {
    $schema = RuleSchema::create(
        R::map('stats', R::numeric()->integer()->between(0, 100))->keys(R::string()->regex('/^[a-z_]+$/')),
        R::oneOf('title', R::string()->max(200), R::map(values: R::string())),
    );

    expect(Validator::make(['stats' => ['dikkat' => 40, 'odak' => 10], 'title' => ['tr' => 'a', 'en' => 'b']], $schema->getRules())->passes())->toBeTrue()
        ->and($schema->toTypeScript('T'))->toContain('stats?: Record<string, number>;')->toContain('title?: string | Record<string, string>;');
});

test('exclude_if union example: shown TypeScript matches', function () {
    $ts = RuleSchema::create(
        R::string('device_id')->required(),
        Rule::make('deleted')->boolean(),
        R::numeric('season_index')->required()->integer()->excludeIf('deleted', ['true']),
    )->toTypeScript('SyncSave');

    foreach (['README.en.md', 'README.tr.md'] as $file) {
        expect(readmeComment($file, "->toTypeScript('SyncSave')")."\n")->toBe($ts);
    }
});

test('Filament example: field rules, messages, repeater rules and key-value rows', function () {
    $title = R::string('title')->required(message: 'Başlık şart.')->max(200);
    $min = R::numeric('min')->requiredIf('type', ['stat']);
    $stats = R::map('stats', R::numeric()->between(0, 100))->keys(R::string()->regex('/^[a-z_]+$/'))->asRule('key_value');

    expect($title->fieldRules())->toBe(['string', 'required', 'max:200'])
        ->and($title->fieldMessages())->toBe(['required' => 'Başlık şart.'])
        ->and($min->fieldRules(['data.choices.3f2a', 'data', '']))->toBe(['numeric', 'required_if:data.choices.3f2a.type,stat'])
        ->and(Validator::make(['s' => [['key' => 'cesaret', 'value' => 50]]], ['s' => [$stats]])->passes())->toBeTrue();
});
