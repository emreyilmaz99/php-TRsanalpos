<?php

/**
 * PayNKolay (N Kolay / Aktif Bank) hosted ödeme testleri.
 * Hash recipe sale3D ile aynı, kart alanları absent, /Vpos/Default.aspx form-POST.
 */

use Emreyilmaz99\SanalPos\Contracts\Capabilities\SupportsHostedPayment;
use Emreyilmaz99\SanalPos\DTOs\MerchantAuth;
use Emreyilmaz99\SanalPos\DTOs\Requests\HostedPaymentCallback;
use Emreyilmaz99\SanalPos\DTOs\Requests\HostedPaymentRequest;
use Emreyilmaz99\SanalPos\DTOs\SaleInfo;
use Emreyilmaz99\SanalPos\Enums\Currency;
use Emreyilmaz99\SanalPos\Enums\ResponseStatus;
use Emreyilmaz99\SanalPos\Enums\SaleResponseStatus;
use Emreyilmaz99\SanalPos\Gateways\Providers\PayNKolayGateway;

function payNKolayAuth(): MerchantAuth
{
    return new MerchantAuth(
        bank_code: '9975',
        merchant_id: 'TESTMERCHANT',
        merchant_user: 'USER',
        merchant_password: 'PASS',
        merchant_storekey: 'CUSTOMERKEY',
        test_platform: true,
    );
}

function payNKolayHostedRequest(): HostedPaymentRequest
{
    return new HostedPaymentRequest(
        order_number: 'ORDER-NKOLAY-1',
        customer_ip_address: '1.2.3.4',
        sale_info: new SaleInfo(currency: Currency::TRY, amount: 75.50, installment: 1),
        success_url: 'https://merchant.example/ok',
        fail_url: 'https://merchant.example/fail',
    );
}

it('PayNKolay hosted SupportsHostedPayment marker taşır', function () {
    expect(new PayNKolayGateway)->toBeInstanceOf(SupportsHostedPayment::class);
});

it('PayNKolay hosted /Vpos/Default.aspx\'a POST eder ve kart alanı içermez', function () {
    $res = (new PayNKolayGateway)->initializeHostedPayment(payNKolayHostedRequest(), payNKolayAuth());

    expect($res->status)->toBe(ResponseStatus::Success);
    expect($res->redirect_method)->toBe('POST');
    expect($res->redirect_url)->toContain('Vpos/Default.aspx');
    expect($res->form_fields)->not->toHaveKey('cardNo');
    expect($res->form_fields)->not->toHaveKey('cvc');
    expect($res->form_fields)->not->toHaveKey('cardHolderName');
});

it('PayNKolay hosted hash recipe doğrulanabilir', function () {
    $auth = payNKolayAuth();
    $req = payNKolayHostedRequest();
    $res = (new PayNKolayGateway)->initializeHostedPayment($req, $auth);
    $f = $res->form_fields;

    $expected = base64_encode(hash('sha512', implode('|', [
        $auth->merchant_id,
        $req->order_number,
        $f['amount'],
        $req->success_url,
        $req->fail_url,
        $f['rnd'],
        $auth->merchant_storekey,
        $auth->merchant_password,
    ]), true));

    expect($f['hash'])->toBe($expected);
});

it('PayNKolay hosted resolveHostedPayment geçerli imza + işlem listesi → Success', function () {
    $payload = [
        'CLIENT_REFERENCE_CODE' => 'ORDER-NKOLAY-1', 'MERCHANT_NO' => '400000002', 'REFERENCE_CODE' => 'REF-789',
        'AUTH_CODE' => '123456', 'RESPONSE_CODE' => 2, 'USE_3D' => true, 'RND' => '1645700316156',
        'INSTALLMENT' => 1, 'AUTHORIZATION_AMOUNT' => '75.50', 'CURRENCY_CODE' => 'TRY',
    ];
    $payload['hashDataV2'] = base64_encode(hash('sha512', '400000002|REF-789|123456|2|true|1645700316156|1|75.50|TRY|CUSTOMERKEY', true));
    $gateway = new class extends PayNKolayGateway
    {
        protected function httpPostForm(string $url, array $params, array $headers = []): string
        {
            return json_encode(['RESPONSE_CODE' => 2, 'LIST' => [
                ['REFERENCE_CODE' => 'REF-789', 'CLIENT_REFERENCE_CODE' => 'ORDER-NKOLAY-1'],
            ]]);
        }
    };
    $res = $gateway->resolveHostedPayment(new HostedPaymentCallback(order_number: 'ORDER-NKOLAY-1', payload: $payload), payNKolayAuth());

    expect($res->status)->toBe(SaleResponseStatus::Success);
    expect($res->transaction_id)->toBe('REF-789');
});

it('PayNKolay hosted AUTH_CODE=0 → Error', function () {
    $payload = ['CLIENT_REFERENCE_CODE' => 'X', 'RESPONSE_CODE' => '2', 'AUTH_CODE' => '0', 'RESPONSE_MSG' => 'declined'];
    $res = (new PayNKolayGateway)->resolveHostedPayment(
        new HostedPaymentCallback(order_number: 'X', payload: $payload),
        payNKolayAuth()
    );

    expect($res->status)->toBe(SaleResponseStatus::Error);
    expect($res->message)->toBe('declined');
});
