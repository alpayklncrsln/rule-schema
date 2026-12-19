<?php

namespace Alpayklncrsln\RuleSchema\Commands;

use Alpayklncrsln\RuleSchema\Support\SchemaInspector;
use Alpayklncrsln\RuleSchema\Support\TypeScriptGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;

class TypeScriptCommand extends Command
{
    protected $signature = 'rule-schema:typescript
        {targets?* : Request classes or presets; every RuleSchemaRequest when omitted}
        {--method=POST : HTTP method used for postSchema(), putSchema(), ...}
        {--output=resources/js/types/rule-schema.d.ts : File to write; use - to print}';

    protected $description = 'Generate TypeScript types from RuleSchema requests';

    public function handle(SchemaInspector $inspector, TypeScriptGenerator $generator): int
    {
        $targets = $this->argument('targets') ?: $inspector->discover();
        $schemas = [];

        try {
            foreach ($targets as $target) {
                $name = str_starts_with($target, 'preset:')
                    ? ucfirst(substr($target, 7)).'Data'
                    : class_basename($inspector->findClass($target));

                $schemas[$name] = $inspector->resolve($target, (string) $this->option('method'));
            }
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($schemas === []) {
            $this->warn('No RuleSchemaRequest found in app/Http/Requests.');

            return self::SUCCESS;
        }

        $typescript = $generator->file($schemas);
        $output = (string) $this->option('output');

        if ($output === '-') {
            $this->line($typescript);

            return self::SUCCESS;
        }

        $path = str_starts_with($output, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $output) ? $output : base_path($output);
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $typescript);
        $this->info('Generated '.count($schemas)." type(s) in {$output}");

        return self::SUCCESS;
    }
}
