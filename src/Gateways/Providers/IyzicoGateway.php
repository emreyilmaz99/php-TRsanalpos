<?php

namespace Emreyilmaz99\SanalPos\Gateways\Providers;

use Emreyilmaz99\SanalPos\Contracts\Capabilities\SupportsHostedPayment;
use Emreyilmaz99\SanalPos\Contracts\Capabilities\SupportsRefund;
use Emreyilmaz99\SanalPos\DTOs\MerchantAuth;
use Emreyilmaz99\SanalPos\DTOs\Requests\BINInstallmentQueryRequest;
use Emreyilmaz99\SanalPos\DTOs\Requests\CancelRequest;
use Emreyilmaz99\SanalPos\DTOs\Requests\HostedPaymentCallback;
use Emreyilmaz99\SanalPos\DTOs\Requests\HostedPaymentRequest;
use Emreyilmaz99\SanalPos\DTOs\Requests\RefundRequest;
use Emreyilmaz99\SanalPos\DTOs\Requests\Sale3DResponse;
use Emreyilmaz99\SanalPos\DTOs\Requests\SaleRequest;
use Emreyilmaz99\SanalPos\DTOs\Responses\BINInstallmentQueryResponse;
use Emreyilmaz99\SanalPos\DTOs\Responses\CancelResponse;
use Emreyilmaz99\SanalPos\DTOs\Responses\HostedPaymentResponse;
use Emreyilmaz99\SanalPos\DTOs\Responses\RefundResponse;
use Emreyilmaz99\SanalPos\DTOs\Responses\SaleResponse;
use Emreyilmaz99\SanalPos\Enums\ResponseStatus;
use Emreyilmaz99\SanalPos\Enums\SaleResponseStatus;
use Emreyilmaz99\SanalPos\Gateways\AbstractGateway;
use Emreyilmaz99\SanalPos\Infrastructure\Iyzico\IyzicoHashGenerator;
use Emreyilmaz99\SanalPos\Infrastructure\Iyzico\IyzicoHttpClient;
use Emreyilmaz99\SanalPos\Infrastructure\Iyzico\IyzicoOptions;
use Emreyilmaz99\SanalPos\Infrastructure\Iyzico\Model\IyzicoAddress;
use Emreyilmaz99\SanalPos\Infrastructure\Iyzico\Model\IyzicoBasketItem;
use Emreyilmaz99\SanalPos\Infrastructure\Iyzico\Model\IyzicoBuyer;
use Emreyilmaz99\SanalPos\Infrastructure\Iyzico\Model\IyzicoPaymentCard;
use Emreyilmaz99\SanalPos\Infrastructure\Iyzico\PKIRequestStringBuilder;
use Emreyilmaz99\SanalPos\Infrastructure\Iyzico\Request\CreateAmountBasedRefundRequest;
use Emreyilmaz99\SanalPos\Infrastructure\Iyzico\Request\CreateCancelRequest;
use Emreyilmaz99\SanalPos\Infrastructure\Iyzico\Request\CreateCheckoutFormInitializeRequest;
use Emreyilmaz99\SanalPos\Infrastructure\Iyzico\Request\CreatePaymentRequest;
use Emreyilmaz99\SanalPos\Infrastructure\Iyzico\Request\CreateThreedsPaymentRequest;
use Emreyilmaz99\SanalPos\Infrastructure\Iyzico\Request\RetrieveCheckoutFormRequest;
use Emreyilmaz99\SanalPos\Infrastructure\Iyzico\Request\RetrieveInstallmentInfoRequest;

/**
 * Iyzico sanal POS gateway implementasyonu.
 */
class IyzicoGateway extends AbstractGateway implements SupportsHostedPayment, SupportsRefund
{
    private string $urlAPITest = 'https://sandbox-api.iyzipay.com';

    private string $urlAPILive = 'https://api.iyzipay.com';

