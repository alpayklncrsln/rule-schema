<?php

namespace Alpayklncrsln\RuleSchema\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class RuleSchemaCommand extends Command
{
    protected $signature = 'make:rule-schema {name} {--m}';

    protected $description = 'RuleSchema request creation';

    public function handle(): int
    {
        $stubPath = __DIR__.'/../stubs/rule-schema.stub';
        $name = str_replace('/', '\\', $this->argument('name'));
        $namespace = 'App\\Http\\Requests'.(Str::beforeLast($name, '\\') != $name ? '\\'.trim(Str::after($name, '\\'), '\\') : '');
        $targetPath = base_path('app/Http/Requests/'.str_replace(['\\', '/'], '/', $name).(! Str::contains($name, 'Request') ? 'Request' : '').'.php');

        if (File::exists($targetPath)) {
            $this->error("Request already exists: {$targetPath}");

            return self::FAILURE;
        }
        $name = Str::afterLast($name, '\\');

        if (! File::exists($stubPath)) {
            $this->error("Stub not found: {$stubPath}");

            return self::FAILURE;
        }

        $rules = '';

        if ($this->option('m')) {
            $modelClass = "App\\Models\\{$name}";
            if (! class_exists($modelClass)) {
                $this->error("Model not found: {$modelClass}");

                return self::FAILURE;
            }

            $model = new $modelClass;
            $table = $model->getTable();
            $schema = $model->getConnection()->getSchemaBuilder();

            if (! $schema->hasTable($table)) {
                $this->error("Table not found: {$table}");

                return self::FAILURE;
            }

            $fillable = $model->getFillable();

            foreach ($schema->getColumns($table) as $column) {
                $columnName = $column['name'];
                if (in_array($columnName, ['id', 'created_at', 'updated_at', 'deleted_at'])
                    || ($fillable !== [] && ! in_array($columnName, $fillable))) {
                    continue;
                }

                $rules .= "            {$this->columnRule($column)},\n";
            }
        }

        $stubContent = File::get($stubPath);
        $stubContent = str_replace(
            ['{{namespace}}', '{{class}}', '{{content}}'],
            [$namespace, $name.($this->option('m') || ! Str::contains($name, 'Request') ? 'Request' : ''), rtrim($rules, ",\n")],
            $stubContent
        );

        File::ensureDirectoryExists(dirname($targetPath));
        File::put($targetPath, $stubContent);
        $this->info("Request class created: {$targetPath}");

        return self::SUCCESS;
    }

    /**
     * @param  array{name: string, type_name: string, type: string, nullable: bool}  $column
     */
    private function columnRule(array $column): string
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
