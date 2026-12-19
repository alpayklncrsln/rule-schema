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
- [Typed builders](#typed-builders)
- [Nested arrays (`children` & `each`)](#nested-arrays-children--each)
- [Multiple files & images](#multiple-files--images)
- [Enums, macros, custom rules](#enums-macros-custom-rules)
- [File groups & security helpers](#file-groups--security-helpers)
- [Database rules (`unique` / `exists`)](#database-rules-unique--exists)
- [Conditional rules](#conditional-rules)
- [Sanitizing & casting input](#sanitizing--casting-input)
- [Validating without a request](#validating-without-a-request)
- [Ready-made schemas and shortcuts](#ready-made-schemas-and-shortcuts)
- [Schema-level helpers](#schema-level-helpers)
- [Livewire & Filament](#livewire--filament)
- [Multi-step forms](#multi-step-forms)
- [Rules from a model / database table](#rules-from-a-model--database-table)
- [Artisan commands](#artisan-commands)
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
composer require alpayklncrsln/rule-schema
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

## Typed builders

| Builder         | Adds      | Highlights                                                                                                       |
|-----------------|-----------|------------------------------------------------------------------------------------------------------------------|
| `R::string()`   | `string`  | `email`, `url`, `uuid`, `ulid`, `regex`, `alpha*`, `startsWith`, `noHtml`, `passwordSecurity`, `trim`, `lower`… |
| `R::numeric()`  | `numeric` | `integer`, `decimal`, `digits`, `digitsBetween`, `multipleOf`, `gt/gte/lt/lte`, `castToInt`, `castToFloat`       |
| `R::date()`     | `date`    | `dateFormat`, `after`, `before`, `afterDateYesterday`, `beforeDateTomorrow`, `dateEquals`, `castToCarbon`        |
| `R::file()`     | `file`    | `image`, `mimes`, `mimetypes`, `dimensions`, `imageOnly`, `documentOnly`, `audioOnly`, `archiveOnly`             |
| `R::array()`    | `array`   | `children`, `each`, `requiredArrayKeys`, `distinct`                                                              |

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

`rule()` appends any raw Laravel rule (a string, a rule object or a closure) as-is: `Rule::make('code')->rule('alpha:ascii')`.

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

## Ready-made schemas and shortcuts

Schemas (return a `RuleSchema`, also available as `RuleSchema::login()` etc.):

| Method                       | Fields                                             |
|------------------------------|----------------------------------------------------|
| `R::login($remember = true)` | `email` (must exist in `users`), `password`, `remember` |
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

## Artisan commands

| Command                                         | Creates                                                              |
|-------------------------------------------------|----------------------------------------------------------------------|
| `php artisan make:rule-schema SignupRequest`    | An empty `RuleSchemaRequest` in `app/Http/Requests`                  |
| `php artisan make:rule-schema Product --m`      | `ProductRequest`, prefilled from the `App\Models\Product` table      |
| `php artisan rule-schema:auth all`              | `Login`, `Register`, `ResetPassword` and `UpdatePassword` requests in `app/Http/Requests/Auth` |
| `php artisan rule-schema:auth login`            | Only one of them (`login`, `register`, `reset-password`, `update-password`) |

> With `--m`, pass the **model** name (`Product`), not the request name. The model must use a table that exists.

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
