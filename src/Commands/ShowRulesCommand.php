<?php

namespace Alpayklncrsln\RuleSchema\Commands;

use Alpayklncrsln\RuleSchema\Support\SchemaInspector;
use Illuminate\Console\Command;
use Throwable;

class ShowRulesCommand extends Command
{
    protected $signature = 'rule-schema:show
        {target? : Request class (StoreProductRequest or full class name) or preset:<name>; lists all requests when omitted}
        {--method=POST : HTTP method used for postSchema(), putSchema(), ...}
        {--json : Print the rules as JSON}';

    protected $description = 'Show the Laravel rules a RuleSchemaRequest compiles to';

    public function handle(SchemaInspector $inspector): int
    {
        $target = $this->argument('target');

        if ($target === null) {
            return $this->listRequests($inspector);
        }

        try {
            $schema = $inspector->resolve($target, (string) $this->option('method'));
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $rules = self::printable($schema->getRules());
        $labels = $schema->getAttributes();
        $messages = $schema->getMessages();

        if ($this->option('json')) {
            $this->line((string) json_encode(
                ['rules' => $rules, 'labels' => $labels, 'messages' => $messages],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            ));

            return self::SUCCESS;
        }

        $this->table(['Field', 'Rules', 'Label'], collect($rules)->map(fn (array $fieldRules, string $field): array => [
            $field,
            implode('|', $fieldRules),
            $labels[$field] ?? '',
        ])->values()->all());

        if ($messages !== []) {
            $this->newLine();
            $this->table(['Message key', 'Message'], collect($messages)->map(fn ($message, $key) => [$key, $message])->values()->all());
        }

        return self::SUCCESS;
    }

    protected function listRequests(SchemaInspector $inspector): int
    {
        $classes = $inspector->discover();

        if ($classes === []) {
            $this->warn('No RuleSchemaRequest found in app/Http/Requests.');

            return self::SUCCESS;
        }

        $this->table(['Request', 'Fields'], array_map(function (string $class) use ($inspector): array {
            try {
                return [$class, implode(', ', array_keys($inspector->resolve($class)->getRules()))];
            } catch (Throwable $e) {
                return [$class, '<comment>'.$e->getMessage().'</comment>'];
            }
        }, $classes));

        return self::SUCCESS;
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
