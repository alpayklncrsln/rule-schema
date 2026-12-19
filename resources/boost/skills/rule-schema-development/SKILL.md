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

Common to all builders: `label('Readable name')`, `excludeIf('type', ['manual'])` / `excludeUnless()` / `excludeWith()` / `excludeWithout()` / `exclude()` (drop the field from `validated()`), `filled()`, `inArray('roles.*')`, `prohibitedIfAccepted([...])`, `required()`, `nullable()`, `sometimes()`, `bail()`, `in([...])`, `notIn([...])`, `same()`, `different()`, `confirmed()`, `accepted()`, `declined()`, `requiredIf('field', [...])`, `requiredUnless()`, `requiredWith([...])`, `requiredWithout([...])`, `prohibited*()`, `present*()`, `missing*()`, `exists('table', 'column')`, `unique('table', 'column')`, `distinct()`, `rule($anyLaravelRule)`, `custom($ruleObjectOrClosure)`.

Typed methods (only on the matching builder):

- String: `min()`, `max()` (defaults 1 / 255), `turkishIdentityNumber()`, `turkishTaxNumber()`, `iban('TR')`, `turkishPhone(mobileOnly: true)`, `turkishLicensePlate()`, `between()`, `size()`, `email(dnsCheck: true, rfcCheck: true)`, `url([...])`, `urlHttps()`, `activeUrl()`, `uuid()`, `ulid()`, `hexColor()`, `timezone()`, `alpha()`, `alphaNumeric()`, `alphaDash()`, `alphaDashOrSpace()`, `uppercase()`, `lowercase()`, `regex()`, `notRegex()`, `noHtml()`, `startsWith([...])`, `endsWith([...])`, `doesntStartWith([...])`, `doesntEndWith([...])`, `contains([...])`, `currentPassword()`, `passwordSecurity(min: 12, mixedCase: true, numbers: true, symbols: true, uncompromised: true)`.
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

## Nested references, optional objects, maps

- Inside `children()`, field names in rules (`requiredIf('type', [...])`, `same`, `gte`, `requiredWith`) mean the sibling field; use `../name` for one object up and `/name` for the root. Don't write full paths.
- Mark optional objects with `nullable()` (or `whenPresent()`): their children are then only validated when the object is given.
- Objects keyed by data: `R::map('stats', R::numeric())->keys(R::string()->regex('/^[a-z_]+$/'))`, not `each()`.
- Several shapes: `R::oneOf('title', R::string(), R::map(values: R::string()))`.
- Custom rules / macros: `->typeHint(ts: '...', jsonSchema: [...])` so exports stay typed.
- Filament: `->fieldRules()` for one field, `->asRule('json_decode')` for a nested value.

## Labels

`->label('Ürün adı')` names a field in validation messages (Laravel's `attributes()`); nested labels get their full path (`address.city`, `items.*.qty`). `$schema->labels([...])` sets several at once. Form Requests and Livewire pick them up automatically.

## Testing schemas

```php
// tests/Pest.php
\Alpayklncrsln\RuleSchema\Testing\PestExpectations::register();

expect(StoreProductRequest::class)
    ->toPassValidation(['name' => 'Lamp', 'stock' => 1, 'price' => 9.9])
    ->toFailValidation(['stock' => -1], ['name', 'stock'])
    ->toFailValidation([], ['name' => 'The name field is required.'])
    ->toHaveRules(['name' => ['string', 'required', 'max:120']]);
```

PHPUnit: `use Alpayklncrsln\RuleSchema\Testing\AssertsRuleSchema;` gives `assertSchemaPasses()`, `assertSchemaFails()` and `assertSchemaRules()`. Targets can be a `RuleSchema`, a builder, a `RuleSchemaRequest` class or `preset:<name>`; pass `method: 'PUT'` for method-specific rules. `$schema->fake($overrides)` returns valid input (override `exists` / `unique` values).

## Export

`$schema->toJsonSchema()`, `$schema->toOpenApiSchema()` and `$schema->toTypeScript('ProductForm')`; commands `rule-schema:export` and `rule-schema:typescript`. Use them instead of writing API docs or frontend form types by hand.

## Validation without a request

```php
R::string('email')->required()->email()->passes('a@b.co');   // true
RuleSchema::create(R::numeric('qty')->required()->integer()->castToInt())->validate(['qty' => '3']); // ['qty' => 3]
```

## Converting classic rules

Run `php artisan rule-schema:convert OldRequest` (labels from `attributes()` are kept) or call the `convert-rules` MCP tool with the old `rules()` array. It returns builder code that is verified to compile to the same rules; rules it cannot express exactly stay as `->rule('...')`. Never drop a rule while converting.

## Checking your work

- `show-rules` (MCP) prints the compiled rules of a request for a given HTTP method.
- `validate-data` (MCP) validates a payload against a request or `preset:<name>`.
- In tests, `RuleSchema::create(...)->getRules()` returns the compiled array; assert on it directly.

## Common mistakes

- Calling a typed method on the wrong builder (`R::string()->digits(5)`): use `regex()` on strings, `digits()` on numbers.
- Writing `'required|string'` strings next to builders: put any leftover rule in `->rule(...)`.
- Using `R::numeric()` for a field that must not be `numeric` (e.g. booleans): use `Rule::make()->boolean()`.
- Forgetting that file sizes are in kilobytes: `max(2048)` is 2 MB.
