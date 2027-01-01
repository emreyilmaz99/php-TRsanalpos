<?php

/**
 * Sahte banka dönüşü (callback forgery) regresyon testleri.
 *
 * "Gerçek dönüş" örnekleri mewebstudio/pos test verilerinden alınmış, bankaların
 * test ortamlarında üretilmiş yanıtlardır; imza kurallarını bağımsız olarak sabitler.
 */

use Emreyilmaz99\SanalPos\DTOs\MerchantAuth;
use Emreyilmaz99\SanalPos\DTOs\Requests\HostedPaymentCallback;
use Emreyilmaz99\SanalPos\DTOs\Requests\Sale3DResponse;
use Emreyilmaz99\SanalPos\Enums\SaleResponseStatus;
use Emreyilmaz99\SanalPos\Gateways\Banks\AkbankGateway;
use Emreyilmaz99\SanalPos\Gateways\Banks\DenizbankGateway;
use Emreyilmaz99\SanalPos\Gateways\Banks\GarantiBBVAGateway;
use Emreyilmaz99\SanalPos\Gateways\Banks\Nestpay\IsBankasiGateway;
use Emreyilmaz99\SanalPos\Gateways\Banks\QNBFinansbankGateway;
use Emreyilmaz99\SanalPos\Gateways\Banks\VakifbankGateway;
use Emreyilmaz99\SanalPos\Gateways\Banks\VakifKatilimGateway;
use Emreyilmaz99\SanalPos\Gateways\Providers\PayNKolayGateway;
use Emreyilmaz99\SanalPos\Gateways\Providers\Payten\PaytenGateway;
use Emreyilmaz99\SanalPos\Support\StringHelper;

function forgeryAuth(string $id = 'MID', string $user = 'USER', string $password = 'PASS', string $storekey = 'GIZLI', array $extra = []): MerchantAuth
{
    return new MerchantAuth(
        bank_code: '9999', merchant_id: $id, merchant_user: $user, merchant_password: $password,
        merchant_storekey: $storekey, test_platform: true, extra: $extra,
    );
}

/** Ağ çağrılarına sabit yanıt veren gateway'ler: sağlayıcı ödemeyi bulamıyor. */
function offlineGateway(string $class): object
{
    return match ($class) {
        PaytenGateway::class => new class extends PaytenGateway
        {
            protected function formRequest(array $params, string $url): string
            {
                return '{"responseCode":"00","transactionList":[{"transactionType":"SALE","transactionStatus":"FA"}]}';
            }
        },
        PayNKolayGateway::class => new class extends PayNKolayGateway
        {
            protected function httpPostForm(string $url, array $params, array $headers = []): string
            {
                return '{"RESPONSE_CODE":2,"LIST":[{"REFERENCE_CODE":"REF","CLIENT_REFERENCE_CODE":"UCUZ"}]}';
            }
        },
        VakifKatilimGateway::class => new class extends VakifKatilimGateway
        {
            protected function httpPostXml(string $url, string $xml, string $contentType = ''): string
            {
                return '<R><ResponseCode>00</ResponseCode><VPosOrderData/></R>';
            }
        },
        default => new $class,
    };
}

function resolveForged(string $class, array $payload, ?MerchantAuth $auth = null, string $order = 'HEDEF'): SaleResponseStatus
{
    return offlineGateway($class)
        ->resolveHostedPayment(new HostedPaymentCallback($order, $payload), $auth ?? forgeryAuth(extra: ['customer_id' => '1']))
        ->status;
}

