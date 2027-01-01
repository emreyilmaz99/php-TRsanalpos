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
use Emreyilmaz99\SanalPos\Enums\ResponseStatus;
use Emreyilmaz99\SanalPos\Enums\SaleResponseStatus;
use Emreyilmaz99\SanalPos\Gateways\AbstractGateway;
use Emreyilmaz99\SanalPos\Support\CallbackVerifier;
use Emreyilmaz99\SanalPos\Support\StringHelper;

class QNBFinansbankGateway extends AbstractGateway implements SupportsHostedPayment, SupportsRefund
{
    private string $urlAPITest = 'https://vpostest.qnbfinansbank.com/Gateway/Default.aspx';

    private string $urlAPILive = 'https://vpos.qnbfinansbank.com/Gateway/Default.aspx';

    public function sale(SaleRequest $request, MerchantAuth $auth): SaleResponse
    {
        if ($request->payment_3d?->confirm === true) {
            return $this->sale3D($request, $auth);
        }

        $response = new SaleResponse(order_number: $request->order_number);

        $req = [
            'MbrId' => '5',
            'MerchantId' => $auth->merchant_id,
            'UserCode' => $auth->merchant_user,
            'UserPass' => $auth->merchant_password,
            'TxnType' => 'Auth',
            'SecureType' => 'NonSecure',
            'InstallmentCount' => $request->sale_info->installment > 1 ? (string) $request->sale_info->installment : '0',
            'PurchAmount' => StringHelper::formatAmount($request->sale_info->amount),
            'Currency' => (string) $request->sale_info->currency->value,
            'OrderId' => $request->order_number,
            'OrgOrderId' => '',
            'Pan' => $request->sale_info->card_number,
            'Cvv2' => $request->sale_info->card_cvv,
            'Expiry' => str_pad($request->sale_info->card_expiry_month, 2, '0', STR_PAD_LEFT) . substr((string) $request->sale_info->card_expiry_year, 2),
            'Lang' => 'TR',
        ];

        $res = $this->httpPostForm($auth->test_platform ? $this->urlAPITest : $this->urlAPILive, $req);
        $dic = StringHelper::parseSemicolonResponse($res);

        $response->private_response = $dic;

        if (($dic['ProcReturnCode'] ?? '') === '00') {
            $response->status = SaleResponseStatus::Success;
            $response->message = 'İşlem başarılı';
            $response->transaction_id = $dic['AuthCode'] ?? '';
        } else {
            $response->status = SaleResponseStatus::Error;
            $response->message = ! empty($dic['ErrMsg']) ? $dic['ErrMsg'] : 'İşlem sırasında bir hata oluştu';
        }

        return $response;
    }

    private function sale3D(SaleRequest $request, MerchantAuth $auth): SaleResponse
    {
        $response = new SaleResponse(order_number: $request->order_number);

        $rnd = str_replace('-', '', bin2hex(random_bytes(16)));
        $installment = $request->sale_info->installment > 1 ? (string) $request->sale_info->installment : '0';

        $req = [
            'MbrId' => '5',
            'MerchantId' => $auth->merchant_id,
            'UserCode' => $auth->merchant_user,
            'UserPass' => $auth->merchant_password,
            'TxnType' => 'Auth',
            'SecureType' => '3DPay',
            'InstallmentCount' => $installment,
            'PurchAmount' => StringHelper::formatAmount($request->sale_info->amount),
            'Currency' => (string) $request->sale_info->currency->value,
            'OrderId' => $request->order_number,
            'OkUrl' => $request->payment_3d->return_url,
            'FailUrl' => $request->payment_3d->return_url,
            'Rnd' => $rnd,
            'Pan' => $request->sale_info->card_number,
            'Cvv2' => $request->sale_info->card_cvv,
            'Expiry' => str_pad($request->sale_info->card_expiry_month, 2, '0', STR_PAD_LEFT) . substr((string) $request->sale_info->card_expiry_year, 2),
            'Lang' => 'TR',
            'Hash' => '',
        ];

        $hashText = StringHelper::sha1Base64(
            $req['MbrId'] . $req['OrderId'] . $req['PurchAmount'] .
                $req['OkUrl'] . $req['FailUrl'] . $req['TxnType'] .
                $req['InstallmentCount'] . $req['Rnd'] . $auth->merchant_storekey
        );

        $req['Hash'] = $hashText;

        $res = $this->httpPostForm($auth->test_platform ? $this->urlAPITest : $this->urlAPILive, $req);
        $form = StringHelper::getFormParams($res);

        $response->private_response = $form;

        if (isset($form['ErrMsg']) || isset($form['ErrorCode'])) {
            $response->status = SaleResponseStatus::Error;
            $response->message = ($form['ErrorCode'] ?? '') . ' - ' . ($form['ErrMsg'] ?? '');
        } else {
            $response->status = SaleResponseStatus::RedirectHTML;
            $response->message = $res;
        }

        return $response;
    }

