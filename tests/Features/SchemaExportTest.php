<?php

use Alpayklncrsln\RuleSchema\Enums\FileMime;
use Alpayklncrsln\RuleSchema\R;
use Alpayklncrsln\RuleSchema\Rule;
use Alpayklncrsln\RuleSchema\RuleSchema;
use App\Http\Requests\Exp\ExpOrderRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;

enum ExportStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
}

function exportSchema(): RuleSchema
{
    return RuleSchema::create(
        R::string('name')->required()->max(120)->label('Ürün adı'),
        R::numeric('price')->required()->decimal(0, 2)->min(0),
        R::numeric('qty')->required()->integer()->between(1, 5),
        Rule::make('active')->nullable()->boolean(),
        R::date('released_at')->nullable()->dateFormat('Y-m-d'),
        R::date('shown_at')->nullable()->dateFormat('d.m.Y'),
        R::array('tags')->nullable()->max(5)->each(R::string()->max(30)),
        R::array('address')->children([R::string('city')->required(), R::string('zip')->regex('/^\d{5}$/')]),
        R::string('status')->inEnum(ExportStatus::class),
        R::string('tc')->turkishIdentityNumber(),
        R::file('photo')->image()->max(2048),
        R::string('email')->required()->email(),
        R::string('password')->required()->confirmed()->min(8),
        R::string('secret')->prohibited(),
    );
}

test('JSON Schema export maps types, constraints, formats and required fields', function () {
    $json = exportSchema()->toJsonSchema('Product');

    expect($json['$schema'])->toBe('https://json-schema.org/draft/2020-12/schema')
        ->and($json['title'])->toBe('Product')
        ->and($json['required'])->toBe(['name', 'price', 'qty', 'address', 'email', 'password'])
        ->and($json['properties']['name'])->toBe(['title' => 'Ürün adı', 'type' => 'string', 'maxLength' => 120])
        ->and($json['properties']['price'])->toBe(['type' => 'number', 'minimum' => 0, 'multipleOf' => 0.01])
        ->and($json['properties']['qty'])->toBe(['type' => 'integer', 'minimum' => 1, 'maximum' => 5])
        ->and($json['properties']['active'])->toBe(['type' => ['boolean', 'null']])
        ->and($json['properties']['released_at'])->toBe(['type' => ['string', 'null'], 'format' => 'date'])
        ->and($json['properties']['shown_at']['format'] ?? null)->toBeNull()
        ->and($json['properties']['shown_at']['description'])->toContain('d.m.Y')
        ->and($json['properties']['tags'])->toBe(['type' => ['array', 'null'], 'items' => ['type' => 'string', 'maxLength' => 30], 'maxItems' => 5])
        ->and($json['properties']['address'])->toBe([
            'type' => 'object',
            'properties' => ['city' => ['type' => 'string'], 'zip' => ['type' => 'string', 'pattern' => '^\d{5}$']],
            'required' => ['city'],
        ])
        ->and($json['properties']['status'])->toBe(['type' => 'string', 'enum' => ['draft', 'published']])
        ->and($json['properties']['tc']['pattern'])->toBe('^[1-9][0-9]{10}$')
        ->and($json['properties']['photo'])->toBe(['type' => 'string', 'format' => 'binary', 'description' => 'An image. Max 2048 KB.'])
        ->and($json['properties']['email'])->toBe(['type' => 'string', 'format' => 'email'])
        ->and($json['properties'])->not->toHaveKey('secret');
});

test('OpenAPI export has no $schema and can keep the Laravel rules', function () {
    $openApi = exportSchema()->toOpenApiSchema('Product', withLaravelRules: true);

    expect($openApi)->not->toHaveKey('$schema')
        ->and($openApi['properties']['email']['x-laravel-rules'])->toBe(['string', 'required', 'email']);
});

test('TypeScript output marks optional, nullable, enum, nested and confirmed fields', function () {
    expect(exportSchema()->toTypeScript('ProductForm'))->toBe(<<<'TS'
        export interface ProductForm {
            /** Ürün adı */
            name: string;
            price: number;
            qty: number;
            active?: boolean | null;
            released_at?: string | null;
            shown_at?: string | null;
            tags?: string[] | null;
            address: {
                city: string;
                zip?: string;
            };
            status?: 'draft' | 'published';
            tc?: string;
            photo?: File;
            email: string;
            password: string;
            password_confirmation: string;
        }
        TS."\n");
});

test('fake data passes the schema it was generated from', function () {
    $schema = exportSchema();
    $data = $schema->fake();

    expect(Validator::make($data, $schema->getRules())->errors()->toArray())->toBe([])
        ->and($data)->not->toHaveKey('secret')
        ->and($data['password_confirmation'])->toBe($data['password'])
        ->and($schema->fake(['name' => 'Lamp', 'address.city' => 'İzmir']))->toMatchArray(['name' => 'Lamp'])
        ->and($schema->fake(['address.city' => 'İzmir'])['address']['city'])->toBe('İzmir');
});