const FORGED_SUCCESS = [
    AkbankGateway::class => ['orderId' => 'HEDEF', 'responseCode' => 'VPS-0000', 'mdStatus' => '1', 'authCode' => '123456'],
    DenizbankGateway::class => ['OrderId' => 'HEDEF', 'ProcReturnCode' => '00', 'mdStatus' => '1'],
    QNBFinansbankGateway::class => ['OrderId' => 'HEDEF', 'ProcReturnCode' => '00', 'AuthCode' => '123456', '3DStatus' => '1', 'ResponseRnd' => 'PF638028511007418219'],
    VakifbankGateway::class => ['OrderId' => 'HEDEF', 'Rc' => '0000', 'AuthCode' => '123456'],
    VakifKatilimGateway::class => ['MerchantOrderId' => 'HEDEF', 'ResponseCode' => '00', 'AuthCode' => '123456'],
    PayNKolayGateway::class => ['CLIENT_REFERENCE_CODE' => 'HEDEF', 'RESPONSE_CODE' => '2', 'AUTH_CODE' => '123456', 'REFERENCE_CODE' => 'REF'],
    PaytenGateway::class => ['merchantPaymentId' => 'HEDEF', 'responseCode' => '00', 'pgTranId' => 'X'],
    IsBankasiGateway::class => ['clientid' => 'MID', 'oid' => 'HEDEF', 'mdStatus' => '1', 'ProcReturnCode' => '00', 'Response' => 'Approved'],
    GarantiBBVAGateway::class => ['clientid' => 'USER', 'oid' => 'HEDEF', 'mdstatus' => '1', 'procreturncode' => '00', 'response' => 'approved'],
];

dataset('gatewayler', array_combine(
    array_map(class_basename(...), array_keys(FORGED_SUCCESS)),
    array_map(static fn ($class) => [$class], array_keys(FORGED_SUCCESS)),
));

it('hosted: imzasız sahte dönüşü reddeder', function (string $class) {
    expect(resolveForged($class, FORGED_SUCCESS[$class]))->toBe(SaleResponseStatus::Error);
})->with('gatewayler');

it('hosted: uydurma imzayı reddeder', function (string $class) {
    $forged = FORGED_SUCCESS[$class] + [
        'hash' => 'X', 'HASH' => 'X', 'ResponseHash' => 'X', 'hashDataV2' => 'X', 'sdSha512' => 'X',
        'hashParams' => 'responseCode+orderId', 'HASHPARAMS' => 'OrderId:', 'hashparams' => 'oid:', 'hashparamsval' => 'X',
    ];

    expect(resolveForged($class, $forged))->toBe(SaleResponseStatus::Error);
})->with('gatewayler');

it('sale3DResponse: imzasız sahte dönüşü reddeder', function (string $class) {
    $response = offlineGateway($class)->sale3DResponse(new Sale3DResponse(FORGED_SUCCESS[$class]), forgeryAuth());

    expect($response->status)->toBe(SaleResponseStatus::Error);
})->with([DenizbankGateway::class, QNBFinansbankGateway::class, PaytenGateway::class]);

it('storekey boşken boş anahtarla üretilen imzayı reddeder', function () {
    $payload = ['clientid' => 'MID', 'mdStatus' => '1', 'oid' => 'HEDEF', 'ProcReturnCode' => '00', 'Response' => 'Approved'];
    $payload['HASH'] = base64_encode(hash('sha512', 'MID|1|HEDEF|00|Approved|', true));

    expect(resolveForged(IsBankasiGateway::class, $payload, forgeryAuth(storekey: '')))->toBe(SaleResponseStatus::Error);
});

it('başka işlemin imzası uydurma alan adıyla taşınamaz', function () {
    $signed = 'USER' . 'UCUZ' . '51' . 'Declined' . '0';

    $garanti = FORGED_SUCCESS[GarantiBBVAGateway::class] + ['hash' => strtoupper(hash('sha512', $signed . 'GIZLI'))];
    expect(resolveForged(GarantiBBVAGateway::class, $garanti + ['hashparamsval' => $signed]))->toBe(SaleResponseStatus::Error);
    expect(resolveForged(GarantiBBVAGateway::class, $garanti + ['hashparams' => 'z', 'z' => $signed]))->toBe(SaleResponseStatus::Error);

    $deniz = FORGED_SUCCESS[DenizbankGateway::class] + ['HASHPARAMS' => 'z', 'z' => $signed, 'HASH' => StringHelper::sha1Base64($signed . 'GIZLI')];
    expect(resolveForged(DenizbankGateway::class, $deniz))->toBe(SaleResponseStatus::Error);

    $nestpay = FORGED_SUCCESS[IsBankasiGateway::class] + ['HASHPARAMS' => 'z', 'z' => $signed, 'HASH' => base64_encode(hash('sha512', $signed . 'GIZLI', true))];
    expect(resolveForged(IsBankasiGateway::class, $nestpay))->toBe(SaleResponseStatus::Error);

    $akbank = FORGED_SUCCESS[AkbankGateway::class] + ['merchantSafeId' => 'USER', 'terminalSafeId' => 'PASS', 'hashParams' => 'z', 'z' => $signed, 'hash' => base64_encode(hash_hmac('sha512', $signed, 'GIZLI', true))];
    expect(resolveForged(AkbankGateway::class, $akbank))->toBe(SaleResponseStatus::Error);
});

