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
class ListSchemas extends Tool
{
    protected string $description = 'List every RuleSchemaRequest in app/Http/Requests with its fields, plus the ready-made presets (preset:login, preset:register, ...).';

    public function handle(Request $request, SchemaInspector $inspector): Response
    {
        $requests = [];

        foreach ($inspector->discover() as $class) {
            try {
                $requests[$class] = array_keys($inspector->resolve($class)->getRules());
            } catch (Throwable $e) {
                $requests[$class] = 'Could not be resolved outside an HTTP request: '.$e->getMessage();
            }
        }

        return Response::json([
            'requests' => $requests,
            'presets' => array_map(fn (string $preset): string => "preset:{$preset}", SchemaInspector::PRESETS),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
