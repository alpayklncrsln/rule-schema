<?php

namespace Alpayklncrsln\RuleSchema\Mcp;

use Alpayklncrsln\RuleSchema\Mcp\Tools\ConvertRules;
use Alpayklncrsln\RuleSchema\Mcp\Tools\ExportJsonSchema;
use Alpayklncrsln\RuleSchema\Mcp\Tools\FakeData;
use Alpayklncrsln\RuleSchema\Mcp\Tools\GenerateRulesFromModel;
use Alpayklncrsln\RuleSchema\Mcp\Tools\ListSchemas;
use Alpayklncrsln\RuleSchema\Mcp\Tools\ShowRules;
use Alpayklncrsln\RuleSchema\Mcp\Tools\ValidateData;
use Laravel\Mcp\Server;

class RuleSchemaServer extends Server
{
    protected string $name = 'Rule Schema';

    protected string $version = '1.0.0';

    protected string $instructions = <<<'MARKDOWN'
        Tools for the alpayklncrsln/rule-schema Laravel package: fluent, typed validation schemas.

        - Call `list-schemas` to see every RuleSchemaRequest in the application.
        - Call `show-rules` before changing a request, to see the exact Laravel rules it compiles to.
        - Call `validate-data` to check a payload against a request or preset without making an HTTP request.
        - Call `convert-rules` to turn classic `'required|string|max:255'` rules into RuleSchema code; never hand-convert.
        - Call `generate-rules-from-model` to draft a schema from a model's database columns.
        - Call `export-json-schema` for JSON Schema, OpenAPI or TypeScript types of a request.
        - Call `fake-data` for example input that passes a request, e.g. when writing tests.

        Prefer typed builders (`R::string()`, `R::numeric()`, `R::date()`, `R::file()`, `R::array()`) over `Rule::make()` in new code.
        MARKDOWN;

    protected array $tools = [
        ListSchemas::class,
        ShowRules::class,
        ValidateData::class,
        ConvertRules::class,
        GenerateRulesFromModel::class,
        ExportJsonSchema::class,
        FakeData::class,
    ];
}