    public function sale(SaleRequest $request, MerchantAuth $auth): SaleResponse
    {
        $response = new SaleResponse(order_number: $request->order_number);

        if (empty($request->invoice_info?->tax_number)) {
            if ($request->invoice_info !== null) {
                $request->invoice_info->tax_number = '11111111111';
            }
        }

        if (empty($request->customer_ip_address)) {
            $request->customer_ip_address = '1.1.1.1';
        }

        $amount = $this->formatIyzicoPrice($request->sale_info->amount);

        $req = new CreatePaymentRequest;
        $req->locale = 'tr';
        $req->conversationId = $request->order_number;
        $req->price = $amount;
        $req->paidPrice = $amount;
        $req->currency = $request->sale_info->currency?->name ?? 'TRY';
        $req->installment = $request->sale_info->installment;
        $req->basketId = $request->order_number;

        // Kart bilgileri
        $paymentCard = new IyzicoPaymentCard;
        $paymentCard->cardHolderName = $request->sale_info->card_name_surname;
        $paymentCard->cardNumber = $request->sale_info->card_number;
        $paymentCard->expireMonth = str_pad($request->sale_info->card_expiry_month, 2, '0', STR_PAD_LEFT);
        $paymentCard->expireYear = (string) $request->sale_info->card_expiry_year;
        $paymentCard->cvc = $request->sale_info->card_cvv;
        $req->paymentCard = $paymentCard;

        // Alıcı bilgileri
        $buyer = new IyzicoBuyer;
        $buyer->id = $request->invoice_info?->email_address ?? 'buyer@test.com';
        $buyer->name = $request->invoice_info?->name ?? 'Müşteri';
        $buyer->surname = $request->invoice_info?->surname ?? $request->invoice_info?->name ?? 'Müşteri';
        $buyer->gsmNumber = $request->invoice_info?->phone_number ?? '';
        $buyer->email = $request->invoice_info?->email_address ?? '';
        $buyer->identityNumber = $request->invoice_info?->tax_number ?? '11111111111';
        $buyer->registrationAddress = $request->invoice_info?->address_description ?? '';
        $buyer->ip = $request->customer_ip_address;
        $buyer->city = $request->invoice_info?->city_name ?? '';
        $buyer->country = $request->invoice_info?->country?->name ?? 'Turkey';
        $buyer->zipCode = $request->invoice_info?->post_code ?? '';
        $req->buyer = $buyer;

        // Kargo adresi
        $shippingAddress = new IyzicoAddress;
        $shippingAddress->contactName = $request->shipping_info?->name ?? $request->sale_info->card_name_surname;
        $shippingAddress->city = $request->shipping_info?->city_name ?? '';
        $shippingAddress->country = $request->shipping_info?->country?->name ?? 'Turkey';
        $shippingAddress->address = $request->shipping_info?->address_description ?? '';
        $shippingAddress->zipCode = $request->shipping_info?->post_code ?? '';
        $req->shippingAddress = $shippingAddress;

        // Fatura adresi
        $billingAddress = new IyzicoAddress;
        $billingAddress->contactName = $request->invoice_info?->name ?? $request->sale_info->card_name_surname;
        $billingAddress->city = $request->invoice_info?->city_name ?? '';
        $billingAddress->country = $request->invoice_info?->country?->name ?? 'Turkey';
        $billingAddress->address = $request->invoice_info?->address_description ?? '';
        $billingAddress->zipCode = $request->invoice_info?->post_code ?? '';
        $req->billingAddress = $billingAddress;

        // Sepet
        $basketItem = new IyzicoBasketItem;
        $basketItem->id = 'TAHSILAT';
        $basketItem->name = 'Cari Tahsilat';
        $basketItem->category1 = 'Tahsilat';
        $basketItem->itemType = 'VIRTUAL';
        $basketItem->price = $amount;
        $req->basketItems = [$basketItem];

        // 3D Secure callbackUrl, hash hesaplamadan ÖNCE set edilmeli.
        // CreatePaymentRequest::toPKIRequestString() callbackUrl'i imza içine dahil eder;
        // hash hesaplandıktan sonra atanırsa JSON body ile imza uyuşmaz → "Geçersiz imza".
        if ($request->payment_3d?->confirm === true) {
            $req->callbackUrl = $request->payment_3d->return_url;
        }

        $options = $this->getOptions($auth);

        if ($request->payment_3d?->confirm === true) {
            // 3D Secure
            $uri = '/payment/3dsecure/initialize';
            $headers = IyzicoHashGenerator::getHttpHeaders($req, $options, $uri);
            $result = IyzicoHttpClient::post(
                $options->baseUrl . $uri,
                $headers,
                $req->toArray()
            );

            $response->private_response = $result;

            if (($result['status'] ?? '') === 'success') {
                $htmlContent = $result['threeDSHtmlContent'] ?? '';
                if (! empty($htmlContent)) {
                    $decodedHtml = base64_decode($htmlContent);
                    $response->status = SaleResponseStatus::RedirectHTML;
                    $response->message = $decodedHtml;
                } else {
                    $response->status = SaleResponseStatus::Error;
                    $response->message = '3D HTML içeriği alınamadı';
                }
            } else {
                $response->status = SaleResponseStatus::Error;
                $response->message = $result['errorMessage'] ?? 'İşlem sırasında bir hata oluştu';
            }
        } else {
            // Normal ödeme
            $uri = '/payment/auth';
            $headers = IyzicoHashGenerator::getHttpHeaders($req, $options, $uri);
            $result = IyzicoHttpClient::post(
                $options->baseUrl . $uri,
                $headers,
                $req->toArray()
            );

            $response->private_response = $result;

            if (($result['status'] ?? '') === 'success') {
                $response->status = SaleResponseStatus::Success;
                $response->message = 'İşlem başarıyla tamamlandı';
                $response->transaction_id = $result['paymentId'] ?? '';
            } else {
                $response->status = SaleResponseStatus::Error;
                $response->message = $result['errorMessage'] ?? 'İşlem sırasında bir hata oluştu';
            }
        }

        return $response;
    }

