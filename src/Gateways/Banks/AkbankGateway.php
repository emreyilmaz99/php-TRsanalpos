<?php

namespace Emreyilmaz99\SanalPos\Gateways\Banks;

use Emreyilmaz99\SanalPos\Contracts\Capabilities\SupportsHostedPayment;
use Emreyilmaz99\SanalPos\Contracts\Capabilities\SupportsRefund;
use Emreyilmaz99\SanalPos\DTOs\MerchantAuth;
use Emreyilmaz99\SanalPos\DTOs\Requests\CancelRequest;
use Emreyilmaz99\SanalPos\DTOs\Requests\HostedPaymentCallback;
use Emreyilmaz99\SanalPos\DTOs\Requests\HostedPaymentRequest;
use Emreyilmaz99\SanalPos\DTOs\Requests\RefundRequest;
use Emreyilmaz99\SanalPos\DTOs\Requests\Sale3DResponse;
use Emreyilmaz99\SanalPos\DTOs\Requests\SaleRequest;
use Emreyilmaz99\SanalPos\DTOs\Responses\CancelResponse;
use Emreyilmaz99\SanalPos\DTOs\Responses\HostedPaymentResponse;
use Emreyilmaz99\SanalPos\DTOs\Responses\RefundResponse;
use Emreyilmaz99\SanalPos\DTOs\Responses\SaleResponse;
use Emreyilmaz99\SanalPos\Enums\Currency;
use Emreyilmaz99\SanalPos\Enums\ResponseStatus;
use Emreyilmaz99\SanalPos\Enums\SaleResponseStatus;
use Emreyilmaz99\SanalPos\Gateways\AbstractGateway;
use Emreyilmaz99\SanalPos\Support\CallbackVerifier;
use Emreyilmaz99\SanalPos\Support\StringHelper;

class AkbankGateway extends AbstractGateway implements SupportsHostedPayment, SupportsRefund
{
    private string $urlAPITest = 'https://apipre.akbank.com/api/v1/payment/virtualpos/transaction/process';

    private string $urlAPILive = 'https://api.akbank.com/api/v1/payment/virtualpos/transaction/process';

    private string $url3DTest = 'https://virtualpospaymentgatewaypre.akbank.com/securepay';

    private string $url3DLive = 'https://virtualpospaymentgateway.akbank.com/securepay';

    private string $urlPayHostingTest = 'https://virtualpospaymentgatewaypre.akbank.com/payhosting';

    private string $urlPayHostingLive = 'https://virtualpospaymentgateway.akbank.com/payhosting';

    public function sale(SaleRequest $request, MerchantAuth $auth): SaleResponse
    {
        $request->sale_info->currency = $request->sale_info->currency ?? Currency::TRY;
        $request->sale_info->installment = $request->sale_info->installment > 1 ? $request->sale_info->installment : 1;

        if ($request->payment_3d?->confirm === true) {
            return $this->sale3D($request, $auth);
        }

        $response = new SaleResponse(order_number: $request->order_number);

        $totalStr = StringHelper::formatAmount($request->sale_info->amount);
        $email = ! empty($request->invoice_info?->email_address) ? $request->invoice_info->email_address : 'test@test.com';

        $req = [
            'version' => '1.00',
            'txnCode' => '1000',
            'requestDateTime' => date('Y-m-d\TH:i:s.v'),
            'randomNumber' => $this->getRandomHex(128),
            'terminal' => [
                'merchantSafeId' => $auth->merchant_user,
                'terminalSafeId' => $auth->merchant_password,
            ],
            'order' => [
                'orderId' => $request->order_number,
            ],
            'card' => [
                'cardHolderName' => $request->sale_info->card_name_surname,
                'cardNumber' => $request->sale_info->card_number,
                'cvv2' => $request->sale_info->card_cvv,
                'expireDate' => str_pad($request->sale_info->card_expiry_month, 2, '0', STR_PAD_LEFT) . substr((string) $request->sale_info->card_expiry_year, 2),
            ],
            'transaction' => [
                'amount' => $totalStr,
                'currencyCode' => $request->sale_info->currency->value,
                'motoInd' => 0,
                'installCount' => $request->sale_info->installment,
            ],
            'customer' => [
                'emailAddress' => $email,
                'ipAddress' => $request->customer_ip_address,
            ],
        ];

        $link = $auth->test_platform ? $this->urlAPITest : $this->urlAPILive;
        $responseStr = $this->jsonRequest($req, $link, $auth);
        $responseDic = json_decode($responseStr, true) ?? [];

        $response->private_response = $responseDic;

        if (($responseDic['responseCode'] ?? '') === 'VPS-0000') {
            $transaction_id = '';
            if (isset($responseDic['transaction']['authCode'])) {
                $transaction_id = (string) $responseDic['transaction']['authCode'];
            }
            $response->status = SaleResponseStatus::Success;
            $response->message = 'İşlem başarılı';
            $response->transaction_id = $transaction_id;

            return $response;
        }

        $errorMsg = 'İşlem sırasında bir hata oluştu';
        if (! empty($responseDic['responseMessage'])) {
            $errorMsg = $responseDic['responseMessage'];
        } elseif (($responseDic['code'] ?? '') === '401') {
            $errorMsg = 'Sanal pos üye işyeri bilgilerinizi kontrol ediniz';
        }

        $response->status = SaleResponseStatus::Error;
        $response->message = $errorMsg;

        return $response;
    }

