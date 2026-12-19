<?php

use Alpayklncrsln\RuleSchema\Mcp\RuleSchemaServer;
use Alpayklncrsln\RuleSchema\Mcp\Tools\ConvertRules;
use Alpayklncrsln\RuleSchema\Mcp\Tools\ExportJsonSchema;
use Alpayklncrsln\RuleSchema\Mcp\Tools\FakeData;
use Alpayklncrsln\RuleSchema\Mcp\Tools\GenerateRulesFromModel;
use Alpayklncrsln\RuleSchema\Mcp\Tools\ListSchemas;
use Alpayklncrsln\RuleSchema\Mcp\Tools\ShowRules;
use Alpayklncrsln\RuleSchema\Mcp\Tools\ValidateData;
use Alpayklncrsln\RuleSchema\RuleSchemaServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Laravel\Mcp\Server\Registrar;

beforeEach(function () {
    if (! class_exists(RuleSchemaServer::class) || ! class_exists(Registrar::class)) {
        $this->markTestSkipped('laravel/mcp is not installed.');
    }

    File::ensureDirectoryExists(app_path('Http/Requests/Shop'));
    File::put(app_path('Http/Requests/Shop/McpProductRequest.php'), <<<'PHP'
        <?php

        namespace App\Http\Requests\Shop;

        use Alpayklncrsln\RuleSchema\R;
        use Alpayklncrsln\RuleSchema\RuleSchema;
        use Alpayklncrsln\RuleSchema\RuleSchemaRequest;

        class McpProductRequest extends RuleSchemaRequest
        {
            public function ruleSchema(): RuleSchema
            {
                return RuleSchema::create(
                    R::string('name')->required()->max(120, 'Name is too long.')->trim(),
                    R::numeric('stock')->required()->integer()->min(0)->castToInt(),
                )->putSchema(
                    R::string('sku')->required()->size(8),
                );
            }
        }
        PHP);
    require_once app_path('Http/Requests/Shop/McpProductRequest.php');
});

afterEach(function () {
    File::deleteDirectory(app_path('Http/Requests/Shop'));
});

test('the server is registered as a local MCP server with read-only tools', function () {
    expect(app(Registrar::class)->getLocalServer('rule-schema'))->not->toBeNull();

    RuleSchemaServer::tools()->assertRegistered([
        ListSchemas::class, ShowRules::class, ValidateData::class, ConvertRules::class, GenerateRulesFromModel::class,
        ExportJsonSchema::class, FakeData::class,
    ]);

    foreach ([new ListSchemas, new ShowRules, new ValidateData, new ConvertRules, new GenerateRulesFromModel, new ExportJsonSchema, new FakeData] as $tool) {
        expect($tool->toArray()['annotations']['readOnlyHint'] ?? null)->toBeTrue();
    }
});

test('the server is not registered when disabled in the config', function () {
    config()->set('rule-schema.mcp.enabled', false);
    $this->app->instance(Registrar::class, new Registrar);
    (new RuleSchemaServiceProvider($this->app))->packageBooted();

    expect(app(Registrar::class)->getLocalServer('rule-schema'))->toBeNull();
});

test('list-schemas finds the application requests and presets', function () {
    RuleSchemaServer::tool(ListSchemas::class)
        ->assertOk()
        ->assertSee(['App\\\\Http\\\\Requests\\\\Shop\\\\McpProductRequest', '"name"', '"stock"', 'preset:login']);
});

test('show-rules returns the compiled rules and messages for each HTTP method', function () {
    RuleSchemaServer::tool(ShowRules::class, ['target' => 'McpProductRequest'])
        ->assertOk()
        ->assertSee(['"string"', '"max:120"', 'Name is too long.'])
        ->assertDontSee('size:8');

    RuleSchemaServer::tool(ShowRules::class, ['target' => 'McpProductRequest', 'method' => 'PUT'])
        ->assertOk()
        ->assertSee('size:8');

    RuleSchemaServer::tool(ShowRules::class, ['target' => 'preset:resetPassword'])
        ->assertOk()
        ->assertSee(['"token"', 'exists:users,email']);
});

