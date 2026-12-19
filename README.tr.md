# Rule Schema

[![Latest Version on Packagist](https://img.shields.io/packagist/v/alpayklncrsln/rule-schema.svg?style=flat-square)](https://packagist.org/packages/alpayklncrsln/rule-schema)
[![Tests](https://img.shields.io/github/actions/workflow/status/alpayklncrsln/rule-schema/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/alpayklncrsln/rule-schema/actions/workflows/run-tests.yml)
[![PHPStan](https://img.shields.io/github/actions/workflow/status/alpayklncrsln/rule-schema/phpstan.yml?branch=main&label=phpstan&style=flat-square)](https://github.com/alpayklncrsln/rule-schema/actions/workflows/phpstan.yml)
[![Total Downloads](https://img.shields.io/packagist/dt/alpayklncrsln/rule-schema.svg?style=flat-square)](https://packagist.org/packages/alpayklncrsln/rule-schema)
[![License](https://img.shields.io/packagist/l/alpayklncrsln/rule-schema.svg?style=flat-square)](LICENSE.md)

**Laravel için akıcı ve tip güvenli doğrulama şemaları.** Doğrulama kurallarını `|` ile ayrılmış metinler yerine
IDE'nin otomatik tamamladığı zincirleme PHP metotlarıyla yazın, iç içe dizileri nokta notasyonuyla uğraşmadan
doğrulayın ve gelen veriyi (boşluk kırpma, küçük harfe çevirme, tip dönüştürme, varsayılan değer) doğruladığınız yerde
temizleyin.

> 🇬🇧 [English documentation](README.en.md)

```php
// Önce: metinler; yazım hataları ancak çalışma anında ortaya çıkar
'email'    => 'required|email:rfc,dns|max:255|unique:users,email',
'tags.*'   => 'string|max:20',

// Sonra: her kural IDE'nin tamamladığı ve PHPStan'in denetlediği bir metot
R::string('email')->required()->email(rfcCheck: true, dnsCheck: true)->max(255)->unique('users')->lower(),
R::array('tags')->each(R::string()->max(20)->trim()),
```

---

## İçindekiler

- [Gereksinimler](#gereksinimler)
- [Kurulum](#kurulum)
- [Hızlı başlangıç](#hızlı-başlangıç)
- [Form Request ile kullanım](#form-request-ile-kullanım)
- [Tipe özel builder'lar](#tipe-özel-builderlar)
- [İç içe diziler (`children` ve `each`)](#iç-içe-diziler-children-ve-each)
- [Çoklu dosya ve görsel](#çoklu-dosya-ve-görsel)
- [Enum, makro ve özel kurallar](#enum-makro-ve-özel-kurallar)
- [Dosya grupları ve güvenlik yardımcıları](#dosya-grupları-ve-güvenlik-yardımcıları)
- [Veritabanı kuralları (`unique` / `exists`)](#veritabanı-kuralları-unique--exists)
- [Koşullu kurallar](#koşullu-kurallar)
- [Veriyi temizleme ve dönüştürme](#veriyi-temizleme-ve-dönüştürme)
- [Doğrudan doğrulama (request olmadan)](#doğrudan-doğrulama-request-olmadan)
- [Hazır şemalar ve kısayollar](#hazır-şemalar-ve-kısayollar)
- [Şema düzeyi yardımcılar](#şema-düzeyi-yardımcılar)
- [Livewire ve Filament](#livewire-ve-filament)
- [Çok adımlı formlar](#çok-adımlı-formlar)
- [Model / veritabanı tablosundan kural üretme](#model--veritabanı-tablosundan-kural-üretme)
- [Artisan komutları](#artisan-komutları)
- [1.x'ten yükseltme](#1xten-yükseltme)
- [Testler](#testler)

---

## Gereksinimler

| Paket | PHP      | Laravel          |
|-------|----------|------------------|
| 2.x   | 8.3, 8.4 | 11.x, 12.x, 13.x |
| 1.x   | 8.2+     | 10.x, 11.x, 12.x |

## Kurulum

```bash
composer require alpayklncrsln/rule-schema
```

Service provider otomatik olarak bulunur. Yayınlanacak (publish) ya da ayarlanacak bir şey yoktur.

---

## Hızlı başlangıç

İki giriş noktası vardır. İkisi de düz Laravel kural dizileri üretir; sonucu Laravel'in kural beklediği her yerde
kullanabilirsiniz.

**`R`: tipe özel builder'lar (önerilen).** `R::string()`, `R::numeric()`, `R::date()`, `R::file()` ve `R::array()`
tip kuralını sizin yerinize ekler ve yalnızca o tipe uygun metotları önerir.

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

**`Rule::make()`: klasik, tipsiz builder.** Bütün kural metotları kullanılabilir ve tip kuralı eklenmez.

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

Özel hata mesajı her kural metodunun son parametresidir. Mesaj, Laravel'in aradığı anahtarla kaydedilir
(`email.email`, `name.required`, `field.accepted_if`, …):

```php
$schema = RuleSchema::create(
    R::string('name')->required(message: 'Lütfen adınızı girin.'),
);

$schema->getRules();    // ['name' => ['string', 'required']]
$schema->getMessages(); // ['name.required' => 'Lütfen adınızı girin.']
```

---

## Form Request ile kullanım

`RuleSchemaRequest` sınıfından türetin ve `ruleSchema()` içinde bir şema döndürün. Kurallar, mesajlar ve
[temizleyiciler](#veriyi-temizleme-ve-dönüştürme) otomatik olarak bağlanır.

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
            R::string('email')->required()->email(message: 'E-posta geçersiz.')->unique('users')->lower(),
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

`validated()`, `safe()` ve `input()` hepsi **temizlenmiş** değerleri döndürür.

`php artisan make:rule-schema SignupRequest` bu sınıfı sizin için oluşturur (bkz. [Artisan komutları](#artisan-komutları)).

---

## Tipe özel builder'lar

| Builder         | Eklediği  | Öne çıkanlar                                                                                                     |
|-----------------|-----------|------------------------------------------------------------------------------------------------------------------|
| `R::string()`   | `string`  | `email`, `url`, `uuid`, `ulid`, `regex`, `alpha*`, `startsWith`, `noHtml`, `passwordSecurity`, `trim`, `lower`… |
| `R::numeric()`  | `numeric` | `integer`, `decimal`, `digits`, `digitsBetween`, `multipleOf`, `gt/gte/lt/lte`, `castToInt`, `castToFloat`       |
| `R::date()`     | `date`    | `dateFormat`, `after`, `before`, `afterDateYesterday`, `beforeDateTomorrow`, `dateEquals`, `castToCarbon`        |
| `R::file()`     | `file`    | `image`, `mimes`, `mimetypes`, `dimensions`, `imageOnly`, `documentOnly`, `audioOnly`, `archiveOnly`             |
| `R::array()`    | `array`   | `children`, `each`, `requiredArrayKeys`, `distinct`                                                              |

`min`, `max`, `between` ve `size` hepsinde vardır. Her tipte ortak olan kurallar (`required`, `nullable`, `sometimes`,
`in`, `confirmed`, `prohibited*`, `required*`, `missing*`, `present*`, …) her yerde kullanılabilir.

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

> **Not:** `mimes()` ve `mimetypes()` ilk parametre olarak özel mesajı alır (`mimes(null, 'png', 'jpg')`), çünkü
> tür listesi değişken sayıda parametredir. `FileMime`, `ImageMime` ve `AudioMime` enum'larını da kabul ederler.

---

## İç içe diziler (`children` ve `each`)

`children()` bir ilişkisel dizinin adlandırılmış anahtarlarını, `each()` bir listenin her elemanını tanımlar.
İstediğiniz kadar iç içe kullanabilirsiniz; nokta notasyonlu anahtarlar sizin için üretilir.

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

Daha derin bir örnek, kalem listesi olan bir sipariş:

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
//     'order'                    => ['array'],
//     'order.coupon_code'        => ['string', 'nullable'],
//     'order.items'              => ['array', 'required'],
//     'order.items.*'            => ['array'],
//     'order.items.*.product_id' => ['string', 'required', 'uuid'],
//     'order.items.*.quantity'   => ['numeric', 'required', 'integer', 'min:1'],
//     'order.items.*.price'      => ['numeric', 'required', 'decimal:2'],
// ]
```

---

## Çoklu dosya ve görsel

`R::images()` ve `R::files()` bir yükleme dizisini tek satırda doğrular. Bir dizi builder'ı döndürürler (`min` / `max`
dosya sayısını sınırlar); isteğe bağlı callback her dosyayı ayarlar.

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

## Enum, makro ve özel kurallar

**Backed enum'lar.** `inEnum()` Laravel'in `Enum` kuralını ekler; `notInEnum()` enum'un bütün değerlerini reddeder.

```php
R::string('role')->required()->inEnum(UserRole::class);   // ['string', 'required', new Enum(UserRole::class)]
R::string('blocked_role')->notInEnum(UserRole::class);    // ['string', 'not_in:admin,user,editor']
```

**Makrolar.** Her builder `Macroable`'dır; kendi kurallarınızı bir kez tanımlayabilirsiniz (örneğin
`AppServiceProvider::boot()` içinde):

```php
use Alpayklncrsln\RuleSchema\BaseRuleBuilder;

BaseRuleBuilder::macro('tcKimlikNo', function (?string $message = null) {
    return $this->regex('/^[1-9][0-9]{9}[02468]$/', $message);
});

R::string('identity_number')->required()->tcKimlikNo('Geçersiz kimlik numarası.');
```

**Özel kural nesneleri ve closure'lar** `custom()` ile eklenir:

```php
R::string('identity_number')->required()->custom(
    new ValidTcNo(),
    fn ($attribute, $value, $fail) => str_starts_with($value, '0') ? $fail('0 ile başlayamaz.') : null,
);
```

`rule()` herhangi bir ham Laravel kuralını (metin, kural nesnesi veya closure) olduğu gibi ekler:
`Rule::make('code')->rule('alpha:ascii')`.

---

## Dosya grupları ve güvenlik yardımcıları

| Metot                  | Ne yapar                                                                                        |
|------------------------|-------------------------------------------------------------------------------------------------|
| `imageOnly()`          | Yaygın görsel türleri (`ImageMime` enum'undan)                                                  |
| `audioOnly()`          | Yaygın ses türleri (`AudioMime`)                                                                |
| `documentOnly()`       | PDF, DOC(X), XLS(X), PPT(X), TXT, RTF                                                           |
| `archiveOnly()`        | ZIP, TAR, GZ, RAR, 7Z                                                                           |
| `alphaDashOrSpace()`   | Harf, rakam, tire, alt çizgi ve boşluk; görünen adlar için uygun                                |
| `noHtml()`             | Herhangi bir `<etiket>` içeren değeri reddeder                                                  |
| `passwordSecurity()`   | Laravel'in `Password` kural nesnesi: `min`, `letters`, `mixedCase`, `numbers`, `symbols`, `uncompromised` |

```php
$rules = RuleSchema::create(
    R::file('cv')->documentOnly(),
    R::string('display_name')->required()->alphaDashOrSpace(),
    R::string('comment')->required()->noHtml('HTML etiketlerine izin verilmiyor.'),
    R::string('password')->required()->passwordSecurity(min: 10, mixedCase: true, symbols: true),
)->getRules();
```

---

## Veritabanı kuralları (`unique` / `exists`)

Tipe özel builder'larda `unique()` ve `exists()` Laravel'in kural nesnelerini oluşturur. Sütun varsayılan olarak alan
adıdır ve sorgu kısıtlarını zincirlemeye devam edebilirsiniz:

```php
R::string('email')
    ->required()
    ->unique('users')               // unique:users,email
    ->where('status', 'active')
    ->whereNot('role', 'admin')
    ->whereNull('banned_at')
    ->withoutTrashed();             // ayrıca: whereNotNull(), onlyTrashed()
```

Güncellemede mevcut kaydı yok saymak için id'sini verin: `R::string('email')->unique('users', 'email', $user->id)`.

> `Rule::make()` 1.x davranışını korur ve düz metin üretir: `Rule::make('email')->unique('users', 'email')`
> sonucu `'unique:users,email'` olur.

---

## Koşullu kurallar

`when()` / `unless()` çalışma anındaki bir koşula göre tek bir alana kural ekler:

```php
R::string('bio')
    ->nullable()
    ->when($isPremium, fn ($rule) => $rule->max(1000))
    ->unless($isPremium, fn ($rule) => $rule->max(100));
```

Alan eklemek veya çıkarmak için [şema düzeyi yardımcıları](#şema-düzeyi-yardımcılar) kullanın.

---

## Veriyi temizleme ve dönüştürme

Temizleyiciler doğrulama **başarılı olduktan sonra** çalışır ve döndürülen veriyi değiştirir. `RuleSchemaRequest`,
`RuleSchema::validate()` ve builder'ların kendi `validate()` metodunda çalışırlar.

| Nerede         | Metotlar                                                                                     |
|----------------|----------------------------------------------------------------------------------------------|
| her builder    | `default($value)` (değer `null` ise kullanılır), `sanitize(callable)`, `transform(callable)` |
| `R::string()`  | `trim()`, `lower()`, `upper()`, `stripTags()`, `slug()`                                      |
| `R::numeric()` | `castToInt()`, `castToFloat()`                                                               |
| `R::date()`    | `castToCarbon()`                                                                             |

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

// ['name' => 'john', 'age' => 18, 'published_at' => Carbon nesnesi, 'tags' => ['php', 'laravel']]
```

---

## Doğrudan doğrulama (request olmadan)

Job, komut veya listener içinde dizileri doğrulayın. Başarısızlıkta `ValidationException` fırlatılır, başarıda
doğrulanmış (temizlenmiş) veri döner:

```php
$data = RuleSchema::create(
    R::string('name')->required(),
    R::numeric('age')->required()->integer()->min(18),
)->validate(['name' => 'Alpay', 'age' => 25]);   // ['name' => 'Alpay', 'age' => 25]
```

Ya da herhangi bir builder ile tek bir değeri doğrulayın:

```php
R::string()->email()->passes('test@example.com');   // true
R::string()->email()->fails('not-an-email');        // true
R::string()->email()->validate('user@domain.com');  // 'user@domain.com' (geçersizse exception fırlatır)

R::array()->children([
    R::string('name')->required(),
    R::string('email')->required()->email(),
])->passes(['name' => 'Alpay', 'email' => 'alpay@example.com']); // true
```

---

## Hazır şemalar ve kısayollar

Şemalar (`RuleSchema` döndürür; `RuleSchema::login()` gibi de çağrılabilir):

| Metot                        | Alanlar                                            |
|------------------------------|----------------------------------------------------|
| `R::login($remember = true)` | `email` (`users` tablosunda olmalı), `password`, `remember` |
| `R::register($confirmation = true)` | `name`, `email` (`users`'ta benzersiz), `password` (+ `confirmed`) |
| `R::resetPassword()`         | `email` (`users` tablosunda olmalı), `token`, `password` (+ `confirmed`) |
| `R::updatePassword()`        | `password` (+ `confirmed`)                         |
| `R::contact()`               | `name`, `email`, `message` (en fazla 800), `isRead` (onaylanmalı) |
| `R::feedback()`              | `name`, `email`, `message` (en fazla 800), `rating` (1–5) |

Kendi alanlarınızla birleştirin:

```php
$rules = RuleSchema::create(
    R::login(),
    R::string('captcha_token')->required(),
)->getRules();
```

Alan kısayolları (`Rule` döndürür, alan adı isteğe bağlıdır): `R::name()`, `R::email()`, `R::password()`,
`R::registerPassword()`, `R::phoneNumber()`, `R::postalCode()`, `R::uuid()`, `R::ulid()`, `R::url()`,
`R::image()` (görsel, en fazla 2 MB), `R::text()` (en fazla 16 000 karakter), `R::longText()` (en fazla 65 000 karakter),
`R::images()` ve `R::files()`.

---

## Şema düzeyi yardımcılar

Bu metotlar şemanın tamamı üzerinde çalışır, alan ekler veya çıkarır:

```php
RuleSchema::create(R::string('title')->required())
    ->when($user->isAdmin(), R::string('internal_note')->nullable())  // koşul doğruysa alan ekle
    ->auth(R::string('display_name')->required())                     // yalnızca giriş yapmış kullanıcılar
    ->notAuth(R::string('captcha')->required())                       // yalnızca misafirler
    ->existsMerge('title', R::string('slug')->required())             // şemada 'title' varsa ekle
    ->expect(['legacy_field'])                                        // alan çıkar
    ->bailed();                                                       // her alana 'bail' ekle
```

HTTP metoduna göre farklı kurallar; tek bir Form Request hem oluşturma hem güncelleme için kullanılıyorsa işe yarar:

```php
RuleSchema::create(R::string('title')->required())
    ->postSchema(R::string('slug')->required()->unique('posts'))     // yalnızca POST
    ->matchSchema(['PUT', 'PATCH'], R::string('slug')->sometimes())  // PUT veya PATCH (varsayılan)
    ->deleteSchema(R::string('reason')->required());                 // yalnızca DELETE
```

`putSchema()` ve `patchSchema()` de mevcuttur.

---

## Livewire ve Filament

`InteractsWithRuleSchema` trait'ini ve bir `ruleSchema()` metodu ekleyin. Trait `rules()` ve `messages()` sağlar,
böylece `$this->validate()` doğrudan çalışır.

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
            R::string('name')->required(message: 'Lütfen adınızı girin.')->max(50),
            R::email(),
        );
    }

    public function submit(): void
    {
        $this->validate();
        // kaydet…
    }
}
```

---

## Çok adımlı formlar

`MultiStepSchema`, geçerli adımın kurallarını bir istek parametresinden seçer:

```php
use Alpayklncrsln\RuleSchema\Default\MultiStepSchema;

$rules = MultiStepSchema::make('step')          // $request->input('step') değerini okur
    ->step(1, R::string('name')->required(), R::email())
    ->step(2, R::password())
    ->getRules();
```

---

## Model / veritabanı tablosundan kural üretme

Bir tablonun sütunlarından (tip, uzunluk, boş olabilme) kural üretin:

```php
$rules = RuleSchema::model(Product::class)->getRules();
```

---

## Artisan komutları

| Komut                                           | Oluşturduğu                                                          |
|-------------------------------------------------|----------------------------------------------------------------------|
| `php artisan make:rule-schema SignupRequest`    | `app/Http/Requests` içinde boş bir `RuleSchemaRequest`               |
| `php artisan make:rule-schema Product --m`      | `App\Models\Product` tablosundan doldurulmuş `ProductRequest`        |
| `php artisan rule-schema:auth all`              | `app/Http/Requests/Auth` içinde `Login`, `Register`, `ResetPassword` ve `UpdatePassword` request'leri |
| `php artisan rule-schema:auth login`            | Yalnızca biri (`login`, `register`, `reset-password`, `update-password`) |

> `--m` ile request adını değil **model** adını verin (`Product`). Modelin kullandığı tablo mevcut olmalıdır.

---

## 1.x'ten yükseltme

2.0 bir major sürümdür. 1.x kodunun çoğu çalışmaya devam eder, ancak şu değişiklikleri kontrol edin:

- **PHP 8.3+ ve Laravel 11+** gerekir.
- **Mesaj anahtarları snake_case'tir** ve Laravel'in kural adlarıyla eşleşir: `acceptedIf()` için mesaj artık
  `field.accepted_if` olarak kaydedilir (önceden `field.acceptedIf`). Eski anahtarlara dayanan özel çeviri
  anahtarlarınız varsa güncelleyin.
- **`email()` bayrakları** sabit bir sırayla virgülle birleştirilir: `email(true, true)` sonucu `email:rfc,dns` olur
  (önceden geçersiz `email:dnsrfc`).
- `doesntStartWith()` / `doesntEndWith()` artık doğru `doesnt_start_with` / `doesnt_end_with` kurallarını üretir;
  `dateTime()` var olmayan `datetime` yerine `date` üretir.
- `DefaultRule::phoneNumber()` `string` olarak doğrular; böylece `min:10` / `max:15` uzunluğu kontrol eder.
- `R::image()` / `DefaultRule::file()` `size:2048` yerine `max:2048` kullanır.

Tam liste için [değişiklik günlüğüne](CHANGELOG.md) bakın.

---

## Testler

```bash
composer test      # Pest
composer analyse   # PHPStan
composer lint      # Laravel Pint
```

Test paketi PHP 8.3 ve 8.4 üzerinde Laravel 11, 12 ve 13 ile çalışır. Bu README'deki her örnek
`tests/Features/ReadmeExamplesTest.php` tarafından çalıştırılır.

## Katkı

Issue ve pull request'ler [GitHub](https://github.com/alpayklncrsln/rule-schema) üzerinden memnuniyetle karşılanır.
Davranışı değiştiren her değişiklik için bir test ekleyin ve PR açmadan önce `composer test` ile `composer analyse`
çalıştırın.

## Lisans

MIT. Bkz. [LICENSE.md](LICENSE.md).
