<?php

/**
 * Başka siparişin ödemesi bu siparişe yazılamamalı (Iyzico, Moka) ve
 * loglara CVV, kart numarası, API şifresi düşmemeli.
 */

use Emreyilmaz99\SanalPos\DTOs\CustomerInfo;
use Emreyilmaz99\SanalPos\DTOs\MerchantAuth;
use Emreyilmaz99\SanalPos\DTOs\Payment3DConfig;
use Emreyilmaz99\SanalPos\DTOs\Requests\HostedPaymentCallback;
use Emreyilmaz99\SanalPos\DTOs\Requests\Sale3DResponse;
use Emreyilmaz99\SanalPos\DTOs\Requests\SaleRequest;
use Emreyilmaz99\SanalPos\DTOs\SaleInfo;
use Emreyilmaz99\SanalPos\Enums\Country;
use Emreyilmaz99\SanalPos\Enums\Currency;
use Emreyilmaz99\SanalPos\Enums\SaleResponseStatus;
use Emreyilmaz99\SanalPos\Gateways\AbstractGateway;
use Emreyilmaz99\SanalPos\Gateways\Banks\AkbankGateway;
use Emreyilmaz99\SanalPos\Gateways\Banks\Nestpay\AlternatifBankGateway;
use Emreyilmaz99\SanalPos\Gateways\Banks\YapiKrediBankasiGateway;
use Emreyilmaz99\SanalPos\Gateways\Providers\IyzicoGateway;
use Emreyilmaz99\SanalPos\Gateways\Providers\MokaGateway;
use Emreyilmaz99\SanalPos\Infrastructure\Iyzico\IyzicoHttpClient;
use Emreyilmaz99\SanalPos\Services\BankService;
use Emreyilmaz99\SanalPos\Support\CardDataRedactor;
use GuzzleHttp\Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Psr\Log\AbstractLogger;

/** Nesnenin HTTP istemcisini sabit yanıt veren sahte istemciyle değiştirir, giden gövdeleri döner. */
function fakeHttp(object $target, string $body): ArrayObject
{
    $sent = new ArrayObject;
    $client = new Client(['handler' => function ($request) use ($sent, $body) {
        $sent[] = (string) $request->getBody();

        return Create::promiseFor(new Response(200, [], $body));
    }]);

    $class = new ReflectionClass($target);
    while (! $class->hasProperty('httpClient')) {
        $class = $class->getParentClass();
    }
    $class->getProperty('httpClient')->setValue($target, $client);

    return $sent;
}

function bindingAuth(string $bankCode = '9997'): MerchantAuth
{
    return new MerchantAuth(
        bank_code: $bankCode, merchant_id: '111', merchant_user: '222',
        merchant_password: 'GIZLISIFRE|KV', merchant_storekey: 'KEY', test_platform: true,
    );
}

function fakeIyzico(array $result): void
{
    $client = (new ReflectionMethod(IyzicoHttpClient::class, 'getInstance'))->invoke(null);
    fakeHttp($client, json_encode($result));
}

afterEach(fn () => (new ReflectionProperty(IyzicoHttpClient::class, 'instance'))->setValue(null, null));

it('Iyzico hosted: sonucu basketId ile siparişe bağlar', function (?string $basketId, SaleResponseStatus $expected) {
    fakeIyzico(['status' => 'success', 'paymentStatus' => 'SUCCESS', 'paymentId' => '1', 'conversationId' => 'SIPARIS', 'basketId' => $basketId]);

    $response = (new IyzicoGateway)->resolveHostedPayment(new HostedPaymentCallback('SIPARIS', ['token' => 't']), bindingAuth());

    expect($response->status)->toBe($expected)->and($response->order_number)->toBe('SIPARIS');
})->with([
    'kendi ödemesi' => ['SIPARIS', SaleResponseStatus::Success],
    'başka siparişin ödemesi' => ['UCUZ', SaleResponseStatus::Error],
    'basketId yok' => [null, SaleResponseStatus::Error],
]);

it('Iyzico 3D: sonucu basketId ile siparişe bağlar', function (string $basketId, string $claimed, SaleResponseStatus $expected) {
    fakeIyzico(['status' => 'success', 'paymentId' => '1', 'conversationId' => $claimed, 'basketId' => $basketId]);

    $response = (new IyzicoGateway)->sale3DResponse(new Sale3DResponse([
        'status' => 'success', 'mdStatus' => '1', 'paymentId' => '1', 'conversationId' => $claimed,
    ]), bindingAuth());

    expect($response->status)->toBe($expected);
})->with([
    'kendi ödemesi' => ['SIPARIS', 'SIPARIS', SaleResponseStatus::Success],
    'başka siparişin ödemesi' => ['UCUZ', 'PAHALI', SaleResponseStatus::Error],
    'sipariş numarası yok' => ['', '', SaleResponseStatus::Error],
]);

/** Yanıt biçimi: developer.mokaunited.com "Ödeme Detay Listesi". */
function mokaDetail(array $detail = []): string
{
    return json_encode(['ResultCode' => 'Success', 'Data' => [
        'IsSuccessful' => true,
        'PaymentDetail' => $detail + ['DealerPaymentId' => 27405, 'OtherTrxCode' => 'SIPARIS', 'Amount' => 20.1, 'PaymentStatus' => 2, 'TrxStatus' => 1],
        'PaymentTrxDetailList' => [
            ['TrxType' => 2, 'TrxStatus' => 2, 'VirtualPosOrderId' => 'ORDER-BASARISIZ'],
            ['TrxType' => 2, 'TrxStatus' => 1, 'VirtualPosOrderId' => ' ORDER-17060RYOG07011948'],
        ],
    ]]);
}

