<?php

namespace Alpayklncrsln\RuleSchema\Mcp\Tools;

use Alpayklncrsln\RuleSchema\Support\JsonSchemaExporter;
use Alpayklncrsln\RuleSchema\Support\SchemaInspector;
use Alpayklncrsln\RuleSchema\Support\TypeScriptGenerator;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Throwable;

#[IsReadOnly]
class ExportJsonSchema extends Tool
{
    protected string $description = 'Export a RuleSchemaRequest (or preset) as JSON Schema, an OpenAPI 3.1 schema object or a TypeScript interface, e.g. to document an API or type a frontend form.';

    public function handle(Request $request, SchemaInspector $inspector, TypeScriptGenerator $typescript): Response
    {
        $validated = $request->validate([
            'target' => ['required', 'string'],
            'format' => ['nullable', 'in:json-schema,openapi,typescript'],
            'method' => ['nullable', 'string', 'in:GET,POST,PUT,PATCH,DELETE,get,post,put,patch,delete'],
        ]);

        try {
            $schema = $inspector->resolve($validated['target'], $validated['method'] ?? 'POST');
            $name = str_starts_with($validated['target'], 'preset:') ? ucfirst(substr($validated['target'], 7)).'Data' : class_basename($inspector->findClass($validated['target']));
        } catch (Throwable $e) {
            return Response::error($e->getMessage());
        }

        return match ($validated['format'] ?? 'json-schema') {
            'typescript' => Response::text($typescript->interface($name, $schema)),
            'openapi' => Response::json((new JsonSchemaExporter(withLaravelRules: true))->openApiSchema($schema, $name)),
            default => Response::json((new JsonSchemaExporter(withLaravelRules: true))->jsonSchema($schema, $name)),
        };
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'target' => $schema->string()->description('Request class (e.g. StoreProductRequest) or a preset (e.g. preset:register).')->required(),
            'format' => $schema->string()->description('json-schema (default), openapi or typescript.'),
            'method' => $schema->string()->description('HTTP method used to resolve method-specific rules. Defaults to POST.'),
        ];
    }
}
