<?php

namespace Alpayklncrsln\RuleSchema\Mcp\Tools;

use Alpayklncrsln\RuleSchema\Support\RuleStringConverter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ConvertRules extends Tool
{
    protected string $description = 'Convert classic Laravel rules ({"email": "required|email|max:255"} or arrays of rule strings) into RuleSchema builder code. Each method is verified to compile back to the original rule; anything that cannot be converted exactly is kept as ->rule(...).';

    public function handle(Request $request, RuleStringConverter $converter): Response
    {
        $request->validate([
            'rules' => ['required', 'array', 'min:1'],
            'rules.*' => ['required'],
        ]);

        // Read the input itself: validated() reorders keys that have a wildcard rule.
        $result = $converter->convert($request->get('rules'));

        return Response::json([
            'code' => $result['code'],
            'imports' => [
                'use Alpayklncrsln\\RuleSchema\\R;',
                'use Alpayklncrsln\\RuleSchema\\Rule;',
                'use Alpayklncrsln\\RuleSchema\\RuleSchema;',
            ],
            'kept_as_raw_rule' => array_filter(array_map(fn (array $field): array => $field['raw'], $result['fields'])),
            'not_converted' => array_keys(array_filter($result['fields'], fn (array $field): bool => ! $field['exact'])),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'rules' => $schema->object()
                ->description('Field name => rule string ("required|string|max:255") or array of rule strings, exactly as in a FormRequest rules() method.')
                ->required(),
        ];
    }
}