it('QNB: reddedilen işlemin imzası alan sınırı kaydırılarak onaya çevrilemez', function () {
    // Gerçekte: AuthCode='', ProcReturnCode='V033', 3DStatus='1', ResponseRnd='PF638028511007418219'
    $hash = StringHelper::sha1Base64('MIDGIZLI' . 'HEDEF' . 'V033' . '1' . 'PF638028511007418219' . 'USER');
    $shifted = [
        'OrderId' => 'HEDEF', 'AuthCode' => 'V0331PF638028511', 'ProcReturnCode' => '00',
        '3DStatus' => '7', 'ResponseRnd' => '418219', 'ResponseHash' => $hash,
    ];

    expect(resolveForged(QNBFinansbankGateway::class, $shifted))->toBe(SaleResponseStatus::Error);
});

it('Denizbank: hata kodu Response alanına kaydırılamaz', function () {
    // Gerçekte: OrderId='HEDEF00', ProcReturnCode='81', Response='', mdStatus='1'
    $shifted = [
        'OrderId' => 'HEDEF', 'ProcReturnCode' => '00', 'Response' => '81', 'mdStatus' => '1',
        'HASHPARAMS' => 'Version:PurchAmount:Exponent:Currency:OkUrl:FailUrl:MD:OrderId:ProcReturnCode:Response:mdStatus:',
        'HASH' => StringHelper::sha1Base64('HEDEF00811' . 'GIZLI'),
    ];

    expect(resolveForged(DenizbankGateway::class, $shifted))->toBe(SaleResponseStatus::Error);
});

it('PayNKolay: geçerli imzalı ucuz ödeme başka siparişe yazılamaz', function () {
    $payload = [
        'CLIENT_REFERENCE_CODE' => 'HEDEF', 'MERCHANT_NO' => '1', 'REFERENCE_CODE' => 'REF', 'AUTH_CODE' => '123456',
        'RESPONSE_CODE' => '2', 'USE_3D' => 'true', 'RND' => '9', 'INSTALLMENT' => '1', 'AUTHORIZATION_AMOUNT' => '1.00', 'CURRENCY_CODE' => 'TRY',
    ];
    $payload['hashDataV2'] = base64_encode(hash('sha512', '1|REF|123456|2|true|9|1|1.00|TRY|GIZLI', true));

    expect(resolveForged(PayNKolayGateway::class, $payload))->toBe(SaleResponseStatus::Error);
    expect(resolveForged(PayNKolayGateway::class, ['CLIENT_REFERENCE_CODE' => 'UCUZ'] + $payload, order: 'UCUZ'))->toBe(SaleResponseStatus::Success);
});