test('fake data passes every rule of the README reference that can be satisfied on its own', function () {
    $readme = str_replace("\r\n", "\n", file_get_contents(__DIR__.'/../../README.en.md'));
    preg_match_all('/<summary><b>(.+?)<\/b>.*?<\/summary>(.*?)<\/details>/s', $readme, $sections, PREG_SET_ORDER);

    // These cannot pass in isolation: they contradict `required` or the builder type, refer to
    // another field, or need a database, DNS or an authenticated user.
    $unsatisfiable = [
        'boolean()', "same('password')", 'distinct()', 'distinctIgnoreCase()', "requiredArrayKeys(['id', 'name'])",
        'prohibited()', "prohibitedUnless('type', ['company'])", 'missing()', "missingUnless('type', 'member')",
        "exists('users', 'email')", "unique('users', 'email')", "unique('users', 'email', '5')",
        'email(rfcCheck: true, dnsCheck: true)', 'currentPassword()',
        "gt('min_price')", "gte('min_price')", "lt('max_price')", "lte('max_price')", "beforeDate('end_date')",
        "inArray('roles.*')",
    ];

    $failures = [];
    $checked = 0;

    foreach ($sections as [, $title, $body]) {
        $base = match (true) {
            str_contains($title, 'R::numeric()') => "R::numeric('f')",
            str_contains($title, 'R::date()') => "R::date('f')",
            str_contains($title, 'R::file()') => "R::file('f')",
            str_contains($title, 'R::array()') => "R::array('f')",
            str_contains($title, 'Rule::make()') => "Rule::make('f')",
            default => "R::string('f')",
        };

        preg_match_all('/^\| `->(.+?)` \|/m', $body, $calls);

        foreach ($calls[1] as $call) {
            $call = str_replace('\|', '|', $call);
            if (in_array($call, $unsatisfiable, true) && ! ($base === "R::array('f')" && $call === 'distinct()')) {
                continue;
            }

            $schema = RuleSchema::create(eval('use Alpayklncrsln\RuleSchema\R; use Alpayklncrsln\RuleSchema\Rule; use '.FileMime::class.'; return '.$base.'->required()->'.$call.';'));
            $errors = Validator::make($schema->fake(), $schema->getRules())->errors()->toArray();
            $checked++;

            if ($errors !== []) {
                $failures[] = "{$base}->{$call}: ".json_encode($errors);
            }
        }
    }

    expect($checked)->toBeGreaterThan(110)
        ->and($failures)->toBe([]);
});

test('fake data passes the presets', function (string $preset) {
    $schema = RuleSchema::{$preset}();
    // exists / unique need the database and email:dns a DNS lookup: leave those to the application.
    $rules = array_map(fn (array $rules) => array_values(array_map(
        fn ($rule) => $rule === 'email:dns' ? 'email' : $rule,
        array_filter($rules, fn ($rule) => ! is_string($rule) || ! str_starts_with($rule, 'exists:') && ! str_starts_with($rule, 'unique:'))
    )), $schema->getRules());

    expect(Validator::make($schema->fake(), $rules)->errors()->toArray())->toBe([]);
})->with(['login', 'register', 'resetPassword', 'updatePassword', 'contact', 'feedback']);

test('export, typescript and fake commands', function () {
    File::ensureDirectoryExists(app_path('Http/Requests/Exp'));
    File::put(app_path('Http/Requests/Exp/ExpOrderRequest.php'), <<<'PHP'
        <?php

        namespace App\Http\Requests\Exp;

        use Alpayklncrsln\RuleSchema\R;
        use Alpayklncrsln\RuleSchema\RuleSchema;
        use Alpayklncrsln\RuleSchema\RuleSchemaRequest;

        class ExpOrderRequest extends RuleSchemaRequest
        {
            public function ruleSchema(): RuleSchema
            {
                return RuleSchema::create(
                    R::string('customer')->required()->max(50),
                    R::array('items')->required()->min(1)->each(R::array()->children([
                        R::numeric('qty')->required()->integer()->min(1),
                    ])),
                );
            }
        }
        PHP);
    require_once app_path('Http/Requests/Exp/ExpOrderRequest.php');

    try {
        Artisan::call('rule-schema:export', ['target' => 'ExpOrderRequest']);
        $json = json_decode(Artisan::output(), true);
        expect($json['title'])->toBe('ExpOrderRequest')
            ->and($json['properties']['items']['items']['properties']['qty'])->toBe(['type' => 'integer', 'minimum' => 1]);

        Artisan::call('rule-schema:export');
        $document = json_decode(Artisan::output(), true);
        expect($document['openapi'])->toBe('3.1.0')
            ->and($document['components']['schemas'])->toHaveKey('ExpOrderRequest');

        $path = sys_get_temp_dir().'/rule-schema-'.uniqid().'.d.ts';
        $this->artisan('rule-schema:typescript', ['--output' => $path])->assertSuccessful();
        expect(File::get($path))->toContain('export interface ExpOrderRequest')->toContain('items: Array<{');
        File::delete($path);

        Artisan::call('rule-schema:fake', ['target' => 'ExpOrderRequest']);
        $fake = json_decode(Artisan::output(), true);
        expect(Validator::make($fake, (new ExpOrderRequest)->rules())->passes())->toBeTrue();

        $this->artisan('rule-schema:export', ['target' => 'ExpOrderRequest', '--format' => 'yaml'])->assertFailed();
        $this->artisan('rule-schema:fake', ['target' => 'Nope'])->assertFailed();
    } finally {
        File::deleteDirectory(app_path('Http/Requests/Exp'));
    }
});