    private function sale3D(SaleRequest $request, MerchantAuth $auth): SaleResponse
    {
        $response = new SaleResponse(order_number: $request->order_number);

        $totalStr = StringHelper::formatAmount($request->sale_info->amount);
        $email = ! empty($request->invoice_info?->email_address) ? $request->invoice_info->email_address : 'test@test.com';

        $req = [
            'paymentModel' => '3D',
            'txnCode' => '3000',
            'merchantSafeId' => $auth->merchant_user,
            'terminalSafeId' => $auth->merchant_password,
            'orderId' => $request->order_number,
            'lang' => 'TR',
            'amount' => $totalStr,
            'currencyCode' => (string) $request->sale_info->currency->value,
            'installCount' => (string) $request->sale_info->installment,
            'okUrl' => $request->payment_3d->return_url,
            'failUrl' => $request->payment_3d->return_url,
            'emailAddress' => $email,
            'creditCard' => $request->sale_info->card_number,
            'expiredDate' => str_pad($request->sale_info->card_expiry_month, 2, '0', STR_PAD_LEFT) . substr((string) $request->sale_info->card_expiry_year, 2),
            'cvv' => $request->sale_info->card_cvv,
            'randomNumber' => $this->getRandomHex(128),
            'requestDateTime' => date('Y-m-d\TH:i:s.v'),
            'hash' => '',
        ];

        $hashItems = $req['paymentModel'] . $req['txnCode'] . $req['merchantSafeId'] .
            $req['terminalSafeId'] . $req['orderId'] . $req['lang'] .
            $req['amount'] . $req['currencyCode'] . $req['installCount'] .
            $req['okUrl'] . $req['failUrl'] . $req['emailAddress'] .
            $req['creditCard'] . $req['expiredDate'] . $req['cvv'] .
            $req['randomNumber'] . $req['requestDateTime'];

        $req['hash'] = $this->hmacHash($hashItems, $auth->merchant_storekey);

        $link = $auth->test_platform ? $this->url3DTest : $this->url3DLive;
        $responseStr = $this->formRequest($req, $link);

        $response->private_response = ['stringResponse' => $responseStr];

        if (str_contains($responseStr, 'action="' . $req['failUrl'] . '"')) {
            $form = StringHelper::getFormParams($responseStr);
            if (! empty($form['responseMessage'])) {
                $response->status = SaleResponseStatus::Error;
                $response->message = $form['responseMessage'];

                return $response;
            }
        }

        $response->status = SaleResponseStatus::RedirectHTML;
        $response->message = $responseStr;

        return $response;
    }