    public function sale3DResponse(Sale3DResponse $request, MerchantAuth $auth): SaleResponse
    {
        $response = new SaleResponse;
        $response->status = SaleResponseStatus::Error;
        $responseArray = $request->responseArray ?? [];

        if ($request->responseArray === null) {
            $response->message = 'responseArray boş olamaz';

            return $response;
        }

        $response->private_response = ['response_1' => $request->responseArray];

        $response->order_number = (string) ($responseArray['conversationId'] ?? '');
        $response->transaction_id = (string) ($responseArray['paymentId'] ?? '');

        $status = $responseArray['status'] ?? '';
        $mdStatus = (int) ($responseArray['mdStatus'] ?? 0);

        if ($status === 'success' && $mdStatus === 1) {
            $paymentRequest = new CreateThreedsPaymentRequest;
            $paymentRequest->locale = 'tr';
            $paymentRequest->conversationId = $responseArray['conversationId'] ?? '';
            $paymentRequest->paymentId = $responseArray['paymentId'] ?? '';
            $paymentRequest->conversationData = $responseArray['conversationData'] ?? '';

            $options = $this->getOptions($auth);
            $uri = '/payment/3dsecure/auth';
            $headers = IyzicoHashGenerator::getHttpHeaders($paymentRequest, $options, $uri);

            $result = IyzicoHttpClient::post(
                $options->baseUrl . $uri,
                $headers,
                $paymentRequest->toArray()
            );

            $response->private_response['response_2'] = $result;

            if (strtolower($result['status'] ?? '') === 'success' && ! $this->belongsToOrder($result, $response->order_number)) {
                $response->status = SaleResponseStatus::Error;
                $response->message = 'Ödeme bu siparişe ait değil';
            } elseif (strtolower($result['status'] ?? '') === 'success') {
                $response->status = SaleResponseStatus::Success;
                $response->message = 'Ödeme başarılı';
            } else {
                $response->status = SaleResponseStatus::Error;
                $response->message = $result['errorMessage'] ?? 'İşlem tamamlanamadı';
            }
        } else {
            $response->status = SaleResponseStatus::Error;
            $response->message = match ($mdStatus) {
                0 => '3D Secure doğrulaması geçersiz',
                2 => 'Kart sahibi veya bankası sisteme kayıtlı değil',
                3 => 'Kartın bankası sisteme kayıtlı değil',
                4 => 'Doğrulama denemesi, kart sahibi sisteme daha sonra kayıt olmayı seçmiş',
                5 => 'Doğrulama yapılamıyor',
                6 => '3D Secure hatası',
                7 => 'Sistem hatası',
                8 => 'Bilinmeyen kart numarası',
                default => '3D doğrulaması başarısız',
            };
        }

        return $response;
    }

