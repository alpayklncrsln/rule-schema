# Changelog

All notable changes to `rule-schema` will be documented in this file.

## Unreleased

### Fixed

- `make:rule-schema Admin/Product` wrote the class to `app/Http/Requests/Admin` with the namespace `App\Http\Requests\Product`, so it could not be autoloaded. The namespace now follows the folder (`App\Http\Requests\Admin`), at any depth.
- `rule-schema:auth:all --force` deleted everything in `app/Http/Requests/Auth`, including your own requests. It now replaces only the four files it generates.

### Changed

- `R::login()` no longer adds `exists:users,email` to `email`: the separate error revealed which addresses have an account. Unknown addresses now reach your login attempt and should get the same "invalid credentials" answer as a wrong password. To keep the old check, define the `email` field yourself with `->exists('users', 'email')`.

## v2.5.0 - 2026-12-20

### Fixed

- **Field references inside `children()`** (`requiredIf('type')`, `same`, `gte`, `requiredWith`, `exclude_if` …) now point at the sibling field instead of a root field with the same name, which silently never matched. `../name` reaches one object up, `/name` the root. Full paths keep working.
- **Optional objects**: the children of an object marked `nullable()`, `sometimes()` or the new `whenPresent()` are only checked when the object is given (`exclude_without:<object>` is prepended). Objects without such a marker behave as before.
- **`fake()` and regex**: values are generated from the pattern (classes, quantifiers, groups, alternation, `\d \w \p{Ll}` …) and vary between calls; a pattern that cannot be satisfied throws an exception naming the field instead of returning `"value"`. Overridden fields are not generated. Lengths are counted with `mb_strlen`, like Laravel.
- **TypeScript / JSON Schema**: a plain `array` field is `Record<string, unknown> | unknown[]` (`["array", "object"]`); `list` keeps `unknown[]`. Fields with `exclude*` or `sometimes` rules are optional keys. Empty field schemas are written as `{}` instead of `[]`.

### Added

