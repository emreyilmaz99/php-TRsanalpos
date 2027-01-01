<?php

namespace Emreyilmaz99\SanalPos\Support;

use Emreyilmaz99\SanalPos\DTOs\MerchantAuth;
use Emreyilmaz99\SanalPos\DTOs\Requests\HostedPaymentCallback;

/**
 * Banka dönüşlerinin (callback) gerçekten bankadan geldiğini doğrulayan yardımcı.
 *
 * Dönüş müşterinin tarayıcısından geçer; payload'daki her alan (hangi alanların
 * imzalandığını söyleyen HASHPARAMS listesi dahil) saldırgan tarafından yazılabilir.
 * Bu yüzden imza yoksa, liste beklenen alanları içermiyorsa veya anahtar boşsa
 * sonuç her zaman "geçersiz"dir.
 */
class CallbackVerifier
{
    /**
     * İmzalı alanların değerlerini bankanın verdiği sırayla birleştirir.
     * Liste güvenilir değilse null döner.
     *
     * Listedeki alanlar $knownFields ile aynı sırada olmalı ve $requiredFields'ın
     * tamamını içermelidir. Banka farklı bir liste gönderiyorsa işyeri, tam listeyi
     * $auth->extra['callback_hash_params'] ile tanımlayabilir.
     *
     * @param  array<string, mixed>  $payload
     * @param  non-empty-string  $separator
     * @param  array<int, string>  $knownFields
     * @param  array<int, string>  $requiredFields
     */
    public static function signedValues(
        array $payload,
        string $hashParams,
        string $separator,
        array $knownFields,
        array $requiredFields,
        MerchantAuth $auth,
    ): ?string {
        $fields = self::splitFields($hashParams, $separator);

        $custom = (string) $auth->getExtra('callback_hash_params', '');
        $expected = $custom !== ''
            ? self::splitFields($custom, $separator)
            : array_values(array_intersect($knownFields, $fields));

        if ($fields === [] || $fields !== $expected || array_diff($requiredFields, $fields) !== []) {
            return null;
        }

        return implode('', array_map(static fn (string $field) => self::value($payload, $field), $fields));
    }

    /**
     * Sabit zamanlı imza karşılaştırması. Anahtar veya imza boşsa geçersizdir.
     */
    public static function matches(string $expected, string $provided, string $secret): bool
    {
        return $secret !== '' && $provided !== '' && hash_equals($expected, $provided);
    }

    /**
     * Payload alanını imza metnine girecek haliyle döner.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function value(array $payload, string $field): string
    {
        $value = $payload[$field] ?? '';

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Bankanın bildirdiği sipariş, çağıranın beklediği sipariş mi?
     * Çağıran sipariş numarası vermediyse yalnızca boş olmaması aranır.
     */
    public static function orderMatches(HostedPaymentCallback $callback, string $orderNumber): bool
    {
        return $orderNumber !== '' && ($callback->order_number === '' || $callback->order_number === $orderNumber);
    }

    /**
     * @param  non-empty-string  $separator
     * @return array<int, string>
     */
    private static function splitFields(string $list, string $separator): array
    {
        return array_values(array_filter(explode($separator, $list), static fn (string $field) => $field !== ''));
    }
}
