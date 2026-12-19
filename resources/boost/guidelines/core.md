# Rule Schema

This project validates input with `alpayklncrsln/rule-schema`: fluent, typed validation schemas that compile to standard Laravel rules.

- Write new validation as a `RuleSchemaRequest` with a `ruleSchema()` method, not as `rules()` arrays of `'required|string|max:255'` strings. Use the `rule-schema-development` skill for the full API.
- Prefer typed builders, which add their type rule themselves: `R::string()`, `R::numeric()`, `R::date()`, `R::file()`, `R::array()`. Use `Rule::make()` only for untyped fields (`boolean`, `json`, `ip`, ...).
- Import `Alpayklncrsln\RuleSchema\R`, `Alpayklncrsln\RuleSchema\Rule`, `Alpayklncrsln\RuleSchema\RuleSchema` and `Alpayklncrsln\RuleSchema\RuleSchemaRequest`. There is no global `R` alias.
- The last argument of every rule method is an optional custom message: `->max(120, 'Too long.')`.
- Clean input with sanitizers (`trim()`, `lower()`, `stripTags()`, `castToInt()`, `castToFloat()`, `castToCarbon()`, `default()`). `$request->validated()` and `$request->safe()` return the sanitized values.
- Nest arrays with `children()` (named keys) and `each()` (list items) instead of writing `items.*.name` keys by hand.
- Give fields readable names with `->label('Product name')`; they are used in every validation message.
- For Turkish forms use `turkishIdentityNumber()`, `turkishTaxNumber()`, `iban('TR')`, `turkishPhone()` and `turkishLicensePlate()` instead of regexes: they check the checksum digits.
- Test schemas with `expect(StoreProductRequest::class)->toPassValidation([...])` / `->toFailValidation([...], ['field'])` (Pest, after `PestExpectations::register()`) or the `AssertsRuleSchema` trait. Build valid input with `$schema->fake()`.
- Use the existing presets before writing auth rules: `RuleSchema::login()`, `register()`, `resetPassword()`, `updatePassword()`, `contact()`, `feedback()`.
- Generate requests with `php artisan make:rule-schema {Name}` or `php artisan make:rule-schema {Model} --m` (rules from the model's table). Inspect with `php artisan rule-schema:show {Request}`, convert a classic FormRequest with `php artisan rule-schema:convert {OldRequest}`, export with `rule-schema:export` (JSON Schema / OpenAPI) and `rule-schema:typescript`.

```php
use Alpayklncrsln\RuleSchema\R;
use Alpayklncrsln\RuleSchema\RuleSchema;
use Alpayklncrsln\RuleSchema\RuleSchemaRequest;

class StoreProductRequest extends RuleSchemaRequest
{
    public function ruleSchema(): RuleSchema
    {
        return RuleSchema::create(
            R::string('name')->required()->max(120)->trim(),
            R::numeric('price')->required()->decimal(0, 2)->min(0)->castToFloat(),
            R::array('tags')->nullable()->max(10)->each(R::string()->max(30)->trim()->lower()),
        );
    }
}
```

## MCP tools

When the `rule-schema` MCP server is available, use it instead of guessing:

- `show-rules` shows the exact Laravel rules a request compiles to. Check it before and after changing a schema.
- `validate-data` validates a payload against a request without an HTTP call.
- `convert-rules` converts classic rule strings to builder code. Use it instead of converting by hand.
- `generate-rules-from-model` drafts a schema from a model's columns; `list-schemas` lists every RuleSchemaRequest.
- `export-json-schema` returns JSON Schema, OpenAPI or TypeScript for a request; `fake-data` returns input that passes it.
