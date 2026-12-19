<?php

namespace Alpayklncrsln\RuleSchema\Mcp\Tools;

use Alpayklncrsln\RuleSchema\Support\SchemaInspector;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Throwable;

#[IsReadOnly]
class ValidateData extends Tool
{
    protected string $description = 'Validate a JSON payload against a RuleSchemaRequest (or preset) without an HTTP request. Returns the validation errors, or the validated data after sanitizers (trim, castToInt, default, ...) ran. Database rules (exists, unique) query the configured database.';

    public function handle(Request $request, SchemaInspector $inspector): Response
    {
        $validated = $request->validate([
            'target' => ['required', 'string'],
            'data' => ['present', 'array'],
            'method' => ['nullable', 'string', 'in:GET,POST,PUT,PATCH,DELETE,get,post,put,patch,delete'],
        ]);

        try {
            $result = $inspector->validate($validated['target'], $validated['data'], $validated['method'] ?? 'POST');
        } catch (Throwable $e) {
            return Response::error($e->getMessage());
        }

        return Response::json($result);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'target' => $schema->string()
                ->description('Request class (e.g. StoreProductRequest) or a preset (e.g. preset:register).')
                ->required(),
            'data' => $schema->object()
                ->description('The input to validate, as it would arrive in the request body.')
                ->required(),
            'method' => $schema->string()
                ->description('HTTP method used to resolve method-specific rules. Defaults to POST.'),
        ];
    }
}