    public function cancel(CancelRequest $request, MerchantAuth $auth): CancelResponse
    {
        $response = new CancelResponse(status: ResponseStatus::Error);

        $ip = ! empty($request->customer_ip_address) ? $request->customer_ip_address : '1.1.1.1';

        $req = new CreateCancelRequest;
        $req->conversationId = $request->order_number;
        $req->locale = 'tr';
        $req->paymentId = $request->transaction_id;
        $req->ip = $ip;

        $options = $this->getOptions($auth);
        $uri = '/payment/cancel';
        $headers = IyzicoHashGenerator::getHttpHeaders($req, $options, $uri);

        $result = IyzicoHttpClient::post(
            $options->baseUrl . $uri,
            $headers,
            $req->toArray()
        );

        $response->private_response = $result;

        if (($result['status'] ?? '') === 'success') {
            $response->status = ResponseStatus::Success;
            $response->message = 'İade işlemi başarılı';
            $response->refund_amount = isset($result['price']) ? (float) $result['price'] : 0;
        } else {
            $response->message = $result['errorMessage'] ?? 'İptal işlemi başarısız';
        }

        return $response;
    }

    public function refund(RefundRequest $request, MerchantAuth $auth): RefundResponse
    {
        $response = new RefundResponse(status: ResponseStatus::Error);

        $ip = ! empty($request->customer_ip_address) ? $request->customer_ip_address : '1.1.1.1';
        $amount = $this->formatIyzicoPrice($request->refund_amount);

        $req = new CreateAmountBasedRefundRequest;
        $req->locale = 'tr';
        $req->conversationId = $request->order_number;
        $req->ip = $ip;
        $req->price = $amount;
        $req->paymentId = $request->transaction_id;

        $options = $this->getOptions($auth);
        $uri = '/v2/payment/refund';
        $headers = IyzicoHashGenerator::getHttpHeaders($req, $options, $uri);

        $result = IyzicoHttpClient::post(
            $options->baseUrl . $uri,
            $headers,
            $req->toArray()
        );

        $response->private_response = $result;

        if (($result['status'] ?? '') === 'success') {
            $response->status = ResponseStatus::Success;
            $response->message = 'İade işlemi başarılı';
            $response->refund_amount = isset($result['price']) ? (float) $result['price'] : 0;
        } else {
            $response->message = $result['errorMessage'] ?? 'İade işlemi başarısız';
        }

        return $response;
    }

    public function binInstallmentQuery(BINInstallmentQueryRequest $request, MerchantAuth $auth): BINInstallmentQueryResponse
    {
        $response = new BINInstallmentQueryResponse(confirm: false);

        $amount = $this->formatIyzicoPrice($request->amount);

        $req = new RetrieveInstallmentInfoRequest;
        $req->locale = 'tr';
        $req->conversationId = uniqid();
        $req->binNumber = $request->BIN;
        $req->price = $amount;

        $options = $this->getOptions($auth);
        $uri = '/payment/iyzipos/installment';
        $headers = IyzicoHashGenerator::getHttpHeaders($req, $options, $uri);

        $result = IyzicoHttpClient::post(
            $options->baseUrl . $uri,
            $headers,
            $req->toArray()
        );

        $response->private_response = $result;

        $installmentDetails = $result['installmentDetails'] ?? [];

        if (($result['status'] ?? '') === 'success' && ! empty($installmentDetails)) {
            $detail = $installmentDetails[0];
            $installmentPrices = $detail['installmentPrices'] ?? [];

            if (! empty($installmentPrices)) {
                $response->confirm = true;

                foreach ($installmentPrices as $item) {
                    $installmentNumber = (int) ($item['installmentNumber'] ?? 0);
                    if ($installmentNumber > 1) {
                        $totalPrice = (float) ($item['totalPrice'] ?? $request->amount);
                        $commissionRate = (($totalPrice - $request->amount) / $request->amount) * 100;

                        $response->installment_list[] = [
                            'installment' => $installmentNumber,
                            'rate' => round($commissionRate, 2),
                            'totalAmount' => $totalPrice,
                        ];
                    }
                }
            }
        }

        return $response;
    }

