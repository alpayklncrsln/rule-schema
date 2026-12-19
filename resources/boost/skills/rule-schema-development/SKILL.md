---
name: rule-schema-development
description: "Use when writing, changing, reviewing or debugging validation built with alpayklncrsln/rule-schema: RuleSchemaRequest form requests, RuleSchema::create(), typed builders (R::string, R::numeric, R::date, R::file, R::array, Rule::make), nested children()/each() arrays, sanitizers, conditional and HTTP-method rules, presets, Livewire InteractsWithRuleSchema, MultiStepSchema, or converting classic 'required|string' rules to RuleSchema."
license: MIT
metadata:
  author: alpayklncrsln
---
# Rule Schema development

Rule Schema builds Laravel validation with typed, fluent builders. Every builder compiles to ordinary Laravel rules, so anything Laravel validates, Rule Schema can express.

## Builders

| Builder | Adds | Use for |
|---------|------|---------|
| `R::string('f')` | `string` | text, email, url, uuid, password |
| `R::numeric('f')` | `numeric` | integers, decimals, digits |
| `R::date('f')` | `date` | dates and date comparisons |
| `R::file('f')` | `file` | uploads, mime types, dimensions (sizes in KB) |
| `R::array('f')` | `array` | lists and objects, with `children()` / `each()` |
| `Rule::make('f')` | nothing | untyped fields: `boolean()`, `json()`, `ip()`, `macAddress()` |

Common to all builders: `required()`, `nullable()`, `sometimes()`, `bail()`, `in([...])`, `notIn([...])`, `same()`, `different()`, `confirmed()`, `accepted()`, `declined()`, `requiredIf('field', [...])`, `requiredUnless()`, `requiredWith([...])`, `requiredWithout([...])`, `prohibited*()`, `present*()`, `missing*()`, `exists('table', 'column')`, `unique('table', 'column')`, `distinct()`, `rule($anyLaravelRule)`, `custom($ruleObjectOrClosure)`.

Typed methods (only on the matching builder):

- String: `min()`, `max()` (defaults 1 / 255), `between()`, `size()`, `email(dnsCheck: true, rfcCheck: true)`, `url([...])`, `urlHttps()`, `activeUrl()`, `uuid()`, `ulid()`, `hexColor()`, `timezone()`, `alpha()`, `alphaNumeric()`, `alphaDash()`, `alphaDashOrSpace()`, `uppercase()`, `lowercase()`, `regex()`, `notRegex()`, `noHtml()`, `startsWith([...])`, `endsWith([...])`, `doesntStartWith([...])`, `doesntEndWith([...])`, `contains([...])`, `currentPassword()`, `passwordSecurity(min: 12, mixedCase: true, numbers: true, symbols: true, uncompromised: true)`.
- Numeric: `integer()`, `min()`, `max()`, `between()`, `size()`, `decimal(0, 2)`, `digits()`, `digitsBetween()`, `minDigits()`, `maxDigits()`, `multipleOf()`, `gt('field')`, `gte()`, `lt()`, `lte()`.
- Date: `dateFormat('Y-m-d')`, `dateEquals()`, `after('today')`, `before()`, `afterDate('field')`, `beforeDate()`, `afterDateTomorrow()`, `beforeDateYesterday()`.
- File: `image()`, `max(2048)`, `mimes(null, 'pdf', 'docx')`, `mimetypes(null, 'application/pdf')`, `mimeAndMimetypes(null, FileMime::PDF)`, `dimensions('min_width=100')`, `dimensionsImageWidthHeight(800, 600)`, `dimensionsImageMinWidthMinHeight(200, 200)`, `imageOnly()`, `documentOnly()`, `archiveOnly()`, `audioOnly()`.
- Array: `min()`, `max()`, `between()`, `size()`, `requiredArrayKeys([...])`, `children([...])`, `each($builder)`.

`mimes()` and `mimetypes()` take the message first: pass `null` when you have none.

Shortcut fields: `R::name()`, `R::email()`, `R::password()`, `R::registerPassword()`, `R::phoneNumber()`, `R::postalCode()`, `R::uuid()`, `R::ulid()`, `R::url()`, `R::image()`, `R::text()`, `R::longText()`.

## Form Request

```php
use Alpayklncrsln\RuleSchema\R;
use Alpayklncrsln\RuleSchema\Rule;
use Alpayklncrsln\RuleSchema\RuleSchema;
use Alpayklncrsln\RuleSchema\RuleSchemaRequest;

class UpdateProfileRequest extends RuleSchemaRequest
{
    public function ruleSchema(): RuleSchema
    {
        return RuleSchema::create(
            R::string('name')->required()->max(100)->trim(),
            R::string('email')->required()->email()->unique('users', 'email')->lower(),
            Rule::make('newsletter')->nullable()->boolean(),
            R::array('address')->nullable()->children([
                R::string('city')->required()->max(80),
                R::string('zip')->required()->regex('/^\d{5}$/'),
            ]),
        );
    }
}
```

The controller receives sanitized values from `$request->validated()` / `$request->safe()`. Do not override `rules()` or `messages()`; they are built from `ruleSchema()`.

## Nested arrays

```php
R::array('items')->required()->min(1)->each(
    R::array()->children([
        R::numeric('product_id')->required()->integer()->exists('products', 'id'),
        R::numeric('qty')->required()->integer()->between(1, 99),
    ]),
);
// items => array, items.*.product_id => ..., items.*.qty => ...
```

`children([...])` takes an array of builders for named keys; `each($builder)` takes one builder for every list item and needs no field name.

## Conditional and per-method rules

```php
RuleSchema::create(
    R::string('company')->when($isBusiness, fn ($rule) => $rule->required()),
)->postSchema(
    R::string('password')->required()->min(8),
)->putSchema(
    R::string('password')->nullable()->min(8),
)->auth(
    R::string('note')->nullable(),
);
```

Also: `patchSchema()`, `deleteSchema()`, `matchSchema(['put', 'patch'], ...)`, `notAuth()`, `when()`, `unless()`, `existsMerge()`, `expect()`, `bailed()`.

## Sanitizers

Sanitizers run after validation passes, in the order written: `trim()`, `lower()`, `upper()`, `stripTags()`, `slug()`, `castToInt()`, `castToFloat()`, `castToCarbon()`, `default($value)`, `sanitize(fn ($value) => ...)`. They also run inside `each()` and `children()`.

## Validation without a request

```php
R::string('email')->required()->email()->passes('a@b.co');   // true
RuleSchema::create(R::numeric('qty')->required()->integer()->castToInt())->validate(['qty' => '3']); // ['qty' => 3]
```

## Converting classic rules

Call the `convert-rules` MCP tool with the old `rules()` array. It returns builder code that is verified to compile to the same rules; rules it cannot express exactly stay as `->rule('...')`. Never drop a rule while converting.

## Checking your work

- `show-rules` (MCP) prints the compiled rules of a request for a given HTTP method.
- `validate-data` (MCP) validates a payload against a request or `preset:<name>`.
- In tests, `RuleSchema::create(...)->getRules()` returns the compiled array; assert on it directly.

## Common mistakes

- Calling a typed method on the wrong builder (`R::string()->digits(5)`): use `regex()` on strings, `digits()` on numbers.
- Writing `'required|string'` strings next to builders: put any leftover rule in `->rule(...)`.
- Using `R::numeric()` for a field that must not be `numeric` (e.g. booleans): use `Rule::make()->boolean()`.
- Forgetting that file sizes are in kilobytes: `max(2048)` is 2 MB.