    public function sale3DResponse(Sale3DResponse $request, MerchantAuth $auth): SaleResponse
    {
        $response = new SaleResponse;
        $response->private_response = $request->responseArray;
        $response->order_number = $request->responseArray['OrderId'] ?? '';
        $response->transaction_id = $request->responseArray['AuthCode'] ?? '';

        $claimsSuccess = ($request->responseArray['ProcReturnCode'] ?? '') === '00';

        if ($claimsSuccess && ! $this->isCallbackAuthentic($request->responseArray, $auth)) {
            $response->status = SaleResponseStatus::Error;
            $response->message = 'Banka dönüşü doğrulanamadı: imza veya sipariş numarası geçersiz';
        } elseif ($claimsSuccess) {
            $response->status = SaleResponseStatus::Success;
            $response->message = 'İşlem başarılı';
        } elseif (! empty($request->responseArray['ErrMsg'])) {
            $response->status = SaleResponseStatus::Error;
            $response->message = $request->responseArray['ErrMsg'];
        } else {
            $response->status = SaleResponseStatus::Error;
            $response->message = 'İşlem sırasında bir hata oluştu';
        }

        return $response;
    }

    public function cancel(CancelRequest $request, MerchantAuth $auth): CancelResponse
    {
        $response = new CancelResponse(status: ResponseStatus::Error);

        $req = [
            'MbrId' => '5',
            'MerchantId' => $auth->merchant_id,
            'UserCode' => $auth->merchant_user,
            'UserPass' => $auth->merchant_password,
            'TxnType' => 'Void',
            'SecureType' => 'NonSecure',
            'OrgOrderId' => $request->order_number,
            'Lang' => 'TR',
        ];

        $res = $this->httpPostForm($auth->test_platform ? $this->urlAPITest : $this->urlAPILive, $req);
        $dic = StringHelper::parseSemicolonResponse($res);
        $response->private_response = $dic;

        if (($dic['ProcReturnCode'] ?? '') === '00') {
            $response->status = ResponseStatus::Success;
            $response->message = 'İşlem başarılı';
        } elseif (! empty($dic['ErrMsg'])) {
            $response->message = $dic['ErrMsg'];
        } else {
            $response->message = 'İşlem iptal edilemedi';
        }

        return $response;
    }

    public function refund(RefundRequest $request, MerchantAuth $auth): RefundResponse
    {
        $response = new RefundResponse(status: ResponseStatus::Error);

        $req = [
            'MbrId' => '5',
            'MerchantId' => $auth->merchant_id,
            'UserCode' => $auth->merchant_user,
            'UserPass' => $auth->merchant_password,
            'TxnType' => 'Refund',
            'SecureType' => 'NonSecure',
            'PurchAmount' => StringHelper::formatAmount($request->refund_amount),
            'Currency' => (string) ($request->currency?->value ?? 949),
            'OrgOrderId' => $request->order_number,
            'Lang' => 'TR',
        ];

        $res = $this->httpPostForm($auth->test_platform ? $this->urlAPITest : $this->urlAPILive, $req);
        $dic = StringHelper::parseSemicolonResponse($res);
        $response->private_response = $dic;

        if (($dic['ProcReturnCode'] ?? '') === '00') {
            $response->status = ResponseStatus::Success;
            $response->message = 'İşlem başarılı';
            $response->refund_amount = $request->refund_amount;
        } elseif (! empty($dic['ErrMsg'])) {
            $response->message = $dic['ErrMsg'];
        } else {
            $response->message = 'İşlem iade edilemedi';
        }

        return $response;
    }

