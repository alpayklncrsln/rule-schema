<?php

namespace Alpayklncrsln\RuleSchema\Support;

use Alpayklncrsln\RuleSchema\RuleSchema;
use Alpayklncrsln\RuleSchema\RuleSchemaRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Finds RuleSchema requests in an application and resolves their compiled rules.
 *
 * Used by the MCP tools; everything here is read-only.
 */
class SchemaInspector
{
    /** @var array<int, string> ready-made schemas reachable as `preset:<name>` */
    public const PRESETS = ['login', 'register', 'resetPassword', 'updatePassword', 'contact', 'feedback'];

    /**
     * @return array<int, class-string<RuleSchemaRequest>>
     */
    public function discover(?string $path = null): array
    {
        $path ??= app_path('Http/Requests');

        if (! is_dir($path)) {
            return [];
        }

        $classes = [];

        foreach (File::allFiles($path) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $contents = $file->getContents();

            if (! preg_match('/^namespace\s+([^;]+);/m', $contents, $namespace)
                || ! preg_match('/^(?:final\s+|abstract\s+)*class\s+(\w+)/m', $contents, $class)) {
                continue;
            }

            $fqcn = $namespace[1].'\\'.$class[1];

            if (class_exists($fqcn) && is_subclass_of($fqcn, RuleSchemaRequest::class)
                && ! (new \ReflectionClass($fqcn))->isAbstract()) {
                $classes[] = $fqcn;
            }
        }

        sort($classes);

        return $classes;
    }

    /**
     * Resolve a schema by request class name (FQCN or short name) or `preset:<name>`.
     *
     * The schema is built inside a fake request with the given HTTP method and input,
     * so `postSchema()`, `putSchema()`, `when()` and friends behave as they would at runtime.
     *
     * @param  array<string, mixed>  $input
     */
    public function resolve(string $target, string $method = 'POST', array $input = []): RuleSchema
    {
        $method = strtoupper($method);

        return $this->withRequest($method, $input, function (Request $request) use ($target): RuleSchema {
            if (Str::startsWith($target, 'preset:')) {
                $preset = Str::after($target, 'preset:');

                if (! in_array($preset, self::PRESETS, true)) {
                    throw new InvalidArgumentException("Unknown preset [{$preset}]. Available: ".implode(', ', self::PRESETS));
                }

                return RuleSchema::{$preset}();
            }

            $class = $this->findClass($target);
            $formRequest = $class::createFrom($request);
            $formRequest->setContainer(app());

            return $formRequest->ruleSchema();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{passes: bool, errors: array<string, array<int, string>>, validated: array<string, mixed>}
     */
    public function validate(string $target, array $data, string $method = 'POST'): array
    {
        $schema = $this->resolve($target, $method, $data);

        try {
            return ['passes' => true, 'errors' => [], 'validated' => $schema->validate($data)];
        } catch (ValidationException $e) {
            return ['passes' => false, 'errors' => $e->errors(), 'validated' => []];
        }
    }

    /**
     * @return class-string<RuleSchemaRequest>
     */
    public function findClass(string $target): string
    {
        $target = ltrim(str_replace('/', '\\', $target), '\\');

        if (class_exists($target) && is_subclass_of($target, RuleSchemaRequest::class)) {
            return $target;
        }

        $matches = array_values(array_filter(
            $this->discover(),
            fn (string $class): bool => class_basename($class) === $target || Str::endsWith($class, '\\'.$target)
        ));

        if (count($matches) === 1) {
            return $matches[0];
        }

        throw new InvalidArgumentException(count($matches) > 1
            ? "Ambiguous request [{$target}]: ".implode(', ', $matches)
            : "No RuleSchemaRequest named [{$target}] was found in app/Http/Requests.");
    }

    /**
     * @template T
     *
     * @param  array<string, mixed>  $input
     * @param  callable(Request): T  $callback
     * @return T
     */
    protected function withRequest(string $method, array $input, callable $callback): mixed
    {
        $app = app();
        $original = $app->bound('request') ? $app->make('request') : null;
        $request = Request::create('/', $method, $input);

        $app->instance('request', $request);
        Facade::clearResolvedInstance('request');

        try {
            return $callback($request);
        } finally {
            if ($original !== null) {
                $app->instance('request', $original);
            }
            Facade::clearResolvedInstance('request');
        }
    }
}