    public function sale3DResponse(Sale3DResponse $request, MerchantAuth $auth): SaleResponse
    {
        $response = new SaleResponse;
        $response->private_response = ['response_1' => $request->responseArray];

        if (! empty($request->responseArray['orderId'])) {
            $response->order_number = $request->responseArray['orderId'];
        }

        if (($request->responseArray['responseCode'] ?? '') === 'VPS-0000' && ($request->responseArray['mdStatus'] ?? '') === '1') {
            $req = [
                'version' => '1.00',
                'txnCode' => '1000',
                'requestDateTime' => date('Y-m-d\TH:i:s.v'),
                'randomNumber' => $this->getRandomHex(128),
                'terminal' => [
                    'merchantSafeId' => $auth->merchant_user,
                    'terminalSafeId' => $auth->merchant_password,
                ],
                'order' => [
                    'orderId' => $request->responseArray['orderId'] ?? '',
                ],
                'transaction' => [
                    'amount' => $request->responseArray['amount'] ?? '',
                    'currencyCode' => $request->currency?->value ?? 949,
                    'motoInd' => 0,
                    'installCount' => (int) ($request->responseArray['installCount'] ?? 1),
                ],
                'secureTransaction' => [
                    'secureId' => $request->responseArray['secureId'] ?? '',
                    'secureEcomInd' => $request->responseArray['secureEcomInd'] ?? '',
                    'secureData' => $request->responseArray['secureData'] ?? '',
                    'secureMd' => $request->responseArray['secureMd'] ?? '',
                ],
            ];

            $link = $auth->test_platform ? $this->urlAPITest : $this->urlAPILive;
            $responseStr = $this->jsonRequest($req, $link, $auth);
            $responseDic = json_decode($responseStr, true) ?? [];

            $response->private_response['response_2'] = $responseDic;

            if (($responseDic['responseCode'] ?? '') === 'VPS-0000') {
                $transaction_id = '';
                if (isset($responseDic['transaction']['authCode'])) {
                    $transaction_id = (string) $responseDic['transaction']['authCode'];
                }
                $response->status = SaleResponseStatus::Success;
                $response->message = 'İşlem başarılı';
                $response->transaction_id = $transaction_id;

                return $response;
            }

            $errorMsg = 'İşlem sırasında bir hata oluştu';
            if (! empty($responseDic['responseMessage'])) {
                $errorMsg = $responseDic['responseMessage'];
            } elseif (($responseDic['code'] ?? '') === '401') {
                $errorMsg = 'Sanal pos üye işyeri bilgilerinizi kontrol ediniz';
            }

            $response->status = SaleResponseStatus::Error;
            $response->message = $errorMsg;

            return $response;
        } elseif (! empty($request->responseArray['responseMessage'])) {
            $response->status = SaleResponseStatus::Error;
            $response->message = $request->responseArray['responseMessage'];
        } else {
            $response->status = SaleResponseStatus::Error;
            $response->message = '3D doğrulaması başarısız';
        }

        return $response;
    }

    public function cancel(CancelRequest $request, MerchantAuth $auth): CancelResponse
    {
        $response = new CancelResponse(status: ResponseStatus::Error);

        $req = [
            'version' => '1.00',
            'txnCode' => '1003',
            'requestDateTime' => date('Y-m-d\TH:i:s.v'),
            'randomNumber' => $this->getRandomHex(128),
            'terminal' => [
                'merchantSafeId' => $auth->merchant_user,
                'terminalSafeId' => $auth->merchant_password,
            ],
            'order' => ['orderId' => $request->order_number],
            'customer' => ['ipAddress' => $request->customer_ip_address],
        ];

        $link = $auth->test_platform ? $this->urlAPITest : $this->urlAPILive;
        $responseStr = $this->jsonRequest($req, $link, $auth);
        $responseDic = json_decode($responseStr, true) ?? [];

        $response->private_response = $responseDic;

        if (($responseDic['responseCode'] ?? '') === 'VPS-0000') {
            $response->status = ResponseStatus::Success;
            $response->message = 'İşlem başarılı';
        } elseif (! empty($responseDic['responseMessage'])) {
            $response->message = $responseDic['responseMessage'];
        } else {
            $response->message = 'İşlem iade edilemedi';
        }

        return $response;
    }