    // Hosted mode docs: QNB Finansbank Intertech VPOS 3DPayHosting — sale3D ile aynı recipe,
    // SecureType='3DPayHosting' ve kart alanları yok. MbrId=5.
    public function initializeHostedPayment(HostedPaymentRequest $request, MerchantAuth $auth): HostedPaymentResponse
    {
        $response = new HostedPaymentResponse(order_number: $request->order_number);
        $rnd = str_replace('-', '', bin2hex(random_bytes(16)));
        $installment = ($request->sale_info && $request->sale_info->installment > 1)
            ? (string) $request->sale_info->installment
            : '0';

        $req = [
            'MbrId' => '5',
            'MerchantId' => $auth->merchant_id,
            'UserCode' => $auth->merchant_user,
            'UserPass' => $auth->merchant_password,
            'TxnType' => 'Auth',
            'SecureType' => '3DPayHosting',
            'InstallmentCount' => $installment,
            'PurchAmount' => StringHelper::formatAmount($request->sale_info->amount ?? 0),
            'Currency' => (string) ($request->sale_info->currency?->value ?? 949),
            'OrderId' => $request->order_number,
            'OkUrl' => $request->success_url,
            'FailUrl' => $request->fail_url,
            'Rnd' => $rnd,
            'Lang' => strtoupper($request->language ?: 'tr'),
            'Hash' => '',
        ];

        $req['Hash'] = StringHelper::sha1Base64(
            $req['MbrId'] . $req['OrderId'] . $req['PurchAmount'] .
            $req['OkUrl'] . $req['FailUrl'] . $req['TxnType'] .
            $req['InstallmentCount'] . $req['Rnd'] . $auth->merchant_storekey
        );

        $response->status = ResponseStatus::Success;
        $response->message = 'Hosted ödeme formu hazırlandı';
        $response->redirect_method = 'POST';
        $response->redirect_url = $auth->test_platform ? $this->urlAPITest : $this->urlAPILive;
        $response->form_fields = $req;

        return $response;
    }

    public function resolveHostedPayment(HostedPaymentCallback $callback, MerchantAuth $auth): SaleResponse
    {
        $payload = $callback->payload;

        $response = new SaleResponse(
            status: SaleResponseStatus::Error,
            order_number: (string) ($payload['OrderId'] ?? $callback->order_number),
            transaction_id: (string) ($payload['TransId'] ?? ''),
            private_response: $payload,
        );

        $claimsSuccess = ($payload['ProcReturnCode'] ?? '') === '00';

        if ($claimsSuccess && ! ($this->isCallbackAuthentic($payload, $auth) && CallbackVerifier::orderMatches($callback, $response->order_number))) {
            $response->message = 'Banka dönüşü doğrulanamadı: imza veya sipariş numarası geçersiz';
        } elseif ($claimsSuccess) {
            $response->status = SaleResponseStatus::Success;
            $response->message = 'İşlem başarılı';
        } else {
            $response->message = $payload['ErrMsg'] ?? ($payload['ErrorMessage'] ?? '3D doğrulaması başarısız');
        }

        return $response;
    }

    // --- Private helpers ---

    // sha1Base64, parseSemicolonResponse ve formRequest
    // StringHelper ve MakesHttpRequests trait'ü üzerinden sağlanır.

    /**
     * ResponseHash = base64(SHA1(MerchantId + storekey + OrderId + AuthCode + ProcReturnCode + 3DStatus + ResponseRnd + UserCode)).
     *
     * @param  array<string, mixed>  $payload
     */
    private function isCallbackAuthentic(array $payload, MerchantAuth $auth): bool
    {
        $orderId = CallbackVerifier::value($payload, 'OrderId');
        $authCode = CallbackVerifier::value($payload, 'AuthCode');
        $threeDStatus = CallbackVerifier::value($payload, '3DStatus');
        $responseRnd = CallbackVerifier::value($payload, 'ResponseRnd');

        // Değerler ayraçsız birleştiği için reddedilmiş bir işlemin imzası, alan sınırları
        // kaydırılarak onay gibi gösterilebilir; biçim kontrolleri bunu engeller.
        if ($orderId === ''
            || preg_match('/^[A-Z0-9]{6}$/Di', $authCode) !== 1
            || preg_match('/^\d$/D', $threeDStatus) !== 1
            || strlen($responseRnd) < 16) {
            return false;
        }

        $expected = StringHelper::sha1Base64(
            $auth->merchant_id . $auth->merchant_storekey . $orderId . $authCode .
            CallbackVerifier::value($payload, 'ProcReturnCode') . $threeDStatus . $responseRnd . $auth->merchant_user
        );

        return CallbackVerifier::matches($expected, CallbackVerifier::value($payload, 'ResponseHash'), $auth->merchant_storekey);
    }
}