    // Hosted mode docs: https://docs.iyzico.com/api-ile-entegrasyon/odeme-formu-ile-odeme-alma
    public function initializeHostedPayment(HostedPaymentRequest $request, MerchantAuth $auth): HostedPaymentResponse
    {
        $response = new HostedPaymentResponse(order_number: $request->order_number);

        if (empty($request->customer_ip_address)) {
            $request->customer_ip_address = '1.1.1.1';
        }

        if ($request->invoice_info !== null && empty($request->invoice_info->tax_number)) {
            $request->invoice_info->tax_number = '11111111111';
        }

        $amount = $this->formatIyzicoPrice($request->sale_info->amount);

        $req = new CreateCheckoutFormInitializeRequest;
        $req->locale = $request->language ?: 'tr';
        $req->conversationId = $request->order_number;
        $req->price = $amount;
        $req->paidPrice = $amount;
        $req->currency = $request->sale_info->currency?->name ?? 'TRY';
        $req->basketId = $request->order_number;
        $req->paymentGroup = 'PRODUCT';
        $req->callbackUrl = $request->success_url;

        if ($request->sale_info->installment > 1) {
            $req->enabledInstallments = [$request->sale_info->installment];
        }

        $buyer = new IyzicoBuyer;
        $buyer->id = $request->invoice_info?->email_address ?? 'buyer@test.com';
        $buyer->name = $request->invoice_info?->name ?? 'Müşteri';
        $buyer->surname = $request->invoice_info?->surname ?? $request->invoice_info?->name ?? 'Müşteri';
        $buyer->gsmNumber = $request->invoice_info?->phone_number ?? '';
        $buyer->email = $request->invoice_info?->email_address ?? '';
        $buyer->identityNumber = $request->invoice_info?->tax_number ?? '11111111111';
        $buyer->registrationAddress = $request->invoice_info?->address_description ?? '';
        $buyer->ip = $request->customer_ip_address;
        $buyer->city = $request->invoice_info?->city_name ?? '';
        $buyer->country = $request->invoice_info?->country?->name ?? 'Turkey';
        $buyer->zipCode = $request->invoice_info?->post_code ?? '';
        $req->buyer = $buyer;

        $shippingAddress = new IyzicoAddress;
        $shippingAddress->contactName = $request->shipping_info?->name ?? $request->invoice_info?->name ?? 'Müşteri';
        $shippingAddress->city = $request->shipping_info?->city_name ?? '';
        $shippingAddress->country = $request->shipping_info?->country?->name ?? 'Turkey';
        $shippingAddress->address = $request->shipping_info?->address_description ?? '';
        $shippingAddress->zipCode = $request->shipping_info?->post_code ?? '';
        $req->shippingAddress = $shippingAddress;

        $billingAddress = new IyzicoAddress;
        $billingAddress->contactName = $request->invoice_info?->name ?? 'Müşteri';
        $billingAddress->city = $request->invoice_info?->city_name ?? '';
        $billingAddress->country = $request->invoice_info?->country?->name ?? 'Turkey';
        $billingAddress->address = $request->invoice_info?->address_description ?? '';
        $billingAddress->zipCode = $request->invoice_info?->post_code ?? '';
        $req->billingAddress = $billingAddress;

        $basketItem = new IyzicoBasketItem;
        $basketItem->id = 'TAHSILAT';
        $basketItem->name = 'Cari Tahsilat';
        $basketItem->category1 = 'Tahsilat';
        $basketItem->itemType = 'VIRTUAL';
        $basketItem->price = $amount;
        $req->basketItems = [$basketItem];

        $options = $this->getOptions($auth);
        $uri = '/payment/iyzipos/checkoutform/initialize/auth/ecom';
        $headers = IyzicoHashGenerator::getHttpHeaders($req, $options, $uri);

        $result = IyzicoHttpClient::post(
            $options->baseUrl . $uri,
            $headers,
            $req->toArray()
        );

        $response->private_response = $result;

        if (($result['status'] ?? '') === 'success') {
            $response->status = ResponseStatus::Success;
            $response->message = 'CheckoutForm başarıyla oluşturuldu';
            $response->redirect_method = 'GET';
            $response->redirect_url = $result['paymentPageUrl'] ?? '';
            $response->token = $result['token'] ?? null;
        } else {
            $response->status = ResponseStatus::Error;
            $response->message = $result['errorMessage'] ?? 'CheckoutForm oluşturulamadı';
        }

        return $response;
    }