    public function refund(RefundRequest $request, MerchantAuth $auth): RefundResponse
    {
        $response = new RefundResponse(status: ResponseStatus::Error);

        $totalStr = StringHelper::formatAmount($request->refund_amount);

        $req = [
            'version' => '1.00',
            'txnCode' => '1002',
            'requestDateTime' => date('Y-m-d\TH:i:s.v'),
            'randomNumber' => $this->getRandomHex(128),
            'terminal' => [
                'merchantSafeId' => $auth->merchant_user,
                'terminalSafeId' => $auth->merchant_password,
            ],
            'order' => ['orderId' => $request->order_number],
            'customer' => ['ipAddress' => $request->customer_ip_address],
            'transaction' => [
                'amount' => $totalStr,
                'currencyCode' => $request->currency?->value ?? 949,
            ],
        ];

        $link = $auth->test_platform ? $this->urlAPITest : $this->urlAPILive;
        $responseStr = $this->jsonRequest($req, $link, $auth);
        $responseDic = json_decode($responseStr, true) ?? [];

        $response->private_response = $responseDic;

        if (($responseDic['responseCode'] ?? '') === 'VPS-0000') {
            $response->status = ResponseStatus::Success;
            $response->message = 'İşlem başarılı';
            $response->refund_amount = $request->refund_amount;
        } elseif (! empty($responseDic['responseMessage'])) {
            $response->message = $responseDic['responseMessage'];
        } else {
            $response->message = 'İşlem iade edilemedi';
        }

        return $response;
    }

    // Hosted mode docs: Akbank VPos 3D_PAY_HOSTING — kart bankanın kendi sayfasında alınır.
    // Endpoint: /payhosting (securepay'den farklı), hash recipe sale3D ile aynı ama kart alanları yok.
    public function initializeHostedPayment(HostedPaymentRequest $request, MerchantAuth $auth): HostedPaymentResponse
    {
        $response = new HostedPaymentResponse(order_number: $request->order_number);

        $request->sale_info->currency = $request->sale_info->currency ?? Currency::TRY;
        $request->sale_info->installment = $request->sale_info->installment > 1 ? $request->sale_info->installment : 1;

        $totalStr = StringHelper::formatAmount($request->sale_info->amount);
        $email = ! empty($request->invoice_info?->email_address) ? $request->invoice_info->email_address : 'test@test.com';

        $req = [
            'paymentModel' => '3D_PAY_HOSTING',
            'txnCode' => '3000',
            'merchantSafeId' => $auth->merchant_user,
            'terminalSafeId' => $auth->merchant_password,
            'orderId' => $request->order_number,
            'lang' => strtoupper($request->language ?: 'tr'),
            'amount' => $totalStr,
            'currencyCode' => (string) $request->sale_info->currency->value,
            'installCount' => (string) $request->sale_info->installment,
            'okUrl' => $request->success_url,
            'failUrl' => $request->fail_url,
            'emailAddress' => $email,
            'randomNumber' => $this->getRandomHex(128),
            'requestDateTime' => date('Y-m-d\TH:i:s.v'),
            'hash' => '',
        ];

        // Hash recipe: sale3D ile aynı sıralama, kart alanları (creditCard/expiredDate/cvv) yok.
        $hashItems = $req['paymentModel'] . $req['txnCode'] . $req['merchantSafeId'] .
            $req['terminalSafeId'] . $req['orderId'] . $req['lang'] .
            $req['amount'] . $req['currencyCode'] . $req['installCount'] .
            $req['okUrl'] . $req['failUrl'] . $req['emailAddress'] .
            $req['randomNumber'] . $req['requestDateTime'];

        $req['hash'] = $this->hmacHash($hashItems, $auth->merchant_storekey);

        $link = $auth->test_platform ? $this->urlPayHostingTest : $this->urlPayHostingLive;

        $response->status = ResponseStatus::Success;
        $response->message = 'Hosted ödeme formu hazırlandı';
        $response->redirect_method = 'POST';
        $response->redirect_url = $link;
        $response->form_fields = $req;

        return $response;
    }

