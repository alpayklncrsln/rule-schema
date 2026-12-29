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
- [Eksiksiz bir örnek](#eksiksiz-bir-örnek)
- [Tipe özel builder'lar](#tipe-özel-builderlar)
- [İç içe diziler (`children` ve `each`)](#iç-içe-diziler-children-ve-each)
- [Çoklu dosya ve görsel](#çoklu-dosya-ve-görsel)
- [Enum, makro ve özel kurallar](#enum-makro-ve-özel-kurallar)
- [Dosya grupları ve güvenlik yardımcıları](#dosya-grupları-ve-güvenlik-yardımcıları)
- [Türkiye kuralları ve IBAN](#türkiye-kuralları-ve-iban)
- [Veritabanı kuralları (`unique` / `exists`)](#veritabanı-kuralları-unique--exists)
- [Koşullu kurallar](#koşullu-kurallar)
- [Alan etiketleri](#alan-etiketleri)
- [Veriyi temizleme ve dönüştürme](#veriyi-temizleme-ve-dönüştürme)
- [Doğrudan doğrulama (request olmadan)](#doğrudan-doğrulama-request-olmadan)
- [Şemalarınızı test etmek](#şemalarınızı-test-etmek)
- [Hazır şemalar ve kısayollar](#hazır-şemalar-ve-kısayollar)
- [Şema düzeyi yardımcılar](#şema-düzeyi-yardımcılar)
- [Livewire ve Filament](#livewire-ve-filament)
- [Çok adımlı formlar](#çok-adımlı-formlar)
- [Model / veritabanı tablosundan kural üretme](#model--veritabanı-tablosundan-kural-üretme)
- [JSON Schema, OpenAPI ve TypeScript](#json-schema-openapi-ve-typescript)
- [Sahte veri](#sahte-veri)
- [Artisan komutları](#artisan-komutları)
- [AI asistanları (Boost ve MCP)](#ai-asistanları-boost-ve-mcp)
- [Kural referansı](#kural-referansı)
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
composer require "alpayklncrsln/rule-schema:^2.6"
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

## Eksiksiz bir örnek

Form Request, controller ve feature test içeren bir ürün API'si. Paket, temiz Laravel 11, 12 ve 13 projelerinde bu kodun aynısıyla test edildi.

**Migration ve model**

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

**Controller ve route**

```php
// app/Http/Controllers/ProductController.php
class ProductController extends Controller
{
    public function store(StoreProductRequest $request)
    {
        // validated() kırpılmış / dönüştürülmüş değerleri içerir
        $product = Product::create($request->safe()->except('tags'));

        return response()->json($product, 201);
    }
}

// routes/api.php  (Laravel 11+: önce `php artisan install:api` çalıştırın)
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

## Tipe özel builder'lar

| Builder         | Eklediği  | Öne çıkanlar                                                                                                     |
|-----------------|-----------|------------------------------------------------------------------------------------------------------------------|
| `R::string()`   | `string`  | `email`, `url`, `uuid`, `ulid`, `regex`, `alpha*`, `startsWith`, `noHtml`, `passwordSecurity`, `trim`, `lower`… |
| `R::numeric()`  | `numeric` | `integer`, `decimal`, `digits`, `digitsBetween`, `multipleOf`, `gt/gte/lt/lte`, `castToInt`, `castToFloat`       |
| `R::date()`     | `date`    | `dateFormat`, `after`, `before`, `afterDateYesterday`, `beforeDateTomorrow`, `dateEquals`, `castToCarbon`        |
| `R::file()`     | `file`    | `image`, `mimes`, `extensions`, `mimetypes`, `dimensions`, `imageOnly`, `documentOnly`, `audioOnly`, `archiveOnly` |
| `R::array()`    | `array`   | `children`, `each`, `requiredArrayKeys`, `distinct`, `doesntContain`, `inArrayKeys`                              |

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


### `children()` içinde alan başvuruları

`children()` içinde bir kuraldaki alan adı (`requiredIf('type')`, `same`, `gte`, `requiredWith`, `exclude_if` …)
**kardeş** alanı gösterir. Ad, nesnenin yoluyla birleştirilir; böylece iç içe bir şema her yerde yeniden kullanılabilir.
Bir üst nesnedeki alan için `../ad`, kökteki alan için `/ad` yazın.

`nullable()`, `sometimes()` veya `whenPresent()` ile isteğe bağlı işaretlenen bir nesnenin çocukları yalnızca nesne
gönderildiğinde denetlenir: her çocuk anahtarına `exclude_without:<nesne>` eklenir. Bu işaret yoksa Laravel'in kendi
davranışı korunur: `required` bir çocuk nesneyi de zorunlu yapar.

```php
$rules = RuleSchema::create(
    R::array('choices')->each(R::array()->children([
        R::string('text')->required(),
        R::array('requirement')->nullable()->children([
            R::string('type')->required()->in(['stat', 'flag']),
            R::numeric('min')->requiredIf('type', ['stat']),   // kardeş
            R::string('hint')->requiredWith(['../text']),       // bir üst seviye
            R::string('season')->requiredIf('/mode', ['story']), // kök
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

Laravel, başvurudaki `*` işaretini doğrulanan öğenin sırasıyla değiştirir; yani `min` kendi seçiminin `type` alanına bakar.

### Haritalar, anahtar kuralları ve "biri ya da diğeri"

```php
RuleSchema::create(
    // {"dikkat": 40, "odak": 10}: anahtarlar veridir, değerler builder'a uyar
    R::map('stats', R::numeric()->integer()->between(0, 100))->keys(R::string()->regex('/^[a-z_]+$/')),

    // düz metin ya da {"tr": "...", "en": "..."} haritası
    R::oneOf('title', R::string()->max(200), R::map(values: R::string())),
);
```

- `R::map()` `each()` gibi doğrular (`stats.*`) ve nesne olarak aktarılır: TypeScript'te `Record<string, number>`,
  JSON Schema'da `additionalProperties`. `->asMap()` her `R::array()->each(...)` yapısını haritaya çevirir.
- `->keys(builder)` her anahtarı denetler; `propertyNames` olarak aktarılır.
- `R::oneOf()` (veya her builder'da, makro içinde de `->oneOf([...])`) seçeneklerden biri geçerse geçer; `anyOf` /
  `A | B` olarak aktarılır. Mesajlar: `rule-schema::validation.one_of` ve `.keys` (İngilizce ve Türkçe).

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
`Rule::make('code')->rule('alpha:ascii')`. `prependRule()` bir kuralı hepsinin önüne koyar.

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

## Türkiye kuralları ve IBAN

Türk formları için kontrol haneleriyle doğrulanan kurallar; `R::string()` ve `Rule::make()` üzerinde kullanılabilir:

```php
RuleSchema::create(
    R::string('tc')->required()->turkishIdentityNumber(),        // T.C. Kimlik No, iki kontrol hanesiyle
    R::string('tax_number')->turkishTaxNumber(),                 // Vergi Kimlik No (10 hane)
    R::string('iban')->required()->iban('TR'),                   // uzunluk + mod-97; iban() her ülkeyi kabul eder
    R::string('phone')->turkishPhone(),                          // +90 532 123 45 67, 0212 123 45 67, ...
    R::string('mobile')->turkishPhone(mobileOnly: true),         // yalnızca 5xx
    R::string('plate')->turkishLicensePlate(),                   // 34 ABC 123, 06 AB 1234, 35 A 12345
);
```

Mesajlar İngilizce ve Türkçe gelir (`rule-schema::validation.*`) ve uygulamanın diline uyar. Kendi mesajınızı son parametre olarak verin: `->iban(message: 'IBAN hatalı.')`. Dosyaları `php artisan vendor:publish --tag=rule-schema-translations` ile yayınlayabilirsiniz.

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

## Alan etiketleri

Laravel, `product_name` adlı bir alan için "The product name field is required." yazar. `label()` ile alana okunur bir ad verin; ad Laravel'in `attributes()` listesine girer ve bütün mesajlarda kullanılır:

```php
RuleSchema::create(
    R::string('product_name')->required()->label('Ürün adı'),
    R::array('address')->children([
        R::string('city')->required()->label('Şehir'),   // address.city etiketi
    ]),
);
// Türkçe dil dosyasıyla: "Ürün adı alanı zorunludur."
```

Etiketler Form Request'te (`attributes()`), Livewire'da (`validationAttributes()`), `RuleSchema::validate()` içinde ve tek bir builder'ın `validate()` / `passes()` metotlarında çalışır. Birden fazla etiketi şema üzerinde `->labels(['email' => 'E-posta', 'name' => 'Ad'])` ile tek seferde verebilirsiniz.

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

## Şemalarınızı test etmek

Şemalar, builder'lar, `RuleSchemaRequest` sınıfları ve hazır şemalar için doğrulamalar. Başarısız olduklarında bütün doğrulama hatalarını gösterirler.

**Pest.** Beklentileri `tests/Pest.php` içinde bir kez kaydedin:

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

**PHPUnit.** `AssertsRuleSchema` trait'ini kullanın:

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

Yardımcılar request'in `ruleSchema()` sonucunu (kurallar, mesajlar ve etiketler) doğrular. `prepareForValidation()`, `after()` veya ezilmiş `messages()` / `attributes()` içine yazdığınız mantık yalnızca gerçek bir request'te çalışır: onu bir HTTP testiyle kapsayın.

Başlangıç için geçerli veri mi lazım? `$schema->fake()` üretir: [Sahte veri](#sahte-veri) bölümüne bakın.

---

## Hazır şemalar ve kısayollar

Şemalar (`RuleSchema` döndürür; `RuleSchema::login()` gibi de çağrılabilir):

| Metot                        | Alanlar                                            |
|------------------------------|----------------------------------------------------|
| `R::login($remember = true, $emailExists = true)` | `email` (`users` tablosunda olmalı; `emailExists: false` kontrolü kapatır, böylece form hangi adreslerin kayıtlı olduğunu belli etmez), `password`, `remember` |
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


**Filament.** `fieldRules()` tek bir alanın kendi kurallarını, `fieldMessages()` özel mesajlarını verir.
`filamentRules()` alan başvurularını (`type`, `../title`, `/mode`) alanın formdaki yerinden çözer; Repeater öğesinde
(`data.choices.{uuid}`) de çalışır. `asRule()` iç içe bir builder'ın tamamını tek bir kural nesnesine çevirir (Filament
`rules()` içindeki kapanışları kendi enjeksiyonuyla çağırdığı için nesne olmalıdır); `'key_value'` KeyValue'nun
`[{key, value}]` satırlarını okur:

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

## JSON Schema, OpenAPI ve TypeScript

Aynı kuralları API dokümantasyonuna ve ön yüze aktarın.

```php
$schema = (new StoreProductRequest)->ruleSchema();

$schema->toJsonSchema('Product');      // JSON Schema draft 2020-12
$schema->toOpenApiSchema('Product');   // OpenAPI 3.1 şema nesnesi (örn. request body)
$schema->toTypeScript('ProductForm');  // export interface ProductForm { ... }
```

[Eksiksiz örnekteki](#eksiksiz-bir-örnek) request için `toTypeScript()` şunu döndürür:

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

Tipler, `required`, `nullable`, uzunluklar, aralıklar, `in` / enum'lar, biçimler (email, uri, uuid, date, …), desenler, dosya türleri, iç içe `children()` / `each()`, etiketler (`title` olarak) ve `confirmed` alanları aktarılır. Karşılığı olmayan kurallar (`exists`, `unique`, `required_if`, …) `withLaravelRules: true` verildiğinde `x-laravel-rules` içinde korunur.

Dışa aktarıcıların çıkaramadığı bir alan (`custom()` kuralı, makro) kendini tanımlayabilir:
`->typeHint(ts: 'string | Record<string, string>', jsonSchema: ['type' => ['string', 'object']])`. `each()` /
`children()` olmayan düz bir `array` alanı, Laravel ikisini de kabul ettiği için `Record<string, unknown> | unknown[]`
(`array` / `object`) olarak aktarılır; liste için `list` kuralını ekleyin. `exclude*` veya `sometimes` kuralı olan
alanlar isteğe bağlı anahtardır. Bir kardeş alana bağlı `excludeIf()` / `excludeUnless()` ile çıkarılan alanlar
TypeScript'te birleşim tipine, JSON Schema'da `if` / `else` koşuluna dönüşür:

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

Komut satırından:

```bash
php artisan rule-schema:export StoreProductRequest                  # JSON Schema
php artisan rule-schema:export StoreProductRequest --format=openapi
php artisan rule-schema:export --output=public/openapi.json         # bütün request'ler tek OpenAPI belgesinde
php artisan rule-schema:typescript                                  # resources/js/types/rule-schema.d.ts
```

---

## Sahte veri

`fake()`, şemadan geçen veri üretir; testler, seeder'lar ve API örnekleri için:

```php
$data = (new StoreProductRequest)->ruleSchema()->fake(['name' => 'Desk Lamp']);  // değiştirmeler nokta notasyonuyla

$this->postJson('/api/products', $data)->assertCreated();
```

Tiplere, uzunluklara (Laravel gibi karakter sayısıyla), aralıklara, `in` / enum'lara, biçimlere, `regex`'e (değerler desenden, her çağrıda farklı üretilir; karşılanamayan bir desen geçersiz veri döndürmek yerine alanın adını veren bir istisna fırlatır), tarihlere (`after`, `before`, `date_format`), dosyalara (`image`, `mimes`, boyut, `dimensions`), iç içe dizilere, `confirmed` ve `same` kurallarına uyar; geçerli T.C. kimlik no, vergi no, IBAN, telefon ve plaka üretir. Veritabanına (`exists`, `unique`) veya ağa (`email:dns`) bağlı değerler garanti edilemez: bunları kendiniz verin. `php artisan rule-schema:fake StoreProductRequest` bir örnek yazdırır.

---

## Artisan komutları

| Komut                                           | Ne yapar                                                             |
|-------------------------------------------------|----------------------------------------------------------------------|
| `php artisan make:rule-schema SignupRequest`    | `app/Http/Requests` içinde boş bir `RuleSchemaRequest`               |
| `php artisan make:rule-schema Product --m`      | `App\Models\Product` tablosundan doldurulmuş `ProductRequest`        |
| `php artisan rule-schema:auth all`              | `app/Http/Requests/Auth` içinde `Login`, `Register`, `ResetPassword` ve `UpdatePassword` request'leri |
| `php artisan rule-schema:auth login`            | Yalnızca biri (`login`, `register`, `reset-password`, `update-password`) |
| `php artisan rule-schema:show StoreProductRequest` | Derlenmiş kuralları, etiketleri ve mesajları yazdırır (`--method=PUT`, `--json`); argümansız bütün request'leri listeler |
| `php artisan rule-schema:convert OldRequest`    | Klasik bir `FormRequest`'i (veya JSON kural nesnesini) RuleSchema koduna çevirir; aynı kuralları ürettiği doğrulanır |
| `php artisan rule-schema:export StoreProductRequest` | JSON Schema veya OpenAPI (`--format=openapi`, `--output=`) |
| `php artisan rule-schema:typescript`            | Bütün request'ler için `resources/js/types/rule-schema.d.ts` dosyasına TypeScript tipleri |
| `php artisan rule-schema:fake StoreProductRequest` | Request'ten geçen örnek veri |

> `--m` ile request adını değil **model** adını verin (`Product`). Modelin kullandığı tablo mevcut olmalıdır.

**Üretilen kod.** Yukarıdaki `products` tablosu için `php artisan make:rule-schema Product --m` şu dosyayı yazar: `app/Http/Requests/ProductRequest.php`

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

## AI asistanları (Boost ve MCP)

Rule Schema, AI kod asistanlarının `'required|string'` dizilerine dönmek yerine doğru şema yazması için gereken her şeyle gelir.

**Laravel Boost için kılavuz ve skill.** [Laravel Boost](https://laravel.com/docs/boost) kullanıyorsanız `php artisan boost:install` (veya `boost:update`) çalıştırıp `alpayklncrsln/rule-schema` paketini seçin. Boost paketin kılavuzunu `CLAUDE.md` / `AGENTS.md` dosyasına ekler ve tüm API'yi anlatan `rule-schema-development` skill'ini kurar. İki dosya da `resources/boost` altındadır; içlerindeki her metot ve örnek test paketi tarafından doğrulanır.

**MCP sunucusu.** [`laravel/mcp`](https://github.com/laravel/mcp) kuruluysa (Laravel 12.41+) paket `rule-schema` adında yerel bir MCP sunucusu kaydeder:

```bash
composer require laravel/mcp
php artisan mcp:start rule-schema
```

Asistanınıza ekleyin, örneğin `.mcp.json` içinde:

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

| Araç | Ne yapar |
|------|----------|
| `list-schemas` | `app/Http/Requests` içindeki her `RuleSchemaRequest`'i alanlarıyla ve hazır şemalarla listeler. |
| `show-rules` | Bir request'in (veya `preset:login` gibi bir hazır şemanın) verilen HTTP metodu için derlendiği Laravel kurallarını ve mesajlarını birebir gösterir. |
| `validate-data` | Bir JSON verisini HTTP isteği olmadan request'e karşı doğrular; hataları veya temizlenmiş veriyi döndürür. |
| `convert-rules` | Klasik `'required\|string\|max:255'` kurallarını builder koduna çevirir. Her metodun orijinal kurala geri derlendiği kontrol edilir; çevrilemeyenler `->rule('...')` olarak kalır. |
| `generate-rules-from-model` | Bir modelin veritabanı sütunlarından taslak şema üretir. Dosya yazmaz. |
| `export-json-schema` | Bir request için JSON Schema, OpenAPI şeması veya TypeScript arayüzü döndürür. |
| `fake-data` | Request'ten geçen örnek veri döndürür. |

Bütün araçlar salt okunurdur. `validate-data`, `exists` / `unique` kurallarını yapılandırılmış veritabanınızda çalıştırır. Sunucuyu kapatmak için config dosyasını yayınlayın (`php artisan vendor:publish --tag=rule-schema-config`) ve `mcp.enabled` değerini `false` yapın.

---

## Kural referansı

Her kural metodu, gerçekçi bir çağrı ve derlendiği Laravel kuralının birebir hali. Satırlar koddan üretildi ve **her satır** `tests/Features/ReadmeReferenceTest.php` **tarafından çalıştırılıyor**; bu yüzden tablo paketten kopamaz.

Her metodun son parametresi isteğe bağlı özel mesajdır, örn. `->max(255, 'Çok uzun.')`. Tipe özel builder'ların eklediği tip kuralı (`string`, `numeric`, …) *Ürettiği* sütununda gösterilmez.

<details>
<summary><b>Her builder'da bulunan kurallar</b> (50)</summary>

`exclude*` kuralları, nerede çağrılırsa çağrılsın derlenmiş listenin başına konur: Laravel, bir alanın diğer kurallarını yalnızca onlardan önce gelen exclude kuralı için atlar.

`R::string('f')` üzerinde gösterildi; `R::numeric()`, `R::date()`, `R::file()`, `R::array()` ve `Rule::make()` üzerinde de aynıdır.

| Çağrı | Ürettiği |
|-------|----------|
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

Kural nesneleri sınıf adıyla gösterilir: `new Password(...)` Laravel'in `Password` kuralıdır, Türkiye kuralları `Alpayklncrsln\RuleSchema\Rules` altındaki sınıflardır.

| Çağrı | Ürettiği |
|-------|----------|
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

| Çağrı | Ürettiği |
|-------|----------|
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

| Çağrı | Ürettiği |
|-------|----------|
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

Dosya boyutları kilobayt cinsindendir.

| Çağrı | Ürettiği |
|-------|----------|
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

`doesntContain()` ve `inArrayKeys()` Laravel 12 veya üstünü gerektirir.

Elemanlar için ayrıca [`children()` / `each()`](#iç-içe-diziler-children-ve-each).

| Çağrı | Ürettiği |
|-------|----------|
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
<summary><b>Yalnızca `Rule::make()`</b> (10)</summary>

Klasik builder yukarıdaki bütün metotlara (tip kuralı eklemeden) ve bunlara sahiptir. `exists()` / `unique()` düz metin üretir.

| Çağrı | Ürettiği |
|-------|----------|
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

### Alan kısayolları: birebir çıktı

| Çağrı | Alan | Ürettiği |
|-------|------|----------|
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

### Hazır şemalar: birebir çıktı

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