- `R::map()` / `->asMap()`: objects whose keys are data; exported as `Record<string, T>` / `additionalProperties`.
- `->keys(builder)`: validates every key of an array; exported as `propertyNames`.
- `R::oneOf()` / `->oneOf([...])`: the value must pass one of several builders; exported as `anyOf` / a union.
- `->typeHint(ts:, jsonSchema:)` for fields the exporters cannot infer (custom rules, macros).
- Filament: `->fieldRules($scopes)`, `->fieldMessages()`, `->filamentRules()` (references resolved from the field's place, also in a Repeater) and `->asRule($decode)` (`'json_decode'`, `'key_value'` for KeyValue rows).
- TypeScript / JSON Schema: fields left out by `excludeIf()` / `excludeUnless()` on a sibling export as a discriminated union / `if`-`else`.
- `->prependRule()` puts a raw rule before all others.

## v2.4.0 - 2026-12-19

### Added

- Methods for the Laravel rules that had none: `exclude()`, `excludeIf()`, `excludeUnless()`, `excludeWith()`, `excludeWithout()`, `filled()`, `inArray()`, `prohibitedIfAccepted()`, `prohibitedIfDeclined()` on every builder, `extensions()` on file builders and `doesntContain()` / `inArrayKeys()` (Laravel 12+) on array builders. `exclude*` rules are always compiled first, so Laravel skips the field's other rules.
- `rule-schema:convert`, JSON Schema export and fake data understand the new rules.

## v2.3.0 - 2026-12-19

### Added

- **Field labels**: `->label('Product name')` on any builder and `->labels([...])` on a schema. Labels are used in validation messages through Form Request `attributes()`, Livewire `validationAttributes()`, `RuleSchema::validate()` and builder `validate()` / `passes()`; nested labels get their full path.
- **Turkish rules**: `turkishIdentityNumber()`, `turkishTaxNumber()`, `iban(?country)`, `turkishPhone(mobileOnly)` and `turkishLicensePlate()` with checksum validation and English / Turkish messages (`rule-schema::validation.*`).
- **Testing helpers**: Pest expectations `toPassValidation()`, `toFailValidation()`, `toHaveRules()` (`PestExpectations::register()`) and the PHPUnit trait `AssertsRuleSchema`. They accept schemas, builders, `RuleSchemaRequest` classes and presets.
- **Export**: `RuleSchema::toJsonSchema()`, `toOpenApiSchema()` and `toTypeScript()`; commands `rule-schema:export` (JSON Schema / OpenAPI document) and `rule-schema:typescript`.
- **Fake data**: `$schema->fake($overrides)` and `rule-schema:fake` generate input that passes a schema.
- **Commands** `rule-schema:show` (compiled rules, labels, messages) and `rule-schema:convert` (classic FormRequest or JSON rules to RuleSchema code).
- MCP tools `export-json-schema` and `fake-data`; `show-rules` also returns labels.

### Compatibility

- `RuleSchemaRequest::attributes()` is declared without a return type, like Laravel's `FormRequest::attributes()`, so existing requests that override it untyped keep working.
- Livewire components keep their `$validationAttributes` property: it is merged over the schema's labels.
- `RuleSchema::add()` now also copies the builder's messages and label.

### Documentation

- README: the `timezone('per_country')` example threw at validation time (Laravel needs a country code) and `contains()` was listed as a string rule (Laravel's `contains` checks array values). Both rows are corrected.

## v2.2.0 - 2026-12-19

### Added

- **MCP server** for AI assistants (requires `laravel/mcp`, registered as `rule-schema`): `list-schemas`, `show-rules`, `validate-data`, `convert-rules` and `generate-rules-from-model`. All tools are read-only; disable with the `rule-schema.mcp.enabled` config option.
- **Laravel Boost guideline and skill** in `resources/boost`: `boost:install` adds the package guideline and the `rule-schema-development` skill. Every method and sample they mention is verified by the test suite.
- `Support\RuleStringConverter` converts classic rule strings to builder code and verifies that the result compiles to the same rules.
- `Support\ModelRuleGenerator` (shared by `make:rule-schema --m` and the MCP server) and `Support\SchemaInspector`.

### Fixed

- `dimensionsImageWidthHeight()` and `dimensionsImageMinWidthMinHeight()` produced `dimensions:width:800,height:600`; Laravel expects `key=value`, so the image size was never checked. They now produce `dimensions:width=800,height=600`.

### Documentation

- README (EN + TR): full rule reference with the exact compiled output of every method, exact output of every shortcut field and ready-made schema, a complete example (migration, Form Request, controller, feature test) and the code `make:rule-schema --m` generates. Every reference row is executed by `tests/Features/ReadmeReferenceTest.php`.

## v2.1.0 - 2026-12-19

### Changed

- Rule methods shared by `Rule` and the typed builders now live once in traits under `src/Concerns` (`StringRules`, `NumericRules`, `DateRules`, `FileRules`, `ArrayRules`, `SizeRules`); `Rule` shrank from ~940 to ~90 lines. Rule output, messages and method signatures are unchanged (verified method by method against v2.0.0).
- Fluent methods return `static` instead of `self`, so chained calls keep the concrete builder type for IDE autocompletion and static analysis.

### Fixed

- `RuleSchemaRequest::validated()` and `safe()` now return the sanitized values (they returned the raw input; only `input()` was sanitized).
- `make:rule-schema --m` reads columns through Laravel's cross-database `Schema::getColumns()` instead of driver-specific SQL. The old code looked for a non-existent `mssql` driver (SQL Server is `sqlsrv`), ignored nullability on PostgreSQL, and on SQLite added no `numeric` rule for decimals and `integer` instead of `boolean` for booleans.
- `matchSchema()` never matched with its default `['put', 'patch']` methods.
- `R::image()` / `DefaultRule::file()` used `size:2048` (exactly 2 MB); they now use `max:2048`.
- `R::resetPassword()` validated the token with `exists:password_resets,token`, which never passes on Laravel 11+; the token is now `required|string`.
- `alpha()`, `alphaNumeric()` and `alphaDash()` can be called without an argument.
- Compiled rule lists no longer contain gaps when a rule is disabled (e.g. `required(false)`).

### Documentation

- README rewritten (EN + TR): Form Request usage, schema-level helpers, upgrade guide, corrected examples. Every example is executed by `tests/Features/ReadmeExamplesTest.php`.

## v2.0.0 - 2026-12-19

### Breaking changes

- Requires PHP 8.3+ and Laravel 11, 12 or 13 (PHP 8.2 and Laravel 10 dropped).
- Custom message keys are always stored under Laravel's snake_case rule name (e.g. `field.accepted_if`, not `field.acceptedIf`).
- `email()` flags are joined with commas in the order `rfc,strict,dns,spoof,<extra>`.
- `RuleSchema::create()` / `merge()` / `when()` / `existsMerge()` accept any `BaseRuleBuilder` (not only `Rule`).

### Added

- Type-safe fluent builders via the `R` facade: `R::string()`, `R::numeric()`, `R::date()`, `R::file()`, `R::array()`.
- Nested array / JSON validation with `children()` and `each()`; `R::images()` / `R::files()` for multi-upload inputs.
- Direct value validation: `validate()`, `passes()`, `fails()` on any builder.
- `inEnum()` / `notInEnum()`, fluent database modifiers after `unique()` / `exists()`, `when()` / `unless()`, `custom()`.
- File-type and security shortcuts: `imageOnly()`, `audioOnly()`, `documentOnly()`, `archiveOnly()`, `noHtml()`, `passwordSecurity()`.
- Data sanitization & casting (transformers) with `RuleSchemaRequest` integration.
- `InteractsWithRuleSchema` trait for Livewire / Filament.
- Compiled rule/message memoization; builders are `Macroable`.
- AI agent skill (`.agents/skills/laravel-rule-schema`).

### Included from the unreleased 1.4.0 line

#### Added

- Laravel 13 support (`illuminate/contracts: ^11.0|^12.0|^13.0`). Laravel 11 and 12 are still supported.
- `Rule::image()` now accepts `$check` and `$message` arguments; `Rule::startsWith()` now registers its custom message.
- `RuleSchema::merge()` accepts `RuleSchema` instances, so `RuleSchema::create(RuleSchema::create(...))` no longer throws a `TypeError`.

#### Fixed

- `Rule::email()` joins its flags with commas. `email(true, true)` produced `email:dnsrfc`, it now produces `email:rfc,dns`; a lone `extra` produced `email:,filter`, it now produces `email:filter`. **Output order is now `rfc,strict,dns,spoof,<extra>`.**
- `Rule::mimeAndMimetypes()` no longer swallows the first MIME value as the message, and registers the custom message under `mimes` and `mimetypes` instead of the unknown `mimeAndMimetypes` key.
- `Rule::rule()` passes string, object and closure rules through untouched instead of producing `rule.0:required`.
- `Rule::doesntStartWith()` / `Rule::doesntEndWith()` produce `doesnt_start_with` / `doesnt_end_with` (were `doesnt_starts_with` / `doesnt_ends_with`), including the message keys.
- `Rule::dateTime()` produces Laravel's `date` rule instead of the non-existent `datetime` rule. This also fixes `RuleSchema::model()` for `datetime` / `timestamp` columns.
- Custom messages of `acceptedIf`, `activeUrl`, `notRegex`, `macAddress`, `multipleOf`, `missingIf`, `notIn`, `presentWithAll` and `requiredWithoutAll` are registered under the snake_case rule name Laravel looks up (e.g. `field.accepted_if` instead of `field.acceptedIf`). **Message keys changed.**
- `DefaultRule::phoneNumber()` uses `string` instead of `numeric`, so `min:10` / `max:15` validate the length rather than the numeric value (consistent with `PhoneNumberRule`).

#### Internal

- Test suite runs on Pest 4 / PHPUnit 12 (Testbench 9, 10 and 11).

## v1.3.2 - 2025-02-25

**Full Changelog**: https://github.com/alpayklncrsln/rule-schema/compare/v1.3.1...v1.3.2

## v1.3.0 - 2025-02-19

**Release Note - Version Update**

**Türkçe:**

Bu sürümde, veritabanı uyumluluğunu önemli ölçüde iyileştirdik ve sütun türleri arasındaki tutarlılığı sağladık. Ayrıca, yeni komutlar eklendi:

- `rule-schema:auth` — RuleSchema Auth request oluşturma
- `rule-schema:auth:all` — RuleSchema Auth Login request oluşturma
- `rule-schema:auth:login` — RuleSchema Auth Login request oluşturma
- `rule-schema:auth:register` — RuleSchema Auth Register request oluşturma
- `rule-schema:auth:reset-password` — RuleSchema Auth Reset Password request oluşturma
- `rule-schema:auth:update-password` — RuleSchema Auth Update Password request oluşturma

Şu güncellemeler yapılmıştır:

- SQLite, MySQL, PostgreSQL, SQL Server ve Oracle veritabanları için sütun alma işlemleri yeniden düzenlendi.
- Farklı veritabanı sürücülerinde sütun adlarının tutarlı bir şekilde alınması sağlandı.
- Bazı veritabanı yapılarında `$column->type` özelliği tanımsız olmasına neden olan hata düzeltildi.
- Nullable alanlar ve varsayılan değerler için doğru işlemler uygulandı.
- Eksik tablo ve modeller için hata kontrolü iyileştirildi.
- Kod yapısı daha okunabilir ve sürdürülebilir hale getirildi.

Bu güncellemelerle, farklı veritabanı sürücülerine sahip projelerde daha sağlam ve tutarlı bir yapı sunulmuştur.


---

**English:**

This release significantly improves database compatibility and ensures consistency across column types. Additionally, new commands have been added:

- `rule-schema:auth` — RuleSchema Auth request creation
- `rule-schema:auth:all` — RuleSchema Auth Login request creation
- `rule-schema:auth:login` — RuleSchema Auth Login request creation
- `rule-schema:auth:register` — RuleSchema Auth Register request creation
- `rule-schema:auth:reset-password` — RuleSchema Auth Reset Password request creation
- `rule-schema:auth:update-password` — RuleSchema Auth Update Password request creation

The following updates have been made:

- Column retrieval operations have been restructured for SQLite, MySQL, PostgreSQL, SQL Server, and Oracle databases.
- Consistent column names are now retrieved across different database drivers.
- A fix was applied to resolve the issue where the `$column->type` property was undefined in some database structures.
- Correct handling of nullable fields and default values has been applied.
- Error handling for missing tables and models has been improved.
- The code structure has been made more readable and maintainable.

With these updates, a more robust and consistent structure is provided for projects with different database drivers.
