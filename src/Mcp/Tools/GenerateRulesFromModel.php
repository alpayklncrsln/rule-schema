<?php

namespace Alpayklncrsln\RuleSchema\Mcp\Tools;

use Alpayklncrsln\RuleSchema\Support\ModelRuleGenerator;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Throwable;

#[IsReadOnly]
class GenerateRulesFromModel extends Tool
{
    protected string $description = 'Draft a RuleSchema from an Eloquent model\'s database columns (types, nullability, string length, fillable). Writes no files; refine the result (unique, exists, enums, sanitizers) before using it.';

    public function handle(Request $request, ModelRuleGenerator $generator): Response
    {
        $validated = $request->validate(['model' => ['required', 'string']]);

        $model = ltrim($validated['model'], '\\');
        if (! Str::contains($model, '\\')) {
            $model = 'App\\Models\\'.$model;
        }

        try {
            return Response::json(['model' => $model, 'code' => $generator->schemaCode($model)]);
        } catch (Throwable $e) {
            return Response::error($e->getMessage());
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'model' => $schema->string()
                ->description('Model class, e.g. Product or App\\Models\\Product.')
                ->required(),
        ];
    }
}
