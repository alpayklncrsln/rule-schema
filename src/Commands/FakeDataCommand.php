<?php

namespace Alpayklncrsln\RuleSchema\Commands;

use Alpayklncrsln\RuleSchema\Support\FakeDataGenerator;
use Alpayklncrsln\RuleSchema\Support\SchemaInspector;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Throwable;

class FakeDataCommand extends Command
{
    protected $signature = 'rule-schema:fake
        {target : Request class or preset:<name>}
        {--method=POST : HTTP method used for postSchema(), putSchema(), ...}
        {--count=1 : Number of examples}';

    protected $description = 'Print example data that passes a RuleSchema request';

    public function handle(SchemaInspector $inspector, FakeDataGenerator $generator): int
    {
        try {
            $schema = $inspector->resolve((string) $this->argument('target'), (string) $this->option('method'));
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $examples = [];
        for ($i = 0; $i < max(1, (int) $this->option('count')); $i++) {
            $examples[] = self::printable($generator->generate($schema));
        }

        $this->line((string) json_encode(count($examples) === 1 ? $examples[0] : $examples, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        if (str_contains(json_encode($schema->getRules()) ?: '', 'exists:') || str_contains(json_encode($schema->getRules()) ?: '', 'unique:')) {
            $this->warn('exists / unique rules depend on your database: adjust those values.');
        }

        return self::SUCCESS;
    }

    /**
     * Uploaded files are shown as their names.
     */
    public static function printable(mixed $value): mixed
    {
        return match (true) {
            $value instanceof UploadedFile => '(file) '.$value->getClientOriginalName(),
            is_array($value) => array_map(self::printable(...), $value),
            default => $value,
        };
    }
}
