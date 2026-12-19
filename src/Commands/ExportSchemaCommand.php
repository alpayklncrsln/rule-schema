<?php

namespace Alpayklncrsln\RuleSchema\Commands;

use Alpayklncrsln\RuleSchema\Support\JsonSchemaExporter;
use Alpayklncrsln\RuleSchema\Support\SchemaInspector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;

class ExportSchemaCommand extends Command
{
    protected $signature = 'rule-schema:export
        {target? : Request class or preset:<name>; exports every RuleSchemaRequest as an OpenAPI document when omitted}
        {--format=json-schema : json-schema or openapi}
        {--method=POST : HTTP method used for postSchema(), putSchema(), ...}
        {--with-rules : Keep the original Laravel rules in x-laravel-rules}
        {--output= : Write to this file instead of printing}';

    protected $description = 'Export RuleSchema requests as JSON Schema or OpenAPI';

    public function handle(SchemaInspector $inspector): int
    {
        $exporter = new JsonSchemaExporter(withLaravelRules: (bool) $this->option('with-rules'));
        $method = (string) $this->option('method');
        $target = $this->argument('target');
        $format = (string) $this->option('format');

        if (! in_array($format, ['json-schema', 'openapi'], true)) {
            $this->error('The --format must be json-schema or openapi.');

            return self::FAILURE;
        }

        try {
            if ($target === null) {
                if ($this->input->hasParameterOption('--format')) {
                    $this->warn('Without a target every request is exported as one OpenAPI document; --format is ignored.');
                }

                $schemas = [];
                foreach ($inspector->discover() as $class) {
                    try {
                        $schemas[class_basename($class)] = $inspector->resolve($class, $method);
                    } catch (Throwable $e) {
                        $this->warn("Skipped {$class}: {$e->getMessage()}");
                    }
                }
                $document = $exporter->openApiDocument($schemas, config('app.name', 'Laravel').' validation schemas');
            } else {
                $schema = $inspector->resolve($target, $method);
                $title = str_starts_with($target, 'preset:') ? substr($target, 7) : class_basename($inspector->findClass($target));
                $document = $format === 'openapi' ? $exporter->openApiSchema($schema, $title) : $exporter->jsonSchema($schema, $title);
            }
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $json = (string) json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($output = $this->option('output')) {
            File::ensureDirectoryExists(dirname((string) $output));
            File::put((string) $output, $json."\n");
            $this->info("Written to {$output}");

            return self::SUCCESS;
        }

        $this->line($json);

        return self::SUCCESS;
    }
}
