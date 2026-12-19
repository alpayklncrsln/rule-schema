<?php

namespace Alpayklncrsln\RuleSchema\Commands;

use Alpayklncrsln\RuleSchema\RuleSchemaRequest;
use Alpayklncrsln\RuleSchema\Support\RuleStringConverter;
use Illuminate\Console\Command;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class ConvertRulesCommand extends Command
{
    protected $signature = 'rule-schema:convert
        {source : A classic FormRequest class (OldRequest or full class name) or a JSON object of rules}
        {--method=POST : HTTP method used when reading rules() of a FormRequest}';

    protected $description = 'Convert classic Laravel rules or a FormRequest into RuleSchema code';

    public function handle(RuleStringConverter $converter): int
    {
        $source = (string) $this->argument('source');
        $labels = [];
        $messages = [];

        if (Str::startsWith(ltrim($source), '{')) {
            $rules = json_decode($source, true);

            if (! is_array($rules) || $rules === []) {
                $this->error('The JSON must be a non-empty object: {"email": "required|email"}.');

                return self::FAILURE;
            }
        } else {
            $class = $this->resolveClass($source);

            if ($class === null) {
                $this->error("No FormRequest named [{$source}] was found.");

                return self::FAILURE;
            }

            if (is_subclass_of($class, RuleSchemaRequest::class)) {
                $this->warn("{$class} already uses RuleSchema.");

                return self::SUCCESS;
            }

            try {
                $request = $class::createFrom(Request::create('/', strtoupper((string) $this->option('method'))));
                $request->setContainer($this->laravel);
                $rules = method_exists($request, 'rules') ? $this->laravel->call([$request, 'rules']) : [];
                $labels = $request->attributes();
                $messages = $request->messages();
            } catch (Throwable $e) {
                $this->error("Could not read {$class}::rules(): {$e->getMessage()}");

                return self::FAILURE;
            }
        }

        $result = $converter->convert($rules, $labels);

        $this->line('use Alpayklncrsln\\RuleSchema\\R;');
        $this->line('use Alpayklncrsln\\RuleSchema\\Rule;');
        $this->line('use Alpayklncrsln\\RuleSchema\\RuleSchema;');
        $this->newLine();
        $this->line($result['code']);

        foreach ($result['fields'] as $field => $details) {
            if ($details['raw'] !== []) {
                $this->warn("[{$field}] kept as raw rule: ".implode(', ', $details['raw']));
            }
            if (! $details['exact']) {
                $this->warn("[{$field}] contains rule objects or closures: add them with ->rule(...).");
            }
        }

        if ($messages !== []) {
            $this->newLine();
            $this->warn('messages() was not converted. Pass each message as the last argument of its rule method, e.g. ->max(255, \'...\'):');
            foreach ($messages as $key => $message) {
                $this->line("  {$key}: {$message}");
            }
        }

        return self::SUCCESS;
    }

    /**
     * @return class-string<FormRequest>|null
     */
    protected function resolveClass(string $source): ?string
    {
        $source = ltrim(str_replace('/', '\\', $source), '\\');

        foreach ([$source, 'App\\Http\\Requests\\'.$source] as $class) {
            if (class_exists($class) && is_subclass_of($class, FormRequest::class)) {
                return $class;
            }
        }

        return null;
    }
}
