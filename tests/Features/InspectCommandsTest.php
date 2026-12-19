<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    File::ensureDirectoryExists(app_path('Http/Requests/Cmd'));
    File::put(app_path('Http/Requests/Cmd/CmdProductRequest.php'), <<<'PHP'
        <?php

        namespace App\Http\Requests\Cmd;

        use Alpayklncrsln\RuleSchema\R;
        use Alpayklncrsln\RuleSchema\RuleSchema;
        use Alpayklncrsln\RuleSchema\RuleSchemaRequest;

        class CmdProductRequest extends RuleSchemaRequest
        {
            public function ruleSchema(): RuleSchema
            {
                return RuleSchema::create(
                    R::string('name')->required()->max(120, 'Too long.')->label('Ürün adı'),
                )->putSchema(R::string('sku')->required());
            }
        }
        PHP);
    File::put(app_path('Http/Requests/Cmd/LegacyRequest.php'), <<<'PHP'
        <?php

        namespace App\Http\Requests\Cmd;

        use Illuminate\Foundation\Http\FormRequest;

        class LegacyRequest extends FormRequest
        {
            public function rules(): array
            {
                return [
                    'title' => 'required|string|max:120',
                    'price' => ['required', 'numeric', 'decimal:0,2'],
                    'legacy' => 'required|my_rule:1',
                ];
            }

            public function attributes(): array
            {
                return ['title' => 'Başlık'];
            }

            public function messages(): array
            {
                return ['title.max' => 'Başlık çok uzun.'];
            }
        }
        PHP);
    require_once app_path('Http/Requests/Cmd/CmdProductRequest.php');
    require_once app_path('Http/Requests/Cmd/LegacyRequest.php');
});

afterEach(fn () => File::deleteDirectory(app_path('Http/Requests/Cmd')));

test('rule-schema:show prints rules, labels and messages', function () {
    $this->artisan('rule-schema:show', ['target' => 'CmdProductRequest'])
        ->expectsTable(['Field', 'Rules', 'Label'], [['name', 'string|required|max:120', 'Ürün adı']])
        ->expectsTable(['Message key', 'Message'], [['name.max', 'Too long.']])
        ->assertSuccessful();
});

test('rule-schema:show resolves method-specific rules and prints JSON', function () {
    Artisan::call('rule-schema:show', ['target' => 'CmdProductRequest', '--method' => 'PUT', '--json' => true]);
    $json = json_decode(Artisan::output(), true);

    expect($json['rules'])->toHaveKeys(['name', 'sku'])
        ->and($json['labels'])->toBe(['name' => 'Ürün adı']);

    Artisan::call('rule-schema:show', ['target' => 'preset:login', '--json' => true]);
    expect(json_decode(Artisan::output(), true)['rules'])->toHaveKeys(['email', 'password', 'remember']);
});

test('rule-schema:show lists requests and reports unknown targets', function () {
    Artisan::call('rule-schema:show');
    expect(Artisan::output())->toContain('App\Http\Requests\Cmd\CmdProductRequest')->toContain('name');

    $this->artisan('rule-schema:show', ['target' => 'Nope'])->assertFailed();
});

test('rule-schema:convert converts a classic FormRequest', function () {
    Artisan::call('rule-schema:convert', ['source' => 'Cmd\LegacyRequest']);
    $output = Artisan::output();

    expect($output)
        ->toContain("R::string('title')")
        ->toContain('->max(120)')
        ->toContain("->label('Başlık')")
        ->toContain("R::numeric('price')")
        ->toContain("->rule('my_rule:1')")
        ->toContain('[legacy] kept as raw rule: my_rule:1')
        ->toContain('title.max: Başlık çok uzun.');
});

test('rule-schema:convert converts JSON and rejects bad input', function () {
    Artisan::call('rule-schema:convert', ['source' => '{"email": "required|email|max:255"}']);
    expect(Artisan::output())->toContain("Rule::make('email')")->toContain('->email()');

    $this->artisan('rule-schema:convert', ['source' => '{}'])->assertFailed();
    $this->artisan('rule-schema:convert', ['source' => 'MissingRequest'])->assertFailed();
    $this->artisan('rule-schema:convert', ['source' => 'Cmd\CmdProductRequest'])->assertSuccessful();
});
