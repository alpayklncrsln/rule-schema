<?php

namespace Alpayklncrsln\RuleSchema\Mcp\Tools;

use Alpayklncrsln\RuleSchema\Commands\FakeDataCommand;
use Alpayklncrsln\RuleSchema\Support\FakeDataGenerator;
use Alpayklncrsln\RuleSchema\Support\SchemaInspector;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Throwable;

#[IsReadOnly]
class FakeData extends Tool
{
    protected string $description = 'Generate example data that passes a RuleSchemaRequest (or preset): useful for writing tests, seeders and API examples. Values for exists / unique rules depend on the database and must be adjusted.';

    public function handle(Request $request, SchemaInspector $inspector, FakeDataGenerator $generator): Response
    {
        $validated = $request->validate([
            'target' => ['required', 'string'],
            'method' => ['nullable', 'string', 'in:GET,POST,PUT,PATCH,DELETE,get,post,put,patch,delete'],
        ]);

        try {
            $schema = $inspector->resolve($validated['target'], $validated['method'] ?? 'POST');
        } catch (Throwable $e) {
            return Response::error($e->getMessage());
        }

        return Response::json(FakeDataCommand::printable($generator->generate($schema)));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'target' => $schema->string()->description('Request class (e.g. StoreProductRequest) or a preset (e.g. preset:register).')->required(),
            'method' => $schema->string()->description('HTTP method used to resolve method-specific rules. Defaults to POST.'),
        ];
    }
}
