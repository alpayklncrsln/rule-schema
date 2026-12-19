<?php

namespace Alpayklncrsln\RuleSchema\Support;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Builds rule definitions from a model's database columns.
 *
 * Used by `make:rule-schema --m` and by the MCP `generate-rules-from-model` tool.
 */
class ModelRuleGenerator
{
    /** @var array<int, string> */
    protected array $ignoredColumns = ['id', 'created_at', 'updated_at', 'deleted_at'];

    /**
     * @param  class-string<Model>|Model  $model
     * @return array<int, string> one `Rule::make(...)` expression per column
     */
    public function lines(string|Model $model): array
    {
        if (is_string($model)) {
            if (! class_exists($model) || ! is_subclass_of($model, Model::class)) {
                throw new InvalidArgumentException("Model not found: {$model}");
            }

            $model = new $model;
        }

        $table = $model->getTable();
        $schema = $model->getConnection()->getSchemaBuilder();

        if (! $schema->hasTable($table)) {
            throw new InvalidArgumentException("Table not found: {$table}");
        }

        $fillable = $model->getFillable();
        $lines = [];

        foreach ($schema->getColumns($table) as $column) {
            $name = $column['name'];

            if (in_array($name, $this->ignoredColumns, true)
                || ($fillable !== [] && ! in_array($name, $fillable, true))) {
                continue;
            }

            $lines[] = $this->columnRule($column);
        }

        return $lines;
    }

    /**
     * @param  class-string<Model>|Model  $model
     */
    public function schemaCode(string|Model $model): string
    {
        $lines = array_map(fn (string $line): string => '    '.$line, $this->lines($model));

        return "RuleSchema::create([\n".implode(",\n", $lines)."\n]);";
    }

    /**
     * @param  array{name: string, type_name: string, type: string, nullable: bool}  $column
     */
    public function columnRule(array $column): string
    {
        $name = $column['name'];
        $typeName = strtolower($column['type_name']);
        $type = strtolower($column['type']);

        $rule = "Rule::make('{$name}')".($column['nullable'] ? '->nullable()' : '->required()');

        $rule .= match (true) {
            in_array($typeName, ['bool', 'boolean']) || $type === 'tinyint(1)' => '->boolean()',
            str_contains($typeName, 'int') => '->integer()',
            (bool) preg_match('/decimal|numeric|double|float|real|money/', $typeName) => '->numeric()',
            (bool) preg_match('/char|text|string|uuid/', $typeName) => '->string()'.(preg_match('/\((\d+)\)/', $type, $m) ? "->max({$m[1]})" : ''),
            (bool) preg_match('/date|time/', $typeName) => '->date()',
            str_contains($typeName, 'json') => '->array()',
            default => '',
        };

        return $rule.match ($name) {
            'email' => '->email()',
            'url' => '->url()',
            default => '',
        };
    }
}