dataset('gerçek dönüşler', [
    'Akbank' => fn () => [
        AkbankGateway::class,
        forgeryAuth('', '2023090417500272654BD9A49CF07574', '2023090417500284633D137A249DBBEB', '3230323330393034313735303032363031353172675f357637355f3273387373745f7233725f73323333383737335f323272383774767276327672323531355f'),
        '2024041811DA', 'authCode',
        [
            'txnCode' => '1000', 'responseCode' => 'VPS-0000', 'responseMessage' => 'BAŞARILI', 'hostResponseCode' => '00',
            'hostMessage' => '000 ONAY KODU XXXXXX', 'txnDateTime' => '2024-04-18T20:27:45.000',
            'merchantSafeId' => '2023090417500272654BD9A49CF07574', 'terminalSafeId' => '2023090417500284633D137A249DBBEB',
            'cardHolderName' => 'TD**', 'orderId' => '2024041811DA', 'authCode' => '306456', 'rrn' => '411024360235',
            'batchNumber' => '43', 'stan' => '86', 'additionalInstallCount' => '0', 'deferingMonth' => '2',
            'ccbEarnedRewardAmount' => '0.01', 'ccbBalanceRewardAmount' => '215.62', 'ccbRewardDesc' => 'CHIP PARA',
            'pcbEarnedRewardAmount' => '0.00', 'pcbBalanceRewardAmount' => '0.00', 'pcbRewardDesc' => '',
            'xcbEarnedRewardAmount' => '0.00', 'xcbBalanceRewardAmount' => '0.00', 'xcbRewardDesc' => '',
            'hashParams' => 'txnCode+responseCode+responseMessage+hostResponseCode+hostMessage+txnDateTime+merchantSafeId+terminalSafeId+orderId+cardHolderName+authCode+rrn+batchNumber+stan+additionalInstallCount+deferingMonth+ccbEarnedRewardAmount+ccbBalanceRewardAmount+ccbRewardDesc+pcbEarnedRewardAmount+pcbBalanceRewardAmount+xcbEarnedRewardAmount+xcbBalanceRewardAmount',
            'hash' => 'PO/pybfGrY7fesPoAq2U2B1bkpudx659yMyjTnnfP/Cw5MKR1t7mKvRnZdPBxu9nCC7qJFdr3mJSPTdMwYc3SA==',
        ],
    ],
    'QNB Finansbank' => fn () => [
        QNBFinansbankGateway::class, forgeryAuth('085300000009704', 'QNB_API_KULLANICI_3DPAY', 'UcBN0', '12345678'), '2022103121CA', 'AuthCode',
        [
            'OrderId' => '2022103121CA', 'AuthCode' => 'S28031', 'ProcReturnCode' => '00', '3DStatus' => '1',
            'ResponseRnd' => 'PF638028543970517651', 'ResponseHash' => 'R3sOuVFWDP8nvu9mtVtvLxwlqow=',
        ],
    ],
    'NestPay' => fn () => [
        IsBankasiGateway::class, forgeryAuth('190200000', 'ISBANKAPI', 'ISBANK07', '123456'), '202210308C0F', 'AuthCode',
        [
            'ReturnOid' => '202210308C0F', 'TRANID' => null, 'hashAlgorithm' => 'ver3', 'PAResSyntaxOK' => 'true', 'firmaadi' => 'John Doe',
            'islemtipi' => 'Auth', 'lang' => 'tr', 'merchantID' => '190200000', 'maskedCreditCard' => '4355 08** **** 4358', 'amount' => '1.01',
            'sID' => '1', 'ACQBIN' => '454672', 'Ecom_Payment_Card_ExpDate_Year' => '26', 'EXTRA_CARDBRAND' => 'VISA', 'Email' => 'mail@customer.com',
            'MaskedPan' => '435508***4358', 'acqStan' => '184784', 'merchantName' => 'Ziraat 3D_Pay', 'clientIp' => '89.244.149.137',
            'EXTRA_KAZANILANPUAN' => '000000010.00', 'okUrl' => 'http://localhost/akbank/3d-pay/response.php',
            'md' => '435508:51104213993AC8DFE8839C7F7E391B461115D09A1D88948C8ACE421D7D7EAA5A:3545:##190200000', 'ProcReturnCode' => '00',
            'payResults_dsId' => '1', 'taksit' => null, 'TransId' => '22303RqiC11252', 'EXTRA_TRXDATE' => '20221030 17:42:33',
            'Ecom_Payment_Card_ExpDate_Month' => '12', 'storetype' => '3d_pay', 'Response' => 'Approved', 'SettleId' => '2383',
            'mdErrorMsg' => 'Y-status/Challenge authentication via ACS: https://3ds-acs.test.modirum.com/mdpayacs/creq?token=214711321.1667140951.Ud_jQl3B2l1',
            'ErrMsg' => null, 'PAResVerified' => 'true', 'cavv' => 'ABABBCgghAAAAABllJMDdZdTdic=', 'digest' => 'digest', 'HostRefNum' => '230317184784',
            'callbackCall' => 'true', 'AuthCode' => '216981', 'failUrl' => 'http://localhost/akbank/3d-pay/response.php', 'xid' => 'N1An1iS5iN4u/1VWS6CgzSGRtN0=',
            'encoding' => 'ISO-8859-9', 'currency' => '949', 'oid' => '202210308C0F', 'mdStatus' => '1', 'dsId' => '1', 'eci' => '05', 'version' => '2.0',
            'EXTRA_CARDISSUER' => 'AKBANK T.A.S.', 'clientid' => '190200000', 'txstatus' => 'Y',
            'HASH' => 'jVgcwtx4vxxAcX8+ajsrrzp77k9uaGu1pjDQfCpoUG95y2MwwGipc6cF3kESiTphjV8/1ESSc6zg9KyTSxUnzA==', 'rnd' => 'J/jGATA5LLVaMfpU+Yyu',
        ],
    ],
]);

