# Rule Schema

[![Latest Version on Packagist](https://img.shields.io/packagist/v/alpayklncrsln/rule-schema.svg?style=flat-square)](https://packagist.org/packages/alpayklncrsln/rule-schema)
[![Tests](https://img.shields.io/github/actions/workflow/status/alpayklncrsln/rule-schema/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/alpayklncrsln/rule-schema/actions/workflows/run-tests.yml)
[![PHPStan](https://img.shields.io/github/actions/workflow/status/alpayklncrsln/rule-schema/phpstan.yml?branch=main&label=phpstan&style=flat-square)](https://github.com/alpayklncrsln/rule-schema/actions/workflows/phpstan.yml)
[![Total Downloads](https://img.shields.io/packagist/dt/alpayklncrsln/rule-schema.svg?style=flat-square)](https://packagist.org/packages/alpayklncrsln/rule-schema)
[![License](https://img.shields.io/packagist/l/alpayklncrsln/rule-schema.svg?style=flat-square)](LICENSE.md)

**Fluent, type-safe validation schemas for Laravel.** Write validation rules as chained, autocompleted PHP methods
instead of pipe-delimited strings, validate nested arrays without dot-notation bookkeeping, and clean your input
(trim, lowercase, cast, default values) in the same place you validate it.

> 🇹🇷 [Türkçe dokümantasyon](README.tr.md)

```php
// Before: strings, typos only show up at runtime
'email'    => 'required|email:rfc,dns|max:255|unique:users,email',
'tags.*'   => 'string|max:20',

// After: every rule is a method your IDE completes and PHPStan checks
R::string('email')->required()->email(rfcCheck: true, dnsCheck: true)->max(255)->unique('users')->lower(),
R::array('tags')->each(R::string()->max(20)->trim()),
```

---

## Contents

- [Requirements](#requirements)
- [Installation](#installation)
- [Quick start](#quick-start)
- [Using it in a Form Request](#using-it-in-a-form-request)
- [A complete example](#a-complete-example)
- [Typed builders](#typed-builders)
- [Nested arrays (`children` & `each`)](#nested-arrays-children--each)
- [Multiple files & images](#multiple-files--images)
- [Enums, macros, custom rules](#enums-macros-custom-rules)
- [File groups & security helpers](#file-groups--security-helpers)
- [Turkish rules & IBAN](#turkish-rules--iban)
- [Database rules (`unique` / `exists`)](#database-rules-unique--exists)
- [Conditional rules](#conditional-rules)
- [Field labels](#field-labels)
- [Sanitizing & casting input](#sanitizing--casting-input)
- [Validating without a request](#validating-without-a-request)
- [Testing your schemas](#testing-your-schemas)
- [Ready-made schemas and shortcuts](#ready-made-schemas-and-shortcuts)
- [Schema-level helpers](#schema-level-helpers)
- [Livewire & Filament](#livewire--filament)
- [Multi-step forms](#multi-step-forms)
- [Rules from a model / database table](#rules-from-a-model--database-table)
- [JSON Schema, OpenAPI & TypeScript](#json-schema-openapi--typescript)
- [Fake data](#fake-data)
- [Artisan commands](#artisan-commands)
- [AI assistants (Boost & MCP)](#ai-assistants-boost--mcp)
- [Rule reference](#rule-reference)
- [Upgrading from 1.x](#upgrading-from-1x)
- [Testing](#testing)

---

## Requirements

| Package | PHP      | Laravel          |
|---------|----------|------------------|
| 2.x     | 8.3, 8.4 | 11.x, 12.x, 13.x |
| 1.x     | 8.2+     | 10.x, 11.x, 12.x |

## Installation

```bash
composer require "alpayklncrsln/rule-schema:^2.5"
```

The service provider is auto-discovered. There is nothing to publish or configure.

---

## Quick start

There are two entry points. Both produce plain Laravel rule arrays, so you can pass the result anywhere Laravel expects
rules.

**`R`: typed builders (recommended).** `R::string()`, `R::numeric()`, `R::date()`, `R::file()` and `R::array()` add
the type rule for you and only offer methods that make sense for that type.

```php
use Alpayklncrsln\RuleSchema\R;
use Alpayklncrsln\RuleSchema\RuleSchema;

$rules = RuleSchema::create(
    R::string('username')->required()->min(3)->max(30),
    R::numeric('age')->required()->integer()->min(18),
    R::date('birthday')->required()->dateFormat('Y-m-d'),
)->getRules();

// [
//     'username' => ['string', 'required', 'min:3', 'max:30'],
//     'age'      => ['numeric', 'required', 'integer', 'min:18'],
//     'birthday' => ['date', 'required', 'date_format:Y-m-d'],
// ]
```

**`Rule::make()`: the classic, untyped builder.** Every rule method is available and no type rule is added.

```php
use Alpayklncrsln\RuleSchema\Rule;
use Alpayklncrsln\RuleSchema\RuleSchema;

$rules = RuleSchema::create(
    Rule::make('email')->required()->email()->max(255),
    Rule::make('password')->required()->min(8),
)->getRules();

// [
//     'email'    => ['required', 'email', 'max:255'],
//     'password' => ['required', 'min:8'],
// ]
```

Custom error messages are the last argument of every rule method. They are registered under the key Laravel looks up
(`email.email`, `name.required`, `field.accepted_if`, …):

```php
$schema = RuleSchema::create(
    R::string('name')->required(message: 'Please enter your name.'),
);

$schema->getRules();    // ['name' => ['string', 'required']]
$schema->getMessages(); // ['name.required' => 'Please enter your name.']
```

---

## Using it in a Form Request

Extend `RuleSchemaRequest` and return a schema from `ruleSchema()`. Rules, messages and
[sanitizers](#sanitizing--casting-input) are wired up for you.

```php
namespace App\Http\Requests;

use Alpayklncrsln\RuleSchema\R;
use Alpayklncrsln\RuleSchema\RuleSchema;
use Alpayklncrsln\RuleSchema\RuleSchemaRequest;

class SignupRequest extends RuleSchemaRequest
{
    public function ruleSchema(): RuleSchema
    {
        return RuleSchema::create(
            R::string('name')->required()->max(50)->trim(),
            R::string('email')->required()->email(message: 'Email is invalid.')->unique('users')->lower(),
            R::numeric('age')->nullable()->integer()->min(18)->default(18)->castToInt(),
            R::array('address')->required()->children([
                R::string('city')->required(),
                R::string('zip')->required()->regex('/^\d{5}$/'),
            ]),
        );
    }
}
```

```php
Route::post('/signup', function (SignupRequest $request) {
    $request->validated(); // ['name' => 'Alpay', 'email' => 'alpay@example.com', 'age' => 18, 'address' => [...]]
});
```

`validated()`, `safe()` and `input()` all return the **sanitized** values.

`php artisan make:rule-schema SignupRequest` generates this class for you (see [Artisan commands](#artisan-commands)).

---

## A complete example

A product API with a Form Request, a controller and a feature test. This is the same code the package is tested with in fresh Laravel 11, 12 and 13 applications.

**Migration and model**

```php
// database/migrations/xxxx_create_products_table.php
Schema::create('products', function (Blueprint $table) {
    $table->id();
    $table->string('name', 120);
    $table->text('description')->nullable();
    $table->integer('stock');
    $table->decimal('price', 8, 2);
    $table->boolean('active')->default(true);
    $table->date('released_at')->nullable();
    $table->timestamps();
});

// app/Models/Product.php
class Product extends Model
{
    protected $fillable = ['name', 'description', 'stock', 'price', 'active', 'released_at'];
}
```

**Form Request**

```php
// app/Http/Requests/StoreProductRequest.php
namespace App\Http\Requests;

use Alpayklncrsln\RuleSchema\R;
use Alpayklncrsln\RuleSchema\Rule;
use Alpayklncrsln\RuleSchema\RuleSchema;
use Alpayklncrsln\RuleSchema\RuleSchemaRequest;

class StoreProductRequest extends RuleSchemaRequest
{
    public function ruleSchema(): RuleSchema
    {
        return RuleSchema::create(
            R::string('name')->required()->max(120)->trim(),
            R::string('description')->nullable()->max(5000)->stripTags(),
            R::numeric('stock')->required()->integer()->min(0)->castToInt(),
            R::numeric('price')->required()->decimal(0, 2)->min(0)->castToFloat(),
            Rule::make('active')->nullable()->boolean(),
            R::date('released_at')->nullable()->dateFormat('Y-m-d'),
            R::array('tags')->nullable()->max(10)->each(R::string()->max(30)->trim()->lower()),
        );
    }
}
```

**Controller and route**

```php
// app/Http/Controllers/ProductController.php
class ProductController extends Controller
{
    public function store(StoreProductRequest $request)
    {
        // validated() already contains the trimmed / cast values
        $product = Product::create($request->safe()->except('tags'));

        return response()->json($product, 201);
    }
}

// routes/api.php  (Laravel 11+: run `php artisan install:api` first)
Route::post('/products', [ProductController::class, 'store']);
```

**Feature test**

```php
// tests/Feature/ProductTest.php
public function test_it_creates_a_product_with_clean_data(): void
{
    $this->postJson('/api/products', [
        'name' => '  Desk Lamp  ',
        'stock' => '12',
        'price' => '49.90',
        'tags' => [' Home ', 'LIGHT'],
    ])->assertCreated();

    $this->assertDatabaseHas('products', ['name' => 'Desk Lamp', 'stock' => 12]);
}

public function test_it_rejects_invalid_input(): void
{
    $this->postJson('/api/products', ['stock' => -1, 'price' => '9.999'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'stock', 'price']);
}
```

---

## Typed builders

| Builder         | Adds      | Highlights                                                                                                       |
|-----------------|-----------|------------------------------------------------------------------------------------------------------------------|
| `R::string()`   | `string`  | `email`, `url`, `uuid`, `ulid`, `regex`, `alpha*`, `startsWith`, `noHtml`, `passwordSecurity`, `trim`, `lower`… |
| `R::numeric()`  | `numeric` | `integer`, `decimal`, `digits`, `digitsBetween`, `multipleOf`, `gt/gte/lt/lte`, `castToInt`, `castToFloat`       |
| `R::date()`     | `date`    | `dateFormat`, `after`, `before`, `afterDateYesterday`, `beforeDateTomorrow`, `dateEquals`, `castToCarbon`        |
| `R::file()`     | `file`    | `image`, `mimes`, `extensions`, `mimetypes`, `dimensions`, `imageOnly`, `documentOnly`, `audioOnly`, `archiveOnly` |
| `R::array()`    | `array`   | `children`, `each`, `requiredArrayKeys`, `distinct`, `doesntContain`, `inArrayKeys`                              |

`min`, `max`, `between` and `size` exist on all of them. Rules shared by every type (`required`, `nullable`,
`sometimes`, `in`, `confirmed`, `prohibited*`, `required*`, `missing*`, `present*`, …) are available everywhere.

```php
$rules = RuleSchema::create(
    R::string('bio')->required()->min(10)->max(500)->noHtml(),
    R::numeric('price')->required()->decimal(2)->min(10)->max(1000)->multipleOf('5'),
    R::date('published_at')->required()->dateFormat('Y-m-d H:i:s')->after('today'),
    R::file('avatar')->required()->image()->mimes(null, 'png', 'jpg', 'webp')->max(2048),
    R::array('categories')->required()->min(1)->max(5),
)->getRules();

// 'bio'          => ['string', 'required', 'min:10', 'max:500', 'not_regex:/<[^>]*>/']
// 'price'        => ['numeric', 'required', 'decimal:2', 'min:10', 'max:1000', 'multiple_of:5']
// 'published_at' => ['date', 'required', 'date_format:Y-m-d H:i:s', 'after:today']
// 'avatar'       => ['file', 'required', 'image', 'mimes:png,jpg,webp', 'max:2048']
// 'categories'   => ['array', 'required', 'min:1', 'max:5']
```

> **Note:** `mimes()` and `mimetypes()` take the custom message first (`mimes(null, 'png', 'jpg')`), because the
> list of types is variadic. They also accept the `FileMime`, `ImageMime` and `AudioMime` enums.

---

## Nested arrays (`children` & `each`)

`children()` describes named keys of an associative array. `each()` describes every item of a list. They can be nested
as deep as you need; the dot-notation keys are generated for you.

```php
$rules = RuleSchema::create(
    R::array('profile')->required()->children([
        R::string('first_name')->required()->max(50),
        R::string('email')->required()->email(),
    ]),
    R::array('tags')->required()->each(R::string()->min(3)->max(20)),
)->getRules();

// [
//     'profile'            => ['array', 'required'],
//     'profile.first_name' => ['string', 'required', 'max:50'],
//     'profile.email'      => ['string', 'required', 'email'],
//     'tags'               => ['array', 'required'],
//     'tags.*'             => ['string', 'min:3', 'max:20'],
// ]
```

A deeper example, an order with a list of line items:

```php
$rules = RuleSchema::create(
    R::array('order')->children([
        R::string('coupon_code')->nullable(),
        R::array('items')->required()->each(
            R::array()->children([
                R::string('product_id')->required()->uuid(),
                R::numeric('quantity')->required()->integer()->min(1),
                R::numeric('price')->required()->decimal(2),
            ])
        ),
    ])
)->getRules();

// [
//     'order'                   => ['array'],
//     'order.coupon_code'       => ['string', 'nullable'],
//     'order.items'             => ['array', 'required'],
//     'order.items.*'           => ['array'],
//     'order.items.*.product_id' => ['string', 'required', 'uuid'],
//     'order.items.*.quantity'  => ['numeric', 'required', 'integer', 'min:1'],
//     'order.items.*.price'     => ['numeric', 'required', 'decimal:2'],
// ]
```


### Field references inside `children()`

Inside `children()`, a field name in a rule (`requiredIf('type')`, `same`, `gte`, `requiredWith`, `exclude_if` …)
means the **sibling** field. It is joined to the object's path, so a nested schema can be reused anywhere. Use
`../name` for a field one object up and `/name` for a field at the root.

An object marked optional with `nullable()`, `sometimes()` or `whenPresent()` only checks its children when it is
given: every child key gets `exclude_without:<object>`. Without that marker, Laravel's own behaviour stays: a
`required` child then makes the object required.

```php
$rules = RuleSchema::create(
    R::array('choices')->each(R::array()->children([
        R::string('text')->required(),
        R::array('requirement')->nullable()->children([
            R::string('type')->required()->in(['stat', 'flag']),
            R::numeric('min')->requiredIf('type', ['stat']),   // sibling
            R::string('hint')->requiredWith(['../text']),       // one level up
            R::string('season')->requiredIf('/mode', ['story']), // root
        ]),
    ])),
)->getRules();

// [
//     'choices'                     => ['array'],
//     'choices.*'                   => ['array'],
//     'choices.*.text'              => ['string', 'required'],
//     'choices.*.requirement'       => ['array', 'nullable'],
//     'choices.*.requirement.type'  => ['exclude_without:choices.*.requirement', 'string', 'required', 'in:stat,flag'],
//     'choices.*.requirement.min'   => ['exclude_without:choices.*.requirement', 'numeric', 'required_if:choices.*.requirement.type,stat'],
//     'choices.*.requirement.hint'  => ['exclude_without:choices.*.requirement', 'string', 'required_with:choices.*.text'],
//     'choices.*.requirement.season' => ['exclude_without:choices.*.requirement', 'string', 'required_if:mode,story'],
// ]
```

Laravel replaces the `*` of a reference with the index of the item being validated, so `min` looks at the `type`
of its own choice.

### Maps, key rules and "one of"

```php
RuleSchema::create(
    // {"dikkat": 40, "odak": 10}: keys are data, values follow the builder
    R::map('stats', R::numeric()->integer()->between(0, 100))->keys(R::string()->regex('/^[a-z_]+$/')),

    // a plain string or a {"tr": "...", "en": "..."} map
    R::oneOf('title', R::string()->max(200), R::map(values: R::string())),
);
```

- `R::map()` validates like `each()` (`stats.*`), and exports as an object: `Record<string, number>` in TypeScript,
  `additionalProperties` in JSON Schema. `->asMap()` turns any `R::array()->each(...)` into one.
- `->keys(builder)` checks every key; exported as `propertyNames`.
- `R::oneOf()` (or `->oneOf([...])` on any builder, also inside a macro) passes when one alternative passes;
  exported as `anyOf` / `A | B`. Messages: `rule-schema::validation.one_of` and `.keys` (English and Turkish).

---

## Multiple files & images

`R::images()` and `R::files()` validate an array of uploads in one line. They return an array builder (so `min` / `max`
limit the number of files); the optional callback configures each file.

```php
$rules = RuleSchema::create(
    R::images('gallery')->min(1)->max(5),
    R::images('photos', fn ($file) => $file->max(4096)->mimes(null, 'png', 'jpg')),
    R::files('attachments')->max(3),
)->getRules();

// [
//     'gallery'       => ['array', 'min:1', 'max:5'],
//     'gallery.*'     => ['file', 'image'],
//     'photos'        => ['array'],
//     'photos.*'      => ['file', 'image', 'max:4096', 'mimes:png,jpg'],
//     'attachments'   => ['array', 'max:3'],
//     'attachments.*' => ['file'],
// ]
```

---

## Enums, macros, custom rules

**Backed enums.** `inEnum()` adds Laravel's `Enum` rule; `notInEnum()` rejects every case of the enum.

```php
R::string('role')->required()->inEnum(UserRole::class);   // ['string', 'required', new Enum(UserRole::class)]
R::string('blocked_role')->notInEnum(UserRole::class);    // ['string', 'not_in:admin,user,editor']
```

**Macros.** Every builder is `Macroable`, so you can add your own rules once (for example in `AppServiceProvider::boot()`):

```php
use Alpayklncrsln\RuleSchema\BaseRuleBuilder;

BaseRuleBuilder::macro('tcKimlikNo', function (?string $message = null) {
    return $this->regex('/^[1-9][0-9]{9}[02468]$/', $message);
});

R::string('identity_number')->required()->tcKimlikNo('Invalid ID number.');
```

**Custom rule objects and closures** go through `custom()`:

```php
R::string('identity_number')->required()->custom(
    new ValidTcNo(),
    fn ($attribute, $value, $fail) => str_starts_with($value, '0') ? $fail('Cannot start with 0.') : null,
);
```

`rule()` appends any raw Laravel rule (a string, a rule object or a closure) as-is: `Rule::make('code')->rule('alpha:ascii')`. `prependRule()` puts one before all others.

---

## File groups & security helpers

| Method                 | What it does                                                                                    |
|------------------------|-------------------------------------------------------------------------------------------------|
| `imageOnly()`          | Common image types (from the `ImageMime` enum)                                                  |
| `audioOnly()`          | Common audio types (`AudioMime`)                                                                |
| `documentOnly()`       | PDF, DOC(X), XLS(X), PPT(X), TXT, RTF                                                           |
| `archiveOnly()`        | ZIP, TAR, GZ, RAR, 7Z                                                                           |
| `alphaDashOrSpace()`   | Letters, numbers, dashes, underscores and spaces; handy for display names                       |
| `noHtml()`             | Rejects any `<tag>`                                                                             |
| `passwordSecurity()`   | Laravel's `Password` rule object: `min`, `letters`, `mixedCase`, `numbers`, `symbols`, `uncompromised` |

```php
$rules = RuleSchema::create(
    R::file('cv')->documentOnly(),
    R::string('display_name')->required()->alphaDashOrSpace(),
    R::string('comment')->required()->noHtml('HTML tags are not allowed.'),
    R::string('password')->required()->passwordSecurity(min: 10, mixedCase: true, symbols: true),
)->getRules();
```

---

## Turkish rules & IBAN

Checksum-validated rules for Turkish forms, available on `R::string()` and `Rule::make()`:

```php
RuleSchema::create(
    R::string('tc')->required()->turkishIdentityNumber(),        // T.C. Kimlik No, both check digits
    R::string('tax_number')->turkishTaxNumber(),                 // Vergi Kimlik No (10 digits)
    R::string('iban')->required()->iban('TR'),                   // length + mod-97; iban() accepts any country
    R::string('phone')->turkishPhone(),                          // +90 532 123 45 67, 0212 123 45 67, ...
    R::string('mobile')->turkishPhone(mobileOnly: true),         // 5xx only
    R::string('plate')->turkishLicensePlate(),                   // 34 ABC 123, 06 AB 1234, 35 A 12345
);
```

Messages ship in English and Turkish (`rule-schema::validation.*`) and follow the app locale. Pass your own as the last argument: `->iban(message: 'IBAN is invalid.')`. Publish them with `php artisan vendor:publish --tag=rule-schema-translations`.

---

## Database rules (`unique` / `exists`)

On the typed builders, `unique()` and `exists()` create Laravel's rule objects. The column defaults to the attribute
name, and you can keep chaining query constraints:

```php
R::string('email')
    ->required()
    ->unique('users')               // unique:users,email
    ->where('status', 'active')
    ->whereNot('role', 'admin')
    ->whereNull('banned_at')
    ->withoutTrashed();             // also: whereNotNull(), onlyTrashed()
```

To ignore the current record on update, pass its id: `R::string('email')->unique('users', 'email', $user->id)`.

> `Rule::make()` keeps the 1.x behaviour and produces plain strings: `Rule::make('email')->unique('users', 'email')`
> gives `'unique:users,email'`.

---

## Conditional rules

`when()` / `unless()` add rules to a single field based on a runtime condition:

```php
R::string('bio')
    ->nullable()
    ->when($isPremium, fn ($rule) => $rule->max(1000))
    ->unless($isPremium, fn ($rule) => $rule->max(100));
```

To add or remove whole fields, use the [schema-level helpers](#schema-level-helpers).

---

## Field labels

Laravel writes "The product name field is required." for a field called `product_name`. Give it a readable name with `label()`; it ends up in Laravel's `attributes()`, so every message uses it:

```php
RuleSchema::create(
    R::string('product_name')->required()->label('Product name'),
    R::array('address')->children([
        R::string('city')->required()->label('City'),   // label of address.city
    ]),
);
// "The Product name field is required."
```

Labels work in Form Requests (`attributes()`), Livewire (`validationAttributes()`), `RuleSchema::validate()` and a single builder's `validate()` / `passes()`. Set several at once with `->labels(['email' => 'E-mail', 'name' => 'Name'])` on the schema.

---

## Sanitizing & casting input

Sanitizers run **after** validation passes and change the returned data. They work in `RuleSchemaRequest`,
`RuleSchema::validate()` and the builders' own `validate()`.

| Available on  | Methods                                                                                     |
|---------------|---------------------------------------------------------------------------------------------|
| every builder | `default($value)` (used when the value is `null`), `sanitize(callable)`, `transform(callable)` |
| `R::string()` | `trim()`, `lower()`, `upper()`, `stripTags()`, `slug()`                                     |
| `R::numeric()`| `castToInt()`, `castToFloat()`                                                              |
| `R::date()`   | `castToCarbon()`                                                                            |

```php
$data = RuleSchema::create(
    R::string('name')->required()->trim()->lower(),
    R::numeric('age')->nullable()->default(18)->castToInt(),
    R::date('published_at')->castToCarbon(),
    R::array('tags')->each(R::string()->trim()->lower()),
)->validate([
    'name' => '  JOHN  ',
    'age' => null,
    'published_at' => '2026-06-21',
    'tags' => ['  PHP ', ' Laravel '],
]);

// ['name' => 'john', 'age' => 18, 'published_at' => Carbon instance, 'tags' => ['php', 'laravel']]
```

---

## Validating without a request

Validate arrays in jobs, commands or listeners. A `ValidationException` is thrown on failure and the validated
(sanitized) data is returned on success:

```php
$data = RuleSchema::create(
    R::string('name')->required(),
    R::numeric('age')->required()->integer()->min(18),
)->validate(['name' => 'Alpay', 'age' => 25]);   // ['name' => 'Alpay', 'age' => 25]
```

Or validate a single value with any builder:

```php
R::string()->email()->passes('test@example.com');   // true
R::string()->email()->fails('not-an-email');        // true
R::string()->email()->validate('user@domain.com');  // 'user@domain.com' (throws if invalid)

R::array()->children([
    R::string('name')->required(),
    R::string('email')->required()->email(),
])->passes(['name' => 'Alpay', 'email' => 'alpay@example.com']); // true
```

---

## Testing your schemas

Assertions for schemas, builders, `RuleSchemaRequest` classes and presets. They report every validation error when they fail.

**Pest.** Register the expectations once in `tests/Pest.php`:

```php
\Alpayklncrsln\RuleSchema\Testing\PestExpectations::register();
```

```php
it('validates products', function () {
    expect(StoreProductRequest::class)
        ->toPassValidation(['name' => 'Desk Lamp', 'stock' => 3, 'price' => 49.9])
        ->toFailValidation(['stock' => -1], ['name', 'stock'])
        ->toFailValidation([], ['name' => 'The name field is required.'])
        ->toHaveRules(['name' => ['string', 'required', 'max:120']]);

    expect(UpdateProductRequest::class)->toFailValidation(['name' => 'Lamp'], 'sku', method: 'PUT');
});
```

**PHPUnit.** Use the `AssertsRuleSchema` trait:

```php
use Alpayklncrsln\RuleSchema\Testing\AssertsRuleSchema;

class ProductValidationTest extends TestCase
{
    use AssertsRuleSchema;

    public function test_products(): void
    {
        $this->assertSchemaPasses(StoreProductRequest::class, ['name' => 'Desk Lamp', 'stock' => 3, 'price' => 49.9])
            ->assertSchemaFails(StoreProductRequest::class, ['stock' => -1], ['name', 'stock'])
            ->assertSchemaRules(StoreProductRequest::class, ['stock' => ['numeric', 'required', 'integer', 'min:0']]);
    }
}
```

The helpers validate the request's `ruleSchema()` (rules, messages and labels). Logic you add in `prepareForValidation()`, `after()` or an overridden `messages()` / `attributes()` runs only in a real request: cover it with an HTTP test.

Need valid input to start from? `$schema->fake()` builds it: see [Fake data](#fake-data).

---

## Ready-made schemas and shortcuts

Schemas (return a `RuleSchema`, also available as `RuleSchema::login()` etc.):

| Method                       | Fields                                             |
|------------------------------|----------------------------------------------------|
| `R::login($remember = true, $emailExists = true)` | `email` (must exist in `users`; `emailExists: false` skips the check, so the form does not reveal which addresses have an account), `password`, `remember` |
| `R::register($confirmation = true)` | `name`, `email` (unique in `users`), `password` (+ `confirmed`) |
| `R::resetPassword()`         | `email` (must exist in `users`), `token`, `password` (+ `confirmed`) |
| `R::updatePassword()`        | `password` (+ `confirmed`)                         |
| `R::contact()`               | `name`, `email`, `message` (max 800), `isRead` (must be accepted) |
| `R::feedback()`              | `name`, `email`, `message` (max 800), `rating` (1–5) |

Combine them with your own fields:

```php
$rules = RuleSchema::create(
    R::login(),
    R::string('captcha_token')->required(),
)->getRules();
```

Field shortcuts (return a `Rule`, the attribute name is optional): `R::name()`, `R::email()`, `R::password()`,
`R::registerPassword()`, `R::phoneNumber()`, `R::postalCode()`, `R::uuid()`, `R::ulid()`, `R::url()`,
`R::image()` (image, max 2 MB), `R::text()` (max 16 000 chars), `R::longText()` (max 65 000 chars),
`R::images()` and `R::files()`.

---

## Schema-level helpers

These methods work on the whole schema, adding or removing fields:

```php
RuleSchema::create(R::string('title')->required())
    ->when($user->isAdmin(), R::string('internal_note')->nullable())  // add fields if true
    ->auth(R::string('display_name')->required())                     // only for logged-in users
    ->notAuth(R::string('captcha')->required())                       // only for guests
    ->existsMerge('title', R::string('slug')->required())             // add if 'title' is in the schema
    ->expect(['legacy_field'])                                        // remove fields
    ->bailed();                                                       // add 'bail' to every field
```

Different rules per HTTP method, handy when one Form Request serves both create and update:

```php
RuleSchema::create(R::string('title')->required())
    ->postSchema(R::string('slug')->required()->unique('posts'))     // POST only
    ->matchSchema(['PUT', 'PATCH'], R::string('slug')->sometimes())  // PUT or PATCH (default)
    ->deleteSchema(R::string('reason')->required());                 // DELETE only
```

`putSchema()` and `patchSchema()` exist as well.

---

## Livewire & Filament

Add `InteractsWithRuleSchema` and a `ruleSchema()` method. The trait provides `rules()` and `messages()`, so
`$this->validate()` just works.

```php
use Alpayklncrsln\RuleSchema\R;
use Alpayklncrsln\RuleSchema\RuleSchema;
use Alpayklncrsln\RuleSchema\Traits\InteractsWithRuleSchema;
use Livewire\Component;

class ProfileForm extends Component
{
    use InteractsWithRuleSchema;

    public string $name = '';
    public string $email = '';

    public function ruleSchema(): RuleSchema
    {
        return RuleSchema::create(
            R::string('name')->required(message: 'Name please.')->max(50),
            R::email(),
        );
    }

    public function submit(): void
    {
        $this->validate();
        // save…
    }
}
```


**Filament.** `fieldRules()` gives one field's own rules and `fieldMessages()` its custom messages. `filamentRules()`
resolves field references (`type`, `../title`, `/mode`) from the field's place in the form, also inside a Repeater
item (`data.choices.{uuid}`). `asRule()` turns a whole nested builder into one rule object (Filament calls closures in
`rules()` with its own injection, so it has to be an object); `'key_value'` reads KeyValue's `[{key, value}]` rows:

```php
$title = R::string('title')->required(message: 'Başlık şart.')->max(200);
TextInput::make('title')->rules($title->fieldRules())->validationMessages($title->fieldMessages());

Repeater::make('choices')->schema([
    Select::make('type')->options(['stat' => 'Stat', 'flag' => 'Flag']),
    TextInput::make('min')->rules(R::numeric('min')->requiredIf('type', ['stat'])->filamentRules()),
]);

KeyValue::make('stats')->rules([
    R::map('stats', R::numeric()->between(0, 100))->keys(R::string()->regex('/^[a-z_]+$/'))->asRule('key_value'),
]);

Textarea::make('settings')->rules([
    R::array('settings')->children([R::string('theme')->required()])->asRule('json_decode'),
]);
```

---

## Multi-step forms

`MultiStepSchema` picks the rules of the current step from a request parameter:

```php
use Alpayklncrsln\RuleSchema\Default\MultiStepSchema;

$rules = MultiStepSchema::make('step')          // reads $request->input('step')
    ->step(1, R::string('name')->required(), R::email())
    ->step(2, R::password())
    ->getRules();
```

---

## Rules from a model / database table

Generate rules from a table's columns (type, length, nullability):

```php
$rules = RuleSchema::model(Product::class)->getRules();
```

---

## JSON Schema, OpenAPI & TypeScript

Describe the same rules to API documentation and to your frontend.

```php
$schema = (new StoreProductRequest)->ruleSchema();

$schema->toJsonSchema('Product');      // JSON Schema draft 2020-12
$schema->toOpenApiSchema('Product');   // OpenAPI 3.1 schema object (e.g. a request body)
$schema->toTypeScript('ProductForm');  // export interface ProductForm { ... }
```

For the [complete example](#a-complete-example) `toTypeScript()` returns:

```ts
export interface ProductForm {
    name: string;
    description?: string | null;
    stock: number;
    price: number;
    active?: boolean | null;
    released_at?: string | null;
    tags?: string[] | null;
}
```

Types, `required`, `nullable`, lengths, ranges, `in` / enums, formats (email, uri, uuid, date, …), patterns, file types, nested `children()` / `each()`, labels (as `title`) and `confirmed` fields are exported. Rules without an equivalent (`exists`, `unique`, `required_if`, …) are kept in `x-laravel-rules` when you pass `withLaravelRules: true`.

A field the exporters cannot infer (a `custom()` rule, a macro) can describe itself:
`->typeHint(ts: 'string | Record<string, string>', jsonSchema: ['type' => ['string', 'object']])`. A plain `array`
field without `each()` / `children()` exports as `Record<string, unknown> | unknown[]` (`array` / `object`), since
Laravel accepts both; add the `list` rule for a list. Fields with `sometimes` or `exclude*` rules are optional keys.
Fields left out by `excludeIf()` / `excludeUnless()` on a sibling become a union, and `if` / `else` in JSON Schema:

```php
RuleSchema::create(
    R::string('device_id')->required(),
    Rule::make('deleted')->boolean(),
    R::numeric('season_index')->required()->integer()->excludeIf('deleted', ['true']),
)->toTypeScript('SyncSave');

// export type SyncSave = {
//     device_id: string;
//     deleted?: boolean;
// } & ({ deleted: true } | {
//     season_index: number;
//     deleted?: false;
// });
```

From the command line:

```bash
php artisan rule-schema:export StoreProductRequest                  # JSON Schema
php artisan rule-schema:export StoreProductRequest --format=openapi
php artisan rule-schema:export --output=public/openapi.json         # every request as one OpenAPI document
php artisan rule-schema:typescript                                  # resources/js/types/rule-schema.d.ts
```

---

## Fake data

`fake()` returns input that passes the schema, for tests, seeders and API examples:

```php
$data = (new StoreProductRequest)->ruleSchema()->fake(['name' => 'Desk Lamp']);  // overrides use dot notation

$this->postJson('/api/products', $data)->assertCreated();
```

It respects types, lengths (counted in characters, like Laravel), ranges, `in` / enums, formats, `regex` (values are generated from the pattern, varied on every call; a pattern it cannot satisfy throws an exception naming the field instead of returning invalid data), dates (`after`, `before`, `date_format`), files (`image`, `mimes`, size, `dimensions`), nested arrays, `confirmed` and `same`, and generates valid T.C. identity numbers, tax numbers, IBANs, phone numbers and plates. Values checked against the database (`exists`, `unique`) or the network (`email:dns`) cannot be guaranteed: override them. `php artisan rule-schema:fake StoreProductRequest` prints an example.

---

## Artisan commands

| Command                                         | What it does                                                         |
|-------------------------------------------------|----------------------------------------------------------------------|
| `php artisan make:rule-schema SignupRequest`    | An empty `RuleSchemaRequest` in `app/Http/Requests`                  |
| `php artisan make:rule-schema Product --m`      | `ProductRequest`, prefilled from the `App\Models\Product` table      |
| `php artisan rule-schema:auth all`              | `Login`, `Register`, `ResetPassword` and `UpdatePassword` requests in `app/Http/Requests/Auth` |
| `php artisan rule-schema:auth login`            | Only one of them (`login`, `register`, `reset-password`, `update-password`) |
| `php artisan rule-schema:show StoreProductRequest` | Prints the compiled rules, labels and messages (`--method=PUT`, `--json`); lists every request without an argument |
| `php artisan rule-schema:convert OldRequest`    | Converts a classic `FormRequest` (or a JSON object of rules) to RuleSchema code, verified to compile to the same rules |
| `php artisan rule-schema:export StoreProductRequest` | JSON Schema or OpenAPI (`--format=openapi`, `--output=`) |
| `php artisan rule-schema:typescript`            | TypeScript types for every request in `resources/js/types/rule-schema.d.ts` |
| `php artisan rule-schema:fake StoreProductRequest` | Example data that passes the request |

> With `--m`, pass the **model** name (`Product`), not the request name. The model must use a table that exists.

**Generated code.** `php artisan make:rule-schema Product --m` on the `products` table above writes `app/Http/Requests/ProductRequest.php`:

```php
class ProductRequest extends RuleSchemaRequest
{
    public function ruleSchema(): RuleSchema
    {
        return RuleSchema::create([
            Rule::make('name')->required()->string(),          // ->max(120) on MySQL / PostgreSQL
            Rule::make('description')->nullable()->string(),
            Rule::make('stock')->required()->integer(),
            Rule::make('price')->required()->numeric(),
            Rule::make('active')->required()->boolean(),
            Rule::make('released_at')->nullable()->date()
        ]);
    }
}
```

---

## AI assistants (Boost & MCP)

Rule Schema ships with everything an AI coding assistant needs to write correct schemas instead of falling back to `'required|string'` arrays.

**Guidelines and skill for Laravel Boost.** If you use [Laravel Boost](https://laravel.com/docs/boost), run `php artisan boost:install` (or `boost:update`) and select `alpayklncrsln/rule-schema`. Boost adds the package guideline to `CLAUDE.md` / `AGENTS.md` and installs the `rule-schema-development` skill with the full API. Both files live in `resources/boost` and every method and sample in them is checked by the test suite.

**MCP server.** With [`laravel/mcp`](https://github.com/laravel/mcp) installed (Laravel 12.41+), the package registers a local MCP server named `rule-schema`:

```bash
composer require laravel/mcp
php artisan mcp:start rule-schema
```

Add it to your assistant, for example in `.mcp.json`:

```json
{
    "mcpServers": {
        "rule-schema": {
            "command": "php",
            "args": ["artisan", "mcp:start", "rule-schema"]
        }
    }
}
```

| Tool | What it does |
|------|--------------|
| `list-schemas` | Lists every `RuleSchemaRequest` in `app/Http/Requests` with its fields, plus the presets. |
| `show-rules` | Shows the exact Laravel rules and messages a request (or `preset:login`, …) compiles to, for a given HTTP method. |
| `validate-data` | Validates a JSON payload against a request without an HTTP call and returns the errors or the sanitized data. |
| `convert-rules` | Converts classic `'required\|string\|max:255'` rules to builder code. Each method is checked to compile back to the original rule; anything else stays as `->rule('...')`. |
| `generate-rules-from-model` | Drafts a schema from a model's database columns. Writes no files. |
| `export-json-schema` | Returns JSON Schema, an OpenAPI schema or a TypeScript interface for a request. |
| `fake-data` | Returns example input that passes a request. |

All tools are read-only. `validate-data` runs `exists` / `unique` rules against your configured database. To turn the server off, publish the config (`php artisan vendor:publish --tag=rule-schema-config`) and set `mcp.enabled` to `false`.

---

## Rule reference

Every rule method with a realistic call and the exact Laravel rule it compiles to. The rows are generated from the code and **every row is executed by** `tests/Features/ReadmeReferenceTest.php`, so this table cannot drift from the package.

The last argument of every method is an optional custom message, e.g. `->max(255, 'Too long.')`. The type rule each typed builder adds (`string`, `numeric`, …) is left out of the *Produces* column.

<details>
<summary><b>Rules available on every builder</b> (50)</summary>

`exclude*` rules are always placed first in the compiled list, wherever you call them: Laravel only skips a field's other rules for an exclude rule that comes before them.

Shown on `R::string('f')`; identical on `R::numeric()`, `R::date()`, `R::file()`, `R::array()` and `Rule::make()`.

| Call | Produces |
|------|----------|
| `->required()` | `required` |
| `->required(false)` | *(no rule)* |
| `->nullable()` | `nullable` |
| `->sometimes()` | `sometimes` |
| `->bail()` | `bail` |
| `->accepted()` | `accepted` |
| `->acceptedIf('terms', 'yes')` | `accepted_if:terms,yes` |
| `->declined()` | `declined` |
| `->declinedIf('newsletter', 'no')` | `declined_if:newsletter,no` |
| `->boolean()` | `boolean` |
| `->confirmed()` | `confirmed` |
| `->same('password')` | `same:password` |
| `->different('old_password')` | `different:old_password` |
| `->in(['draft', 'published'])` | `in:draft,published` |
| `->notIn(['admin', 'root'])` | `not_in:admin,root` |
| `->distinct()` | `distinct` |
| `->distinctIgnoreCase()` | `distinct:ignore_case` |
| `->requiredIf('type', ['company'])` | `required_if:type,company` |
| `->requiredUnless('type', ['person'])` | `required_unless:type,person` |
| `->requiredWith(['phone'])` | `required_with:phone` |
| `->requiredWithAll(['street', 'city'])` | `required_with_all:street,city` |
| `->requiredWithout(['email'])` | `required_without:email` |
| `->requiredWithoutAll(['email', 'phone'])` | `required_without_all:email,phone` |
| `->requiredIfAccepted(['terms'])` | `required_if_accepted:terms` |
| `->requiredIfDeclined(['newsletter'])` | `required_if_declined:newsletter` |
| `->requiredArrayKeys(['id', 'name'])` | `required_array_keys:id,name` |
| `->present()` | `present` |
| `->presentIf('type', ['company'])` | `present_if:type,company` |
| `->presentUnless('type', ['person'])` | `present_unless:type,person` |
| `->presentWith(['phone'])` | `present_with:phone` |
| `->presentWithAll(['street', 'city'])` | `present_with_all:street,city` |
| `->prohibited()` | `prohibited` |
| `->prohibitedIf('type', ['person'])` | `prohibited_if:type,person` |
| `->prohibitedUnless('type', ['company'])` | `prohibited_unless:type,company` |
| `->prohibits(['coupon'])` | `prohibits:coupon` |
| `->exclude()` | `exclude` |
| `->excludeIf('type', ['manual'])` | `exclude_if:type,manual` |
| `->excludeUnless('type', ['online'])` | `exclude_unless:type,online` |
| `->excludeWith('coupon')` | `exclude_with:coupon` |
| `->excludeWithout('coupon')` | `exclude_without:coupon` |
| `->filled()` | `filled` |
| `->inArray('roles.*')` | `in_array:roles.*` |
| `->prohibitedIfAccepted(['guest'])` | `prohibited_if_accepted:guest` |
| `->prohibitedIfDeclined(['terms'])` | `prohibited_if_declined:terms` |
| `->missing()` | `missing` |
| `->missingIf('type', 'guest')` | `missing_if:type,guest` |
| `->missingUnless('type', 'member')` | `missing_unless:type,member` |
| `->missingWith(['token'])` | `missing_with:token` |
| `->exists('users', 'email')` | `exists:users,email` |
| `->unique('users', 'email')` | `unique:users,email,NULL,id` |

</details>

<details>
<summary><b>`R::string()`</b> (40)</summary>

Rule objects are shown by class name: `new Password(...)` is Laravel's `Password` rule, the Turkish rules are classes in `Alpayklncrsln\RuleSchema\Rules`.

| Call | Produces |
|------|----------|
| `->min(3)` | `min:3` |
| `->max(255)` | `max:255` |
| `->between(3, 30)` | `between:3,30` |
| `->size(11)` | `size:11` |
| `->email()` | `email` |
| `->email(rfcCheck: true, dnsCheck: true)` | `email:rfc,dns` |
| `->email(rfcCheck: true, strictCheck: true, spoofCheck: true)` | `email:rfc,strict,spoof` |
| `->url(['https'])` | `url:https` |
| `->urlHttp()` | `url:http` |
| `->urlHttps()` | `url:https` |
| `->urlHttpAndHttps()` | `url:http,https` |
| `->activeUrl()` | `active_url` |
| `->uuid()` | `uuid` |
| `->ulid()` | `ulid` |
| `->hexColor()` | `hex_color` |
| `->timezone()` | `timezone:all` |
| `->timezone('per_country,TR')` | `timezone:per_country,TR` |
| `->alpha()` | `alpha` |
| `->alphaAscii()` | `alpha:ascii` |
| `->alphaNumeric()` | `alpha_num` |
| `->alphaNumericAscii()` | `alpha_num:ascii` |
| `->alphaDash()` | `alpha_dash` |
| `->alphaDash('ascii')` | `alpha_dash:ascii` |
| `->alphaDashOrSpace()` | `regex:/^[\pL\pM\pN_-]+(?:\s+[\pL\pM\pN_-]+)*$/u` |
| `->uppercase()` | `uppercase` |
| `->lowercase()` | `lowercase` |
| `->regex('/^TR\d{24}$/')` | `regex:/^TR\d{24}$/` |
| `->notRegex('/\s/')` | `not_regex:/\s/` |
| `->noHtml()` | `not_regex:/<[^>]*>/` |
| `->startsWith(['https://'])` | `starts_with:https://` |
| `->endsWith(['.com', '.net'])` | `ends_with:.com,.net` |
| `->doesntStartWith(['admin'])` | `doesnt_start_with:admin` |
| `->doesntEndWith(['.exe'])` | `doesnt_end_with:.exe` |
| `->currentPassword()` | `current_password` |
| `->passwordSecurity(min: 12, mixedCase: true, numbers: true, symbols: true)` | `new Password(...)` |
| `->turkishIdentityNumber()` | `TurkishIdentityNumber` |
| `->turkishTaxNumber()` | `TurkishTaxNumber` |
| `->iban('TR')` | `Iban` |
| `->turkishPhone(mobileOnly: true)` | `TurkishPhone` |
| `->turkishLicensePlate()` | `TurkishLicensePlate` |

</details>

<details>
<summary><b>`R::numeric()`</b> (16)</summary>

| Call | Produces |
|------|----------|
| `->integer()` | `integer` |
| `->min(1)` | `min:1` |
| `->max(100)` | `max:100` |
| `->between(1, 5)` | `between:1,5` |
| `->size(10)` | `size:10` |
| `->decimal(2)` | `decimal:2` |
| `->decimal(0, 2)` | `decimal:0,2` |
| `->digits(5)` | `digits:5` |
| `->digitsBetween(4, 6)` | `digits_between:4,6` |
| `->minDigits(3)` | `min_digits:3` |
| `->maxDigits(10)` | `max_digits:10` |
| `->multipleOf('0.5')` | `multiple_of:0.5` |
| `->gt('min_price')` | `gt:min_price` |
| `->gte('min_price')` | `gte:min_price` |
| `->lt('max_price')` | `lt:max_price` |
| `->lte('max_price')` | `lte:max_price` |

</details>

<details>
<summary><b>`R::date()`</b> (10)</summary>

| Call | Produces |
|------|----------|
| `->dateFormat('Y-m-d H:i')` | `date_format:Y-m-d H:i` |
| `->dateEquals('today')` | `date_equals:today` |
| `->after('today')` | `after:today` |
| `->before('2030-01-01')` | `before:2030-01-01` |
| `->afterDate('start_date')` | `after:start_date` |
| `->beforeDate('end_date')` | `before:end_date` |
| `->afterDateYesterday()` | `after:yesterday` |
| `->afterDateTomorrow()` | `after:tomorrow` |
| `->beforeDateYesterday()` | `before:yesterday` |
| `->beforeDateTomorrow()` | `before:tomorrow` |

</details>

<details>
<summary><b>`R::file()`</b> (16)</summary>

File sizes are in kilobytes.

| Call | Produces |
|------|----------|
| `->image()` | `image` |
| `->max(2048)` | `max:2048` |
| `->min(10)` | `min:10` |
| `->between(10, 2048)` | `between:10,2048` |
| `->size(512)` | `size:512` |
| `->mimes(null, 'pdf', 'docx')` | `mimes:pdf,docx` |
| `->extensions(['pdf', 'docx'])` | `extensions:pdf,docx` |
| `->mimetypes(null, 'application/pdf')` | `mimetypes:application/pdf` |
| `->mimeAndMimetypes(null, FileMime::PDF, FileMime::DOCX)` | `mimes:pdf,docx` `mimetypes:application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document` |
| `->dimensions('min_width=100,ratio=3/2')` | `dimensions:min_width=100,ratio=3/2` |
| `->dimensionsImageWidthHeight(800, 600)` | `image` `dimensions:width=800,height=600` |
| `->dimensionsImageMinWidthMinHeight(200, 200)` | `image` `dimensions:min_width=200,min_height=200` |
| `->imageOnly()` | `mimes:png,jpg,jpeg,gif,svg,webp,avif,bmp,ico,tiff,apng` |
| `->documentOnly()` | `mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,txt,rtf` |
| `->archiveOnly()` | `mimes:zip,tar,gz,rar,7z` |
| `->audioOnly()` | `mimes:aac,mid,midi,mp3,opus,oga,wav,weba` |

</details>

<details>
<summary><b>`R::array()`</b> (8)</summary>

`doesntContain()` and `inArrayKeys()` need Laravel 12 or newer.

Plus [`children()` / `each()`](#nested-arrays-children--each) for the items.

| Call | Produces |
|------|----------|
| `->min(1)` | `min:1` |
| `->max(10)` | `max:10` |
| `->between(1, 10)` | `between:1,10` |
| `->size(3)` | `size:3` |
| `->requiredArrayKeys(['id', 'qty'])` | `required_array_keys:id,qty` |
| `->doesntContain(['admin'])` | `doesnt_contain:admin` |
| `->inArrayKeys(['id', 'sku'])` | `in_array_keys:id,sku` |
| `->distinct()` | `distinct` |

</details>

<details>
<summary><b>`Rule::make()` only</b> (10)</summary>

The classic builder has every method above (without adding a type rule) plus these. Note that its `exists()` / `unique()` produce plain strings.

| Call | Produces |
|------|----------|
| `->json()` | `json` |
| `->ip()` | `ip` |
| `->ipv4()` | `ipv4` |
| `->ipv6()` | `ipv6` |
| `->macAddress()` | `mac_address` |
| `->exists('users', 'email')` | `exists:users,email` |
| `->unique('users', 'email')` | `unique:users,email` |
| `->unique('users', 'email', '5')` | `unique:users,email,5` |
| `->rule('alpha:ascii')` | `alpha:ascii` |
| `->array()->contains(['admin'])` | `array` `contains:admin` |

</details>

### Shortcut fields: exact output

| Call | Attribute | Produces |
|------|-----------|----------|
| `R::name()` | `name` | `required` `string` `max:255` |
| `R::name('title', unique: 'posts')` | `title` | `required` `string` `max:255` `unique:posts,title` |
| `R::email()` | `email` | `required` `email` |
| `R::password()` | `password` | `required` `min:8` `max:255` |
| `R::registerPassword()` | `password` | `required` `min:8` `max:255` `confirmed` |
| `R::phoneNumber()` | `phone_number` | `required` `string` `regex:/^(\+?\d{1,3}[- ]?)?\d{10}$/` `min:10` `max:15` |
| `R::postalCode()` | `postal_code` | `required` `regex:/^\d{5}(-\d{4})?$/` |
| `R::uuid()` | `uuid` | `required` `string` `uuid` |
| `R::ulid()` | `ulid` | `ulid` `string` `required` |
| `R::url()` | `url` | `url:http,https` |
| `R::image()` | `image` | `image` `max:2048` |
| `R::text()` | `text` | `required` `string` `max:16000` |
| `R::longText(isRequired: false)` | `long_text` | `nullable` `string` `max:65000` |

### Ready-made schemas: exact output

```php
R::login()->getRules();
// 'email'    => ['required', 'email', 'max:255', 'exists:users,email'],
// 'password' => ['required', 'min:8', 'max:255'],
// 'remember' => ['nullable', 'boolean'],

R::register()->getRules();
// 'name'     => ['required', 'max:255'],
// 'email'    => ['required', 'email', 'max:255', 'unique:users,email'],
// 'password' => ['required', 'min:8', 'max:255', 'confirmed'],

R::resetPassword()->getRules();
// 'email'    => ['required', 'email', 'max:255', 'exists:users,email'],
// 'token'    => ['required', 'string'],
// 'password' => ['required', 'min:8', 'max:255', 'confirmed'],

R::updatePassword()->getRules();
// 'password' => ['required', 'min:8', 'max:255', 'confirmed'],

R::contact()->getRules();
// 'name'    => ['required', 'max:255'],
// 'email'   => ['required', 'email:dns', 'max:255'],
// 'message' => ['required', 'max:800'],
// 'isRead'  => ['required', 'boolean', 'accepted'],

R::feedback()->getRules();
// 'name'    => ['required', 'max:255'],
// 'email'   => ['required', 'email:dns', 'max:255'],
// 'message' => ['required', 'max:800'],
// 'rating'  => ['required', 'numeric', 'between:1,5'],
```

---

## Upgrading from 1.x

2.0 is a major release. Most 1.x code keeps working, but check these changes:

- **PHP 8.3+ and Laravel 11+** are required.
- **Message keys are snake_case**, matching Laravel's rule names: a message for `acceptedIf()` is now stored as
  `field.accepted_if` (was `field.acceptedIf`). Update custom translation keys if you relied on the old ones.
- **`email()` flags** are joined with commas in a fixed order: `email(true, true)` produces `email:rfc,dns`
  (was the invalid `email:dnsrfc`).
- `doesntStartWith()` / `doesntEndWith()` now produce the correct `doesnt_start_with` / `doesnt_end_with` rules, and
  `dateTime()` produces `date` instead of the non-existent `datetime` rule.
- `DefaultRule::phoneNumber()` validates as a `string`, so `min:10` / `max:15` check the length.
- `R::image()` / `DefaultRule::file()` use `max:2048` instead of `size:2048`.

See the [changelog](CHANGELOG.md) for the full list.

---

## Testing

```bash
composer test      # Pest
composer analyse   # PHPStan
composer lint      # Laravel Pint
```

The suite runs on PHP 8.3 and 8.4 against Laravel 11, 12 and 13. Every example in this README is executed by
`tests/Features/ReadmeExamplesTest.php`.

## Contributing

Issues and pull requests are welcome on [GitHub](https://github.com/alpayklncrsln/rule-schema). Please add a test for
any change in behaviour and run `composer test` and `composer analyse` before opening a PR.

## License

MIT. See [LICENSE.md](LICENSE.md).