it('Moka 3D: ödemeyi sipariş numarasıyla sorgular ve onaylar', function () {
    $gateway = new MokaGateway;
    $sent = fakeHttp($gateway, mokaDetail());

    $response = $gateway->sale3DResponse(new Sale3DResponse([
        'hashValue' => 'x', 'resultCode' => '', 'resultMessage' => '', 'trxCode' => 'ORDER-SAHTE', 'OtherTrxCode' => 'SIPARIS',
    ]), bindingAuth());

    expect($response->status)->toBe(SaleResponseStatus::Success)
        ->and($response->transaction_id)->toBe('ORDER-17060RYOG07011948')
        ->and(json_decode($sent[0], true)['PaymentDealerRequest'])->toBe(['OtherTrxCode' => 'SIPARIS']);
});

it('Moka 3D: eşleşmeyen veya ödenmemiş kaydı reddeder', function (array $detail) {
    $gateway = new MokaGateway;
    fakeHttp($gateway, mokaDetail($detail));

    $response = $gateway->sale3DResponse(new Sale3DResponse(['trxCode' => 'ORDER-1', 'OtherTrxCode' => 'SIPARIS']), bindingAuth());

    expect($response->status)->toBe(SaleResponseStatus::Error);
})->with([
    'başka sipariş' => [['OtherTrxCode' => 'UCUZ']],
    'başarısız' => [['TrxStatus' => 2]],
    'iptal edilmiş' => [['PaymentStatus' => 3]],
]);

it('Moka 3D: sipariş numarası olmayan dönüşte bankaya gitmeden reddeder', function () {
    $gateway = new MokaGateway;
    $sent = fakeHttp($gateway, mokaDetail(['OtherTrxCode' => '']));

    expect($gateway->sale3DResponse(new Sale3DResponse(['trxCode' => 'ORDER-1']), bindingAuth())->status)->toBe(SaleResponseStatus::Error)
        ->and($sent)->toHaveCount(0);
});

dataset('loglayan gatewayler', function () {
    foreach ((new ReflectionClass(BankService::class))->getProperty('gatewayMap')->getValue() as $code => $class) {
        if (is_subclass_of($class, AbstractGateway::class) && $class !== IyzicoGateway::class) {
            yield class_basename($class) => [(string) $code, $class];
        }
    }
});

it('satış logunda CVV, kart numarası ve API şifresi görünmez', function (string $code, string $class, bool $secure) {
    $logger = new class extends AbstractLogger
    {
        public string $output = '';

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->output .= $message . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        }
    };
    $gateway = (new $class)->setLogger($logger);
    $sent = fakeHttp($gateway, '{"ResultCode":"Success","data":"x","token":"t","isSuccess":true}');
    $customer = new CustomerInfo(name: 'A', surname: 'B', email_address: 'a@b.c', tax_number: '1', country: Country::TUR);

    $gateway->sale(new SaleRequest(
        order_number: 'ORD1',
        sale_info: new SaleInfo(
            card_name_surname: 'A B', card_number: '4022780520669303', card_expiry_month: 1, card_expiry_year: 2050,
            card_cvv: '987', currency: Currency::TRY, amount: 10.0, installment: 1,
        ),
        payment_3d: new Payment3DConfig(confirm: $secure, return_url: 'https://e.test/r'),
        customer_ip_address: '1.1.1.1', invoice_info: $customer, shipping_info: $customer,
    ), bindingAuth($code));

    expect(count($sent))->toBeGreaterThan(0)
        ->and($logger->output)->toContain('sanalpos.http.request')
        ->not->toMatch('/(?<![\da-zA-Z])987(?![\da-zA-Z])/')
        ->not->toContain('4022780520669303');

    // Bu iki bankada merchant_password şifre değil, tarayıcı formunda da görünen kimliktir
    // (Akbank terminalSafeId, Yapı Kredi PosNet ID).
    if (! in_array($class, [AkbankGateway::class, YapiKrediBankasiGateway::class], true)) {
        expect($logger->output)->not->toContain('GIZLISIFRE');
    }
})->with('loglayan gatewayler')->with(['3Dsiz' => false, '3D' => true]);

it('metin gövdede hassas alanları maskeler, diğerlerini bozmaz', function (string $body, string $expected) {
    expect(CardDataRedactor::redactPayload($body))->toBe($expected);
})->with([
    'xml' => ['<a:KK_CVC>987</a:KK_CVC><Amount>987</Amount><Password>p&amp;q</Password>', '<a:KK_CVC>***</a:KK_CVC><Amount>987</Amount><Password>***</Password>'],
    'json' => ['{"cvv2":"987","cvc": 987,"password":"a\"b","amount":"987"}', '{"cvv2":"***","cvc": ***,"password":"***","amount":"987"}'],
    'form' => ['cvv=987&Amount=987&UserPass=p%21q&customerKey=abc', 'cvv=***&Amount=987&UserPass=***&customerKey=***'],
    'html' => ['<input name="cardcvv2" value="987"><input name="oid" value="987">', '<input name="cardcvv2" value="***"><input name="oid" value="987">'],
]);

it('Alternatif Bank güncel sanal pos adresini kullanır', function (string $method) {
    $url = (new ReflectionMethod(AlternatifBankGateway::class, $method))->invoke(new AlternatifBankGateway);

    expect(parse_url($url, PHP_URL_HOST))->toBe('sanalpos.alternatifbank.com.tr');
})->with(['getUrlAPILive', 'getUrl3DLive']);