test('show-rules reports unknown targets as tool errors', function () {
    RuleSchemaServer::tool(ShowRules::class, ['target' => 'MissingRequest'])
        ->assertHasErrors(['No RuleSchemaRequest named [MissingRequest]']);

    RuleSchemaServer::tool(ShowRules::class, ['target' => 'preset:nope'])
        ->assertHasErrors(['Unknown preset [nope]']);
});

test('validate-data returns errors or sanitized data', function () {
    RuleSchemaServer::tool(ValidateData::class, [
        'target' => 'McpProductRequest',
        'data' => ['name' => '  Lamp  ', 'stock' => '7'],
    ])->assertOk()->assertSee(['"passes":true', '"name":"Lamp"', '"stock":7']);

    RuleSchemaServer::tool(ValidateData::class, [
        'target' => 'McpProductRequest',
        'data' => ['stock' => -1],
    ])->assertOk()->assertSee(['"passes":false', 'The name field is required.', 'stock']);

    RuleSchemaServer::tool(ValidateData::class, [
        'target' => 'McpProductRequest',
        'data' => ['name' => 'Lamp', 'stock' => 1],
        'method' => 'PUT',
    ])->assertOk()->assertSee(['"passes":false', 'sku']);
});

test('convert-rules turns classic rules into verified builder code', function () {
    RuleSchemaServer::tool(ConvertRules::class, ['rules' => [
        'name' => 'required|string|max:255',
        'status' => ['required', 'in:draft,published'],
        'legacy' => 'required|some_custom_rule:1',
    ]])
        ->assertOk()
        ->assertSee([
            "R::string('name')",
            '->max(255)',
            "->in(['draft', 'published'])",
            "->rule('some_custom_rule:1')",
            '"kept_as_raw_rule"',
        ]);
});

test('convert-rules keeps the field order of the input', function () {
    $response = RuleSchemaServer::tool(ConvertRules::class, ['rules' => [
        'title' => 'required|string', 'price' => ['required', 'numeric'], 'status' => 'in:a,b',
    ]]);

    $response->assertOk();
    $text = json_encode((fn () => $this->response)->call($response));

    expect(strpos($text, "R::string('title')"))->toBeLessThan(strpos($text, "R::numeric('price')"))
        ->and(strpos($text, "R::numeric('price')"))->toBeLessThan(strpos($text, "Rule::make('status')"));
});

test('generate-rules-from-model drafts rules from the table', function () {
    Schema::create('mcp_widgets', function (Blueprint $t) {
        $t->id();
        $t->string('title');
        $t->integer('qty');
        $t->timestamps();
    });

    if (! class_exists('App\Models\McpWidget')) {
        eval('namespace App\Models; class McpWidget extends \Illuminate\Database\Eloquent\Model { protected $table = "mcp_widgets"; }');
    }

    RuleSchemaServer::tool(GenerateRulesFromModel::class, ['model' => 'McpWidget'])
        ->assertOk()
        ->assertSee(["Rule::make('title')->required()->string()", "Rule::make('qty')->required()->integer()"])
        ->assertDontSee('created_at');

    RuleSchemaServer::tool(GenerateRulesFromModel::class, ['model' => 'Nope'])
        ->assertHasErrors(['Model not found: App\\Models\\Nope']);
});

test('export-json-schema returns JSON Schema, OpenAPI and TypeScript', function () {
    RuleSchemaServer::tool(ExportJsonSchema::class, ['target' => 'McpProductRequest'])
        ->assertOk()
        ->assertSee(['json-schema.org/draft/2020-12', '"maxLength":120', '"required":["name","stock"]']);

    RuleSchemaServer::tool(ExportJsonSchema::class, ['target' => 'McpProductRequest', 'format' => 'openapi'])
        ->assertOk()
        ->assertDontSee('json-schema.org');

    RuleSchemaServer::tool(ExportJsonSchema::class, ['target' => 'McpProductRequest', 'format' => 'typescript'])
        ->assertOk()
        ->assertSee(['export interface McpProductRequest', 'name: string;', 'stock: number;']);
});

test('fake-data returns data that passes the request', function () {
    RuleSchemaServer::tool(FakeData::class, ['target' => 'McpProductRequest'])
        ->assertOk()
        ->assertSee(['"name":', '"stock":']);

    RuleSchemaServer::tool(FakeData::class, ['target' => 'Nope'])->assertHasErrors();
});
