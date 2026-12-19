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
class ShowRules extends Tool
{
    protected string $description = 'Show the exact Laravel validation rules and custom messages a RuleSchemaRequest (or preset) compiles to, for a given HTTP method.';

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
            'rules' => self::printable($schema->getRules()),
            'messages' => $schema->getMessages(),
        ]);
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

    /**
     * @param  array<string, array<int, mixed>>  $rules
     * @return array<string, array<int, string>>
     */
    public static function printable(array $rules): array
    {
        return array_map(fn (array $fieldRules): array => array_map(
            fn (mixed $rule): string => match (true) {
                is_string($rule) => $rule,
                $rule instanceof \Stringable => (string) $rule,
                $rule instanceof \Closure => 'Closure',
                default => $rule::class,
            },
            $fieldRules
        ), $rules);
    }
}