    // Hosted mode docs: Akbank okUrl/failUrl POST callback — responseCode=VPS-0000 + mdStatus=1 başarı.
    public function resolveHostedPayment(HostedPaymentCallback $callback, MerchantAuth $auth): SaleResponse
    {
        $payload = $callback->payload;

        $response = new SaleResponse(
            status: SaleResponseStatus::Error,
            order_number: (string) ($payload['orderId'] ?? $callback->order_number),
            private_response: $payload,
        );

        $responseCode = (string) ($payload['responseCode'] ?? '');
        $mdStatus = (string) ($payload['mdStatus'] ?? '');

        // Gerçek dönüşlerde mdStatus her zaman bulunmaz; imzalı authCode provizyonun alındığını gösterir.
        $claimsSuccess = $responseCode === 'VPS-0000' && in_array($mdStatus, ['', '1', '2', '3', '4'], true);

        if ($claimsSuccess && ! ($this->isCallbackAuthentic($payload, $auth) && CallbackVerifier::orderMatches($callback, $response->order_number))) {
            $response->message = 'Banka dönüşü doğrulanamadı: imza veya sipariş numarası geçersiz';
        } elseif ($claimsSuccess) {
            $response->status = SaleResponseStatus::Success;
            $response->message = 'İşlem başarılı';
            $response->transaction_id = (string) ($payload['authCode'] ?? ($payload['hostTransactionId'] ?? ''));
        } else {
            $response->message = $payload['responseMessage']
                ?? $payload['mdErrorMsg']
                ?? '3D doğrulaması başarısız';
        }

        return $response;
    }

    // --- Private helpers ---

    /**
     * hash = base64(HMAC-SHA512(hashParams alanlarının değerleri, secretKey)), liste ayracı '+'.
     *
     * @param  array<string, mixed>  $payload
     */
    private function isCallbackAuthentic(array $payload, MerchantAuth $auth): bool
    {
        $signed = CallbackVerifier::signedValues(
            $payload,
            CallbackVerifier::value($payload, 'hashParams'),
            '+',
            [
                'txnCode', 'responseCode', 'responseMessage', 'hostResponseCode', 'hostMessage', 'txnDateTime',
                'merchantSafeId', 'terminalSafeId', 'orderId', 'cardHolderName', 'authCode', 'rrn', 'batchNumber',
                'stan', 'additionalInstallCount', 'deferingMonth', 'ccbEarnedRewardAmount', 'ccbBalanceRewardAmount',
                'ccbRewardDesc', 'pcbEarnedRewardAmount', 'pcbBalanceRewardAmount', 'pcbRewardDesc',
                'xcbEarnedRewardAmount', 'xcbBalanceRewardAmount', 'xcbRewardDesc',
            ],
            ['responseCode', 'merchantSafeId', 'terminalSafeId', 'orderId', 'authCode'],
            $auth,
        );

        return $signed !== null
            && CallbackVerifier::value($payload, 'authCode') !== ''
            && CallbackVerifier::value($payload, 'merchantSafeId') === $auth->merchant_user
            && CallbackVerifier::value($payload, 'terminalSafeId') === $auth->merchant_password
            && CallbackVerifier::matches(
                $this->hmacHash($signed, $auth->merchant_storekey),
                CallbackVerifier::value($payload, 'hash'),
                $auth->merchant_storekey,
            );
    }

    private function jsonRequest(array $params, string $url, MerchantAuth $auth): string
    {
        try {
            $json = json_encode($params, JSON_UNESCAPED_UNICODE);
            $hash = $this->hmacHash($json, $auth->merchant_storekey);

            return $this->httpPostRaw($url, $json, [
                'Content-Type' => 'application/json; charset=utf-8',
                'auth-hash' => $hash,
            ]);
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function formRequest(array $params, string $url): string
    {
        return $this->httpPostForm($url, $params);
    }

    private function hmacHash(string $message, string $key): string
    {
        return base64_encode(hash_hmac('sha512', $message, $key, true));
    }

    private function getRandomHex(int $length): string
    {
        $bytes = random_bytes($length);
        $result = '';
        foreach (str_split($bytes) as $byte) {
            $result .= strtoupper(dechex(ord($byte) % 16));
        }

        return $result;
    }
}
