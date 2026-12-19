<?php

use Alpayklncrsln\RuleSchema\R;
use Illuminate\Validation\Rules\Password;

/*
 * Executes every row of the "Rule reference" tables in both READMEs and
 * checks that the documented output is exactly what the package produces.
 */

function readmeReferenceRows(string $file): array
{
    $readme = str_replace("\r\n", "\n", file_get_contents(__DIR__.'/../../'.$file));
    preg_match_all('/<summary><b>(.+?)<\/b>.*?<\/summary>(.*?)<\/details>/s', $readme, $sections, PREG_SET_ORDER);

    $rows = [];
    foreach ($sections as [, $title, $body]) {
        [$base, $typeRule] = match (true) {
            str_contains($title, 'R::string()') => ["R::string('f')", 'string'],
            str_contains($title, 'R::numeric()') => ["R::numeric('f')", 'numeric'],
            str_contains($title, 'R::date()') => ["R::date('f')", 'date'],
            str_contains($title, 'R::file()') => ["R::file('f')", 'file'],
            str_contains($title, 'R::array()') => ["R::array('f')", 'array'],
            str_contains($title, 'Rule::make()') => ["Rule::make('f')", null],
            default => ["R::string('f')", 'string'],
        };

        preg_match_all('/^\| `->(.+?)` \| (.+?) \|$/m', $body, $matches, PREG_SET_ORDER);
        foreach ($matches as [, $call, $produces]) {
            $call = str_replace('\|', '|', $call);
            preg_match_all('/`([^`]+)`/', str_replace('\|', '|', $produces), $expected);
            $rows["$file: $base->$call"] = [$base, $typeRule, $call, $expected[1]];
        }
    }

    return $rows;
}

function readmeShortcutRows(string $file): array
{
    $readme = str_replace("\r\n", "\n", file_get_contents(__DIR__.'/../../'.$file));
    preg_match_all('/^\| `(R::[a-zA-Z]+\(.*?\))` \| `([a-z_]+)` \| (.+?) \|$/m', $readme, $matches, PREG_SET_ORDER);

    $rows = [];
    foreach ($matches as [, $call, $attribute, $produces]) {
        preg_match_all('/`([^`]+)`/', $produces, $expected);
        $rows["$file: $call"] = [$call, $attribute, $expected[1]];
    }

    return $rows;
}

function evalReadmeCode(string $code): mixed
{
    return eval('use Alpayklncrsln\\RuleSchema\\R; use Alpayklncrsln\\RuleSchema\\Rule; use Alpayklncrsln\\RuleSchema\\Enums\\FileMime; return '.$code.';');
}

function renderCompiledRule(mixed $rule): string
{
    return match (true) {
        $rule instanceof Password => 'new Password(...)',
        $rule instanceof Stringable || is_string($rule) => (string) $rule,
        default => class_basename($rule),
    };
}

foreach (['README.en.md', 'README.tr.md'] as $readmeFile) {
    $reference = readmeReferenceRows($readmeFile);
    $shortcuts = readmeShortcutRows($readmeFile);

    test("$readmeFile documents a complete rule reference", function () use ($reference, $shortcuts) {
        expect(count($reference))->toBeGreaterThan(130)
            ->and(count($shortcuts))->toBe(13);
    });

    test("$readmeFile rule reference matches the real output", function (string $base, ?string $typeRule, string $call, array $expected) {
        $builder = evalReadmeCode("$base->$call");
        $rules = $builder->getRule()['f'] ?? [];

        // The builder's own type rule comes first, after any exclude* rules (which are always compiled first).
        $leading = 0;
        while (is_string($rules[$leading] ?? null) && str_starts_with($rules[$leading], 'exclude')) {
            $leading++;
        }
        if ($typeRule !== null && ($rules[$leading] ?? null) === $typeRule) {
            array_splice($rules, $leading, 1);
        }

        expect(array_map(renderCompiledRule(...), $rules))
            ->toBe($expected === ['(no rule)'] ? [] : $expected);
    })->with($reference);

    test("$readmeFile shortcut table matches the real output", function (string $call, string $attribute, array $expected) {
        $builder = evalReadmeCode($call);

        expect($builder->getAttribute())->toBe($attribute)
            ->and(array_map(renderCompiledRule(...), $builder->getRule()[$attribute]))->toBe($expected);
    })->with($shortcuts);

    test("$readmeFile ready-made schema output matches the real output", function () use ($readmeFile) {
        $readme = str_replace("\r\n", "\n", file_get_contents(__DIR__.'/../../'.$readmeFile));
        preg_match_all("/^R::([a-zA-Z]+)\(\)->getRules\(\);\n((?:\/\/ .+\n)+)/m", $readme, $blocks, PREG_SET_ORDER);

        expect($blocks)->toHaveCount(6);

        foreach ($blocks as [, $schema, $lines]) {
            preg_match_all("/^\/\/ '([A-Za-z_]+)'\s+=> (\[.*\]),$/m", $lines, $fields, PREG_SET_ORDER);
            $documented = [];
            foreach ($fields as [, $field, $rules]) {
                $documented[$field] = eval("return $rules;");
            }

            expect($documented)->toBe(R::$schema()->getRules(), "R::$schema()");
        }
    });
}
