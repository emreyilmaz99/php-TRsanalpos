# php-TRsanalpos

[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE)
[![PHP Version](https://img.shields.io/badge/PHP-%5E8.3-blue)](https://www.php.net/)
[![Laravel](https://img.shields.io/badge/Laravel-10%20%7C%2011%20%7C%2012%20%7C%2013-red)](https://laravel.com)

> Bu paket [evrenonur/sanalpos](https://github.com/evrenonur/sanalpos) kütüphanesinin MIT lisanslı fork'u olarak başlamış, üzerine birkaç ek modül eklenmiştir.
> Orijinal kütüphane [CP.VPOS](https://github.com/cempehlivan/CP.VPOS) (.NET) projesinin PHP/Laravel portudur.

## SanalPos: Sanal Pos Entegrasyonlarını Basitleştirin

SanalPos, Türkiye'deki birçok bankanın ve ödeme kuruluşunun sanal POS entegrasyonlarını tek bir kod tabanı ile kullanmayı mümkün kılan PHP/Laravel kütüphanesidir. Bu sayede geliştiriciler, her banka için ayrı ayrı kod yazmak zorunda kalmadan, tüm sanal POS işlemlerini tek bir kütüphane üzerinden gerçekleştirebilirler.

## Bu fork'taki ek modüller

- **Hosted Payment (kart bankada — PCI-DSS SAQ-A uyumlu akış):** Iyzico CheckoutForm, Garanti BBVA Ortak Ödeme Sayfası, Akbank `/payhosting`, NestPay `3D_PAY_HOSTING`, Payten SESSIONTOKEN, Vakıfbank Common Payment, Vakıf Katılım CommonPaymentPage, PayNKolay form-redirect, Intertech VPOS (Denizbank + QNB Finansbank)
- **Live sandbox doğrulaması:** Iyzico, Garanti BBVA, Akbank, NestPay İş Bankası, NestPay Ziraat Bankası canlı sandbox'larında uçtan uca test edilmiş. NestPay ailesi için aynı recipe 12 banka kapsar.
- **Event dispatcher** (framework-agnostic + Laravel-aware): `PaymentInitiated`, `PaymentSucceeded`, `PaymentFailed` event'leri.
- **Idempotency:** `SaleRequest::idempotency_key` ile aynı butona iki kez basma korumalı. `DuplicateRequestException` + cache-backed dedup.
- **Webhook validation helper:** IP whitelist + timestamp (replay attack) kontrolü.
- **PII redaction:** Kart numarası ve CVV otomatik maskelenir (`__debugInfo` + `JsonSerializable`); plain-text PAN log'a sızmaz.
- **Capability marker interfaces:** `SupportsHostedPayment`, `SupportsRefund`, `SupportsSaleQuery`, `SupportsInstallmentQuery`. `$gateway instanceof SupportsHostedPayment` ile çağırmadan önce kontrol.
- **HTTP request/response logging:** PSR-3 logger (LoggerAware trait) üzerinden, PII maskeli.
- **PHPStan + GitHub Actions CI:** Level 3 + baseline.

## Özellikler

+ **Tek Kod Tabanı:** Farklı bankaların sanal pos entegrasyonları için ayrı ayrı kod yazmaya gerek kalmadan, tek bir API ile tüm işlemleri gerçekleştirebilirsiniz.
+ **Basitleştirilmiş İşlem Akışı:** Sanal pos işlemleri için gerekli tüm adımlar kütüphane tarafından otomatik olarak halledilir.
+ **3D Güvenli Ödeme Desteği:** 3D Güvenli Ödeme işlemleri için gerekli tüm adımlar desteklenir.
+ **Geniş Banka Kapsamı:** 35+ banka ve ödeme kuruluşu desteği.
+ **Ödeme Kuruluşu Komisyon Politikası:** CCPayment tabanlı kuruluşlarda taksit komisyonunu müşteriye veya satıcıya yansıtma seçeneği desteklenir.
+ **Laravel Entegrasyonu:** ServiceProvider, Facade ve config dosyası ile tam Laravel uyumluluğu.
+ **Bağımsız Kullanım:** Laravel olmadan da `SanalPosClient` statik sınıfı ile kullanılabilir.

## Gereksinimler

- PHP >= 8.3
- Laravel 10, 11, 12 veya 13
- ext-simplexml, ext-openssl, ext-json

## Kurulum

Composer ile projenize ekleyin:

```bash
composer require emreyilmaz99/php-trsanalpos
```

Laravel otomatik olarak ServiceProvider'ı ve Facade'ı kaydeder. Config dosyasını yayınlamak için:

```bash
php artisan vendor:publish --provider="Emreyilmaz99\SanalPos\SanalPosServiceProvider"
```

> **Not:** Bu paket fork olarak başlamıştır. Composer adı ve PHP namespace'i (`Emreyilmaz99\SanalPos`) bu fork'a özgüdür; orijinal `evrenonur/sanalpos` paketinden kullanıyorsanız hem `composer require` hem de `use` ifadelerini güncellemeniz gerekir.

## Kullanılabilir Sanal POS'lar

> **Hosted (banka barındırmalı)** sütunu, müşterinin kart bilgisini **bankanın kendi sayfasında** girdiği akışı belirtir (PCI-DSS SAQ-A uyumu).
> **⚠️** işareti, gateway override edilmiş ancak içeriğin henüz tam doğrulanmadığını gösterir (CCPayment ailesi için doc'a göre flow yazıldı, sandbox doğrulaması bekliyor).

| Sanal POS | Satış | Satış 3D | İptal | İade | Hosted |
| --------- | :---: | :------: | :---: | :---: | :----: |
| Paynet | ✔️ | ✔️ | ✔️ | ✔️ | ❌ |
| Akbank | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| Akbank Nestpay | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| Alternatif Bank | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| Anadolubank | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| Denizbank | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| QNB Finansbank | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| Finansbank Nestpay | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| Garanti BBVA | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| Halkbank | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| ING Bank | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| İş Bankası | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| Şekerbank | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| Türk Ekonomi Bankası | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| Türkiye Finans | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| Vakıfbank | ✔️ | ✔️ | ✔️ | ✔️ | ❌ |
| Yapı Kredi Bankası | ✔️ | ✔️ | ❌ | ❌ | ❌ |
| Ziraat Bankası | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| Kuveyt Türk | ✔️ | ✔️ | ❌ | ❌ | ❌ |
| Vakıf Katılım | ✔️ | ✔️ | ❌ | ❌ | ❌ |
| Cardplus | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| Paratika | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| Payten (MSU) | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| ZiraatPay | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| VakıfPayS | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| Iyzico | ✔️ | ✔️ | ✔️ | ✔️ | ✔️ |
| Sipay | ✔️ | ✔️ | ✔️ | ✔️ | ⚠️ |
| QNBpay | ✔️ | ✔️ | ✔️ | ✔️ | ⚠️ |
| ParamPos | ✔️ | ✔️ | ✔️ | ✔️ | ❌ |
| PayBull | ✔️ | ✔️ | ✔️ | ✔️ | ⚠️ |
| Parolapara | ✔️ | ✔️ | ✔️ | ✔️ | ⚠️ |
| IQmoney | ✔️ | ✔️ | ✔️ | ✔️ | ⚠️ |
| Ahlpay | ✔️ | ✔️ | ✔️ | ✔️ | ❌ |
| Moka | ✔️ | ✔️ | ✔️ | ✔️ | ❌ |
| Vepara | ✔️ | ✔️ | ✔️ | ✔️ | ⚠️ |
| Tami | ✔️ | ✔️ | ✔️ | ✔️ | ❌ |
| HalkÖde | ✔️ | ✔️ | ✔️ | ✔️ | ⚠️ |
| PayNKolay | ✔️ | ✔️ | ✔️ | ✔️ | ❌ |

> Capability matrisini otomatik üretmek için: `php tools/capability-matrix.php`

## API Bilgilerinin Ayarlanması - `MerchantAuth`

| Alan | Tür | Açıklama |
| ---- | --- | -------- |
| `bank_code` | `string` | Banka/ödeme kuruluşu kodu. `BankService` sabitlerini kullanın. |
| `merchant_id` | `string` | Firma kodu / Üye işyeri numarası |
| `merchant_user` | `string` | API kullanıcı adı |
| `merchant_password` | `string` | API kullanıcı şifresi |
| `merchant_storekey` | `string` | 3D store key / güvenlik anahtarı |
| `test_platform` | `bool` | `true` → test ortamı, `false` → canlı ortam |
| `installment_commission_policy` | `InstallmentCommissionPolicy` | CCPayment tabanlı kuruluşlarda taksit komisyonunun nasıl yansıtılacağını belirler. Varsayılan: `Default` |

### Taksit Komisyon Politikası

CCPayment altyapısını kullanan ödeme kuruluşlarında taksitli işlemlerde oluşan komisyon için aşağıdaki seçenekler kullanılabilir:

- `InstallmentCommissionPolicy::Default`: Gateway varsayılan davranışı kullanılır
- `InstallmentCommissionPolicy::ChargeToCustomer`: Komisyon müşteriye yansıtılır
- `InstallmentCommissionPolicy::AbsorbByMerchant`: Komisyon satıcı üzerinde bırakılır

```php
use Emreyilmaz99\SanalPos\Enums\InstallmentCommissionPolicy;

$auth = new MerchantAuth(
    bank_code: BankService::SIPAY,
    merchant_id: 'merchant-id',
    merchant_user: 'merchant-user',
    merchant_password: 'merchant-password',
    merchant_storekey: 'merchant-storekey',
    test_platform: true,
    installment_commission_policy: InstallmentCommissionPolicy::ChargeToCustomer,
);
```

## Kullanım Örnekleri

### 3D'siz Direkt Satış İşlemi

`payment_3d->confirm = false` gönderilmesi halinde 3D'siz çekim işlemi yapılır ve direkt olarak nihai sonuç döner.

```php
use Emreyilmaz99\SanalPos\SanalPosClient;
use Emreyilmaz99\SanalPos\DTOs\{MerchantAuth, SaleInfo, CustomerInfo, Payment3DConfig};
use Emreyilmaz99\SanalPos\DTOs\Requests\SaleRequest;
use Emreyilmaz99\SanalPos\Services\BankService;
use Emreyilmaz99\SanalPos\Enums\{Currency, Country};

$auth = new MerchantAuth(
    bank_code: BankService::QNBPAY,
    merchant_id: '20158',
    merchant_user: '07fb70f9d8de575f32baa6518e38c5d6',
    merchant_password: '61d97b2cac247069495be4b16f8604db',
    merchant_storekey: '$2y$10$N9IJkgazXMUwCzpn7NJrZePy3v.dIFOQUyW4yGfT3eWry6m.KxanK',
    test_platform: true,
);

$customerInfo = new CustomerInfo(
    tax_number: '1111111111',
    email_address: 'test@test.com',
    name: 'cem',
    surname: 'pehlivan',
    phone_number: '1111111111',
    address_description: 'adres',
    city_name: 'istanbul',
    country: Country::TUR,
    post_code: '34000',
    tax_office: 'maltepe',
    town_name: 'maltepe',
);

$saleRequest = new SaleRequest(
    order_number: dechex(time()),
    sale_info: new SaleInfo(
        card_name_surname: 'test kart',
        card_number: '4022780520669303',
        card_expiry_month: 1,
        card_expiry_year: 2050,
        card_cvv: '988',
        amount: 10.00,
        currency: Currency::TRY,
        installment: 1,
    ),
    payment_3d: new Payment3DConfig(confirm: false),
    customer_ip_address: '1.1.1.1',
    invoice_info: $customerInfo,
    shipping_info: $customerInfo,
);

$response = SanalPosClient::sale($saleRequest, $auth);

echo "Status: {$response->status->name}\n";
echo "Mesaj: {$response->message}\n";
echo "İşlem ID: {$response->transaction_id}\n";
```

### 3D Secure Satış İşlemi

`payment_3d->confirm = true` gönderilmesi halinde 3D'li satış işlemi başlatılır. `payment_3d->return_url` alanına 3D'den gelecek olan cevabın iletilmesi istenen URL girilmelidir.

```php
$saleRequest = new SaleRequest(
    order_number: dechex(time()),
    sale_info: new SaleInfo(
        card_name_surname: 'test kart',
        card_number: '4022780520669303',
        card_expiry_month: 1,
        card_expiry_year: 2050,
        card_cvv: '988',
        amount: 10.00,
        currency: Currency::TRY,
        installment: 1,
    ),
    payment_3d: new Payment3DConfig(
        confirm: true,
        return_url: 'https://example.com/payment/3d-response',
    ),
    customer_ip_address: request()->ip(),
    invoice_info: $customerInfo,
    shipping_info: $customerInfo,
);

$response = SanalPosClient::sale($saleRequest, $auth);

// status RedirectURL ise → $response->message içindeki URL'e yönlendirin
// status RedirectHTML ise → $response->message içindeki HTML'i tarayıcıda gösterin
```

### 3D Secure Satış İşlemi - 2. Adım

```php
use Emreyilmaz99\SanalPos\DTOs\Requests\Sale3DResponse;

// Controller method - 3D'den gelen callback
public function virtualPOS3DResponse(Request $request)
{
    $responseArray = $request->all();

    $response = SanalPosClient::sale3DResponse(
        new Sale3DResponse(responseArray: $responseArray),
        $auth
    );

    // $response->status → SaleResponseStatus::Success veya Error
    // $response->message → Sonuç mesajı
    // $response->transaction_id → İşlem ID
    // $response->private_response['response_1'] → callback verisi
    // $response->private_response['response_2'] → gerekiyorsa provider tamamlama yanıtı
}
```

> Siparişi yalnızca `status` `Success` ise ve `$response->order_number` kendi siparişinizle aynıysa ödenmiş sayın. Yapı Kredi'de dönen numara başına sıfır eklenerek 20 haneye tamamlanır; karşılaştırırken bunu hesaba katın.

### Hosted Ödeme Dönüşü ve Güvenlik

Banka dönüşü müşterinin tarayıcısından geçtiği için sahte olabilir. Kütüphane dönüşü banka imzasıyla veya bankaya sorgu atarak doğrular; doğrulayamazsa sonuç `Error` olur.

```php
use Emreyilmaz99\SanalPos\DTOs\Requests\HostedPaymentCallback;

$response = SanalPosClient::resolveHostedPayment(
    new HostedPaymentCallback(
        order_number: $order->number,   // kendi kaydınızdan; $request içinden ALMAYIN
        payload: $request->post(),      // yalnızca POST gövdesi, URL parametreleri imzayı bozar
        token: $order->payment_token,   // initializeHostedPayment() token döndüyse (Vakıfbank'ta zorunlu)
    ),
    $auth
);
```

- Siparişi yalnızca `$response->status === SaleResponseStatus::Success` ise ve `$response->order_number` kendi siparişinizle aynıysa ödenmiş sayın.
- Sipariş numaralarını sabit uzunlukta üretin. Bazı bankalar imzada alanları ayraçsız birleştirir; değişken uzunluk, komşu siparişlerin karışmasına izin verebilir.
- Aynı `transaction_id`'yi ikinci bir siparişte kabul etmeyin.

| Sanal POS | Doğrulama | Ek gereksinim |
| --------- | --------- | ------------- |
| Akbank, Denizbank, QNB Finansbank, Garanti BBVA, Nestpay | Banka imzası | `merchant_storekey` |
| PayNKolay | `hashDataV2` + işlem listesi | `merchant_storekey` (Secret Key), `merchant_user` (sx list) |
| Payten ailesi | İşlem sorgusu | API bilgilerinin sorgu yetkisi |
| Iyzico | Token ile sorgu + sepet numarası | — |
| Vakıfbank | Token ile durum sorgusu | `token` |
| Vakıf Katılım | Sipariş sorgusu | `extra['customer_id']` (müşteri no) |

Banka, Akbank/Denizbank/Garanti'de beklenenden farklı bir imza alan listesi gönderiyorsa listeyi bankadan teyit edip `extra['callback_hash_params']` ile tanımlayın; değeri dönüşten okuyup vermeyin.

### İptal İşlemi

```php
use Emreyilmaz99\SanalPos\DTOs\Requests\CancelRequest;

$cancelRequest = new CancelRequest(
    order_number: 'ORDER-001',
    transaction_id: 'TXN-001',
);

$response = SanalPosClient::cancel($cancelRequest, $auth);
```

### İade İşlemi

```php
use Emreyilmaz99\SanalPos\DTOs\Requests\RefundRequest;

$refundRequest = new RefundRequest(
    order_number: 'ORDER-001',
    refund_amount: 50.00,
    currency: Currency::TRY,
);

$response = SanalPosClient::refund($refundRequest, $auth);
```

### BIN Taksit Sorgulama

```php
use Emreyilmaz99\SanalPos\DTOs\Requests\BINInstallmentQueryRequest;

$request = new BINInstallmentQueryRequest(
    BIN: '411111',  // Kart numarasının ilk 6 hanesi
    currency: Currency::TRY,
);

$response = SanalPosClient::binInstallmentQuery($request, $auth);
```

### Laravel Facade ile Kullanım

```php
use Emreyilmaz99\SanalPos\Facades\SanalPos;

$response = SanalPos::sale($saleRequest, $auth);
$response = SanalPos::cancel($cancelRequest, $auth);
$response = SanalPos::refund($refundRequest, $auth);
```

## Sanal POS API Bilgileri

| Sanal POS | bank_code | merchant_id | merchant_user | merchant_password | merchant_storekey |
| --------- | --------- | ----------- | ------------- | ----------------- | ----------------- |
| Akbank | `BankService::AKBANK` | İş Yeri No | merchantSafeId | Terminal Safe ID | Secret Key |
| Akbank Nestpay | `BankService::AKBANK_NESTPAY` | Mağaza Kodu | Api Kullanıcısı | Api Şifresi | 3D Storekey |
| Garanti BBVA | `BankService::GARANTI_BBVA` | Firma Kodu | Terminal No | PROVAUT Şifresi | 3D Anahtarı |
| Vakıfbank | `BankService::VAKIFBANK` | Üye İşyeri No | POS No | Api Şifresi | — |
| Yapı Kredi | `BankService::YAPI_KREDI` | Firma Kodu | Terminal No | PosNet ID | ENCKEY |
| Iyzico | `BankService::IYZICO` | Üye İşyeri No | API Anahtarı | Güvenlik Anahtarı | — |
| Paynet | `BankService::PAYNET` | Paynet Merchant ID | Basic Auth kullanıcısı | Basic Auth şifresi | — |
| Sipay | `BankService::SIPAY` | Üye İşyeri ID | Uygulama Anahtarı | Uygulama Parolası | Merchant Key |
| QNBpay | `BankService::QNBPAY` | Üye İşyeri ID | Uygulama Anahtarı | Uygulama Parolası | Merchant Key |
| ParamPos | `BankService::PARAMPOS` | Client Code | Kullanıcı Adı | Şifre | Guid Anahtar |
| Moka | `BankService::MOKA` | Bayi Kodu | Api Kullanıcısı | Api Şifresi | — |
| Ahlpay | `BankService::AHLPAY` | Member ID | Api Kullanıcısı | Api Şifresi | API Key |
| Payten (MSU) | `BankService::PAYTEN` | Firma Kodu | Api Kullanıcısı | Api Şifresi | — |
| Tami | `BankService::TAMI` | Üye İşyeri No | Terminal No | KidValue\|KValue | Secret Key |
| PayNKolay | `BankService::PAYNKOLAY` | sx (Token) | sx list | sx iptal | Secret Key |

> Nestpay bankalarında (Alternatif Bank, Anadolubank, Denizbank, Halkbank, ING Bank, İş Bankası, Şekerbank, TEB, Türkiye Finans, Ziraat Bankası, Cardplus) alan eşlemesi aynıdır: Mağaza Kodu, Api Kullanıcısı, Api Şifresi, 3D Storekey.

## Proje Yapısı

```
src/
├── Contracts/              # VirtualPOSServiceInterface
├── Enums/                  # Currency, Country, ResponseStatus, vb.
├── Exceptions/             # HttpRequestException
├── Facades/                # Laravel Facade
├── Gateways/
│   ├── AbstractGateway.php # Tüm gateway'lerin temel sınıfı
│   ├── Banks/              # Banka gateway'leri
│   │   └── Nestpay/        # Nestpay altyapılı bankalar
│   └── Providers/          # Ödeme kuruluşu gateway'leri
│       ├── CCPayment/      # CCPayment altyapılı kuruluşlar
│       └── Payten/         # Payten altyapılı kuruluşlar
├── Support/                # StringHelper, ValidationHelper, XmlHelper, MakesHttpRequests
├── Infrastructure/
│   └── Iyzico/             # Iyzico özel altyapı sınıfları
├── DTOs/                   # Data Transfer Objects
│   ├── Requests/           # SaleRequest, CancelRequest, RefundRequest, vb.
│   ├── Responses/          # SaleResponse, CancelResponse, RefundResponse, vb.
│   └── ...                 # Bank, SaleInfo, CustomerInfo, MerchantAuth, vb.
├── Services/               # BankService
├── SanalPosClient.php      # Ana statik istemci
└── SanalPosServiceProvider.php
```

## Yapılandırma

Config dosyasında (`config/sanalpos.php`) aşağıdaki ayarlar mevcuttur:

| Ayar | Env Değişkeni | Varsayılan | Açıklama |
| ---- | ------------- | --------- | -------- |
| `test_mode` | `SANALPOS_TEST_MODE` | `true` | Tüm işlemleri test ortamına yönlendirir |
| `timeout` | `SANALPOS_TIMEOUT` | `60` | HTTP istek zaman aşımı (saniye) |
| `verify_ssl` | `SANALPOS_VERIFY_SSL` | `true` | SSL sertifika doğrulaması (production'da `true` olmalıdır) |
| `connect_timeout` | `SANALPOS_CONNECT_TIMEOUT` | `10` | HTTP bağlantı kurma zaman aşımı (saniye) |

## Hata Yönetimi

HTTP istekleri sırasında oluşan hatalar `HttpRequestException` olarak fırlatılır:

```php
use Emreyilmaz99\SanalPos\Exceptions\HttpRequestException;

try {
    $response = SanalPosClient::sale($saleRequest, $auth);
} catch (HttpRequestException $e) {
    // HTTP bağlantı hatası, timeout vb.
    echo $e->getMessage();
    echo $e->url; // Hata oluşan URL
} catch (\InvalidArgumentException $e) {
    // Validasyon hatası (eksik/hatalı parametre)
    echo $e->getMessage();
}
```

## Test

```bash
composer test
# veya
vendor/bin/pest
```

## Lisans

MIT lisansı altında dağıtılmaktadır. Detaylar için [LICENSE](LICENSE) dosyasına bakınız.


## Referans

Bu PHP paketi, [cempehlivan/CP.VPOS](https://github.com/cempehlivan/CP.VPOS) (.NET) kütüphanesinin mimari yapısı ve iş akışları temel alınarak geliştirilmiştir.
