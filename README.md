# Rule Schema

[![Latest Version on Packagist](https://img.shields.io/packagist/v/alpayklncrsln/rule-schema.svg?style=flat-square)](https://packagist.org/packages/alpayklncrsln/rule-schema)
[![Tests](https://img.shields.io/github/actions/workflow/status/alpayklncrsln/rule-schema/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/alpayklncrsln/rule-schema/actions/workflows/run-tests.yml)
[![Total Downloads](https://img.shields.io/packagist/dt/alpayklncrsln/rule-schema.svg?style=flat-square)](https://packagist.org/packages/alpayklncrsln/rule-schema)
[![License](https://img.shields.io/packagist/l/alpayklncrsln/rule-schema.svg?style=flat-square)](LICENSE.md)

**Fluent, type-safe validation schemas for Laravel.** · **Laravel için akıcı ve tip güvenli doğrulama şemaları.**

```php
use Alpayklncrsln\RuleSchema\R;
use Alpayklncrsln\RuleSchema\RuleSchema;

$rules = RuleSchema::create(
    R::string('email')->required()->email()->max(255)->unique('users')->lower(),
    R::numeric('age')->nullable()->integer()->min(18)->default(18)->castToInt(),
    R::array('tags')->each(R::string()->max(20)->trim()),
)->getRules();
```

```bash
composer require alpayklncrsln/rule-schema
```

PHP 8.3 / 8.4 · Laravel 11, 12, 13

## Documentation / Dokümantasyon

- 🇬🇧 [English](README.en.md)
- 🇹🇷 [Türkçe](README.tr.md)

## License / Lisans

MIT
