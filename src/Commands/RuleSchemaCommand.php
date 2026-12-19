<?php

namespace Alpayklncrsln\RuleSchema\Commands;

use Alpayklncrsln\RuleSchema\Support\ModelRuleGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;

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

            try {
                $lines = (new ModelRuleGenerator)->lines($modelClass);
            } catch (InvalidArgumentException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }

            foreach ($lines as $line) {
                $rules .= "            {$line},\n";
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
}