it('gerçek banka dönüşünü kabul eder, değiştirilmişini reddeder', function (string $class, MerchantAuth $auth, string $order, string $signedField, array $payload) {
    expect(resolveForged($class, $payload, $auth, $order))->toBe(SaleResponseStatus::Success)
        ->and(resolveForged($class, $payload, $auth, 'HEDEF'))->toBe(SaleResponseStatus::Error)
        ->and(resolveForged($class, [$signedField => '999999'] + $payload, $auth, $order))->toBe(SaleResponseStatus::Error);
})->with('gerçek dönüşler');

it('Denizbank ve Garanti imza kuralı gerçek dönüşlerle eşleşir', function () {
    // Örnekler başarısız/yarım işlem olduğundan imza metodu doğrudan sınanır.
    $deniz = [
        'Version' => '', 'PurchAmount' => 320, 'Exponent' => '', 'Currency' => '949',
        'OkUrl' => 'https://localhost/pos/examples/interpos/3d/success.php', 'FailUrl' => 'https://localhost/pos/examples/interpos/3d/fail.php',
        'MD' => '', 'OrderId' => '20220327140D', 'ProcReturnCode' => '81', 'Response' => '', 'mdStatus' => '0',
        'HASH' => '9DZVckklZFjuoA7sl4MN0l7VDMo=',
        'HASHPARAMS' => 'Version:PurchAmount:Exponent:Currency:OkUrl:FailUrl:MD:OrderId:ProcReturnCode:Response:mdStatus:',
    ];
    $check = new ReflectionMethod(DenizbankGateway::class, 'isCallbackAuthentic');
    expect($check->invoke(new DenizbankGateway, $deniz, forgeryAuth('3123', 'InterTestApi', '3', 'gDg1N')))->toBeTrue();
    expect($check->invoke(new DenizbankGateway, ['OrderId' => 'HEDEF'] + $deniz, forgeryAuth('3123', 'InterTestApi', '3', 'gDg1N')))->toBeFalse();

    $garanti = [
        'clientid' => '30691298', 'oid' => '2023100354BB', 'authcode' => '', 'procreturncode' => '', 'response' => '', 'mdstatus' => '1',
        'cavv' => 'xgRlQDz4AAAAAAAAAAAAAAAAAAA=', 'eci' => '02',
        'md' => 'aW5kZXg6MDJ6LjAI5iAcKf/ilXjYIOnTh4t+deHrtwO8ze7tPTL1YCDcBe8KEpuq6HDLYbqQSluL7p3kGcpFzX9s9XcegNhHMsDszxqGd33+p+p5sULGrDF3J2GGfiJDwan4ku7+eiTyS8x2xS9pUy7PTgMGc6jw94aLfXLHskhvY7FYWrymzQ==',
        'rnd' => 'kW094tPzNEhqORzzCsLB', 'hashparams' => 'clientid:oid:authcode:procreturncode:response:mdstatus:cavv:eci:md:rnd:',
        'hash' => '416B6253425E73184F118CC02E3BAA393622059BF6B0865D83F501E55A61339B9EC659CBCF7297EDECC1B17BF6281D90CC0AD8EDF3E1EFE94432ACCEAF79B26E',
    ];
    $check = new ReflectionMethod(GarantiBBVAGateway::class, 'validateCallbackHash');
    expect($check->invoke(new GarantiBBVAGateway, $garanti, forgeryAuth('7000679', '30691298', '123qweASD/', '12345678')))->toBeTrue();
    expect($check->invoke(new GarantiBBVAGateway, ['procreturncode' => '00'] + $garanti, forgeryAuth('7000679', '30691298', '123qweASD/', '12345678')))->toBeFalse();
});
