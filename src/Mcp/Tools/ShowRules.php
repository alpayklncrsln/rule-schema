<?php

namespace Alpayklncrsln\RuleSchema\Mcp\Tools;

use Alpayklncrsln\RuleSchema\Commands\ShowRulesCommand;
use Alpayklncrsln\RuleSchema\Support\SchemaInspector;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Throwable;

#[IsReadOnly]
class ShowRules extends Tool
{
    protected string $description = 'Show the exact Laravel validation rules and custom messages a RuleSchemaRequest (or preset) compiles to (with custom messages and field labels), for a given HTTP method.';

    public function handle(Request $request, SchemaInspector $inspector): Response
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

        return Response::json([
            'rules' => ShowRulesCommand::printable($schema->getRules()),
            'messages' => $schema->getMessages(),
            'labels' => $schema->getAttributes(),
        ]);
    }

    /**
     * @deprecated since 2.3, use ShowRulesCommand::printable(). Kept for code written against 2.2.
     *
     * @param  array<string, array<int, mixed>>  $rules
     * @return array<string, array<int, string>>
     */
    public static function printable(array $rules): array
    {
        return ShowRulesCommand::printable($rules);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'target' => $schema->string()
                ->description('Request class (e.g. StoreProductRequest or App\\Http\\Requests\\StoreProductRequest) or a preset (e.g. preset:login).')
                ->required(),
            'method' => $schema->string()
                ->description('HTTP method to resolve method-specific rules (postSchema, putSchema, ...). Defaults to POST.'),
        ];
    }
}