    // Hosted mode docs: https://docs.iyzico.com/api-ile-entegrasyon/odeme-formu-ile-odeme-alma
    public function resolveHostedPayment(HostedPaymentCallback $callback, MerchantAuth $auth): SaleResponse
    {
        $response = new SaleResponse(
            status: SaleResponseStatus::Error,
            order_number: $callback->order_number,
        );

        $token = $callback->token ?? ($callback->payload['token'] ?? null);

        if (empty($token)) {
            $response->message = 'Iyzico CheckoutForm callback token bulunamadı';

            return $response;
        }

        $req = new RetrieveCheckoutFormRequest;
        $req->locale = 'tr';
        $req->conversationId = $callback->order_number;
        $req->token = $token;

        $options = $this->getOptions($auth);
        $uri = '/payment/iyzipos/checkoutform/auth/ecom/detail';
        $headers = IyzicoHashGenerator::getHttpHeaders($req, $options, $uri);

        $result = IyzicoHttpClient::post(
            $options->baseUrl . $uri,
            $headers,
            $req->toArray()
        );

        $response->private_response = $result;

        $status = $result['status'] ?? '';
        $paymentStatus = $result['paymentStatus'] ?? '';

        if ($status === 'success' && $paymentStatus === 'SUCCESS' && ! $this->belongsToOrder($result, $callback->order_number)) {
            $response->message = 'Ödeme bu siparişe ait değil';
        } elseif ($status === 'success' && $paymentStatus === 'SUCCESS') {
            $response->status = SaleResponseStatus::Success;
            $response->message = 'Ödeme başarılı';
            $response->transaction_id = (string) ($result['paymentId'] ?? '');
        } else {
            $response->message = $result['errorMessage'] ?? 'Ödeme tamamlanamadı';
        }

        return $response;
    }

    // --- Private helpers ---

    /**
     * conversationId istekte ne gönderilirse aynen geri döner, sipariş kanıtı değildir.
     * basketId ise ödeme başlatılırken sipariş numarasıyla kaydedilir.
     *
     * @param  array<string, mixed>  $result
     */
    private function belongsToOrder(array $result, string $orderNumber): bool
    {
        return $orderNumber !== '' && (string) ($result['basketId'] ?? '') === $orderNumber;
    }

    private function getOptions(MerchantAuth $auth): IyzicoOptions
    {
        return new IyzicoOptions(
            apiKey: $auth->merchant_user,
            secretKey: $auth->merchant_password,
            baseUrl: $auth->test_platform ? $this->urlAPITest : $this->urlAPILive,
        );
    }

    /**
     * Iyzico fiyat formatı: 100.50 â†’ "100.5", 100.00 â†’ "100.0"
     */
    private function formatIyzicoPrice(float $amount): string
    {
        $formatted = number_format($amount, 2, '.', '');

        return PKIRequestStringBuilder::formatPrice($formatted);
    }
}
