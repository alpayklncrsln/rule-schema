<?php

use Alpayklncrsln\RuleSchema\Support\RuleStringConverter;
use Illuminate\Validation\Rules\In;

function convertedRules(string $code): array
{
    $schema = eval('use Alpayklncrsln\RuleSchema\R; use Alpayklncrsln\RuleSchema\Rule; use Alpayklncrsln\RuleSchema\RuleSchema; return '.$code);

    return array_map(fn (array $rules) => array_map(fn ($rule) => is_string($rule) ? $rule : serialize($rule), $rules), $schema->getRules());
}

function sortedRules(array $rules): array
{
    return array_map(function (array $fieldRules) {
        sort($fieldRules);

        return $fieldRules;
    }, $rules);
}

test('converted code compiles to exactly the same rules', function (array $input) {
    $result = (new RuleStringConverter)->convert($input);

    $expected = array_map(fn ($rules) => is_string($rules) ? explode('|', $rules) : $rules, $input);

    expect(sortedRules(convertedRules($result['code'])))->toBe(sortedRules($expected))
        ->and(array_filter(array_column($result['fields'], 'exact'), fn ($exact) => ! $exact))->toBe([]);
})->with([
    'strings' => [['name' => 'required|string|max:255', 'slug' => 'required|string|alpha_dash|unique:posts,slug']],
    'numbers' => [['price' => 'required|numeric|decimal:0,2|min:0', 'qty' => 'required|integer|between:1,99']],
    'dates' => [['starts_at' => 'required|date|after:today', 'ends_at' => 'nullable|date|after:starts_at|date_format:Y-m-d']],
    'files' => [['avatar' => 'nullable|file|mimes:png,jpg|max:2048', 'photo' => 'image|dimensions:min_width=100']],
    'arrays' => [['tags' => 'array|max:5|distinct', 'items' => ['required', 'array', 'min:1']]],
    'conditional' => [['company' => 'required_if:type,company|string', 'vat' => 'prohibited_unless:type,company', 'phone' => 'required_without:email']],
    'acceptance' => [['terms' => 'accepted', 'marketing' => 'declined_if:plan,free', 'password' => 'required|confirmed|min:8']],
    'database' => [['email' => 'required|email|exists:users,email', 'team_id' => 'required|integer|exists:teams,id']],
    'misc' => [['ip' => 'ip', 'color' => 'hex_color', 'tz' => 'timezone:all', 'site' => 'url:https', 'zip' => 'regex:/^\d{5}$/']],
    'unknown rule' => [['code' => 'required|custom_rule:1,2']],
]);

test('rules that cannot round-trip are kept as raw rules', function () {
    $result = (new RuleStringConverter)->convert(['legacy' => 'required|foo_bar:1']);

    expect($result['code'])->toContain("->rule('foo_bar:1')")
        ->and($result['fields']['legacy']['raw'])->toBe(['foo_bar:1'])
        ->and($result['fields']['legacy']['exact'])->toBeTrue();
});

test('typed builders are used only when their type rule is present', function () {
    $code = (new RuleStringConverter)->convert([
        'name' => 'required|string',
        'qty' => 'required|integer',
        'when' => 'date',
        'doc' => 'file',
        'list' => 'array',
        'flag' => 'boolean',
    ])['code'];

    expect($code)
        ->toContain("R::string('name')")
        ->toContain("Rule::make('qty')")
        ->toContain("R::date('when')")
        ->toContain("R::file('doc')")
        ->toContain("R::array('list')")
        ->toContain("Rule::make('flag')");
});

test('rule objects are reported instead of being silently dropped', function () {
    $result = (new RuleStringConverter)->convert([
        'status' => ['required', new In(['a', 'b'])],
        'name' => 'required',
    ]);

    expect($result['fields']['status']['exact'])->toBeFalse()
        ->and($result['code'])->toContain('// 1 rule object(s) could not be converted')
        ->and(convertedRules($result['code']))->toBe(['status' => ['required'], 'name' => ['required']]);
});

test('every rule of the README reference converts back exactly', function () {
    $tokens = [];
    foreach (['README.en.md'] as $file) {
        $readme = str_replace("\r\n", "\n", file_get_contents(__DIR__.'/../../'.$file));
        preg_match_all('/^\| `->.+?` \| (.+?) \|$/m', $readme, $rows);
        foreach ($rows[1] as $produces) {
            preg_match_all('/`([^`]+)`/', str_replace('\|', '|', $produces), $m);
            foreach ($m[1] as $token) {
                // Rule objects (shown by class name) and regexes are not rule strings to convert.
                if (! ctype_upper($token[0]) && ! str_contains($token, 'Password') && ! str_starts_with($token, 'regex:') && ! str_starts_with($token, 'not_regex:')) {
                    $tokens[] = $token;
                }
            }
        }
    }

    $tokens = array_values(array_unique($tokens));
    expect(count($tokens))->toBeGreaterThan(100);

    $input = [];
    foreach ($tokens as $i => $token) {
        $input["f{$i}"] = [$token];
    }

    $result = (new RuleStringConverter)->convert($input);
    $raw = array_merge(...array_values(array_column($result['fields'], 'raw')));

    // These cannot be expressed exactly by a builder method, so they must stay raw:
    // Rule::make()->dateFormat()/dateEquals() also add `date`, and unique() emits a plain string.
    expect(sortedRules(convertedRules($result['code'])))->toBe(sortedRules($input))
        ->and($raw)->toEqualCanonicalizing(['unique:users,email,NULL,id', 'date_format:Y-m-d H:i', 'date_equals:today'])
        ->and($result['code'])->toContain('->distinctIgnoreCase()')
        ->toContain('->email(rfcCheck: true, dnsCheck: true)');
});
