<?php

namespace Emreyilmaz99\SanalPos\Support;

/**
 * Kart verisi maskeleme yardımcısı.
 *
 * Loglama / debug çıktısı / serialization sırasında ham kart numarası ve CVV'nin
 * dışarı sızmasını önler. Plain text PAN/CVV log'a yazılırsa PCI-DSS ihlali olur.
 */
class CardDataRedactor
{
    /**
     * Kart numarasını maskele: ilk 6 + son 4 görünür, ortası `*` ile maskelenir.
     * Örnek: "5454545454545454" → "545454******5454"
     */
    public static function maskPan(?string $pan): string
    {
        if ($pan === null || $pan === '') {
            return '';
        }

        $digits = preg_replace('/\D/', '', $pan);
        $len = strlen($digits);

        if ($len < 13) {
            return str_repeat('*', $len);
        }

        $first = substr($digits, 0, 6);
        $last = substr($digits, -4);
        $maskedLen = max(0, $len - 10);

        return $first . str_repeat('*', $maskedLen) . $last;
    }

    /**
     * CVV/CVC her zaman tamamen maskelenir; PCI-DSS hiçbir koşulda CVV depolama/loglamaya izin vermez.
     */
    public static function redactCvv(?string $cvv): string
    {
        if ($cvv === null || $cvv === '') {
            return '';
        }

        return str_repeat('*', strlen($cvv));
    }

    /**
     * HTTP request/response body içinde geçen kart ve şifre alanlarını otomatik maskeler.
     * Türkiye'deki yaygın gateway field name varyasyonlarını kapsar.
     */
    public static function redactPayload(mixed $payload): mixed
    {
        if (is_string($payload)) {
            return self::redactString($payload);
        }

        if (is_array($payload)) {
            $result = [];
            foreach ($payload as $key => $value) {
                $result[$key] = self::shouldRedactKey((string) $key)
                    ? self::redactValue($key, $value)
                    : self::redactPayload($value);
            }

            return $result;
        }

        return $payload;
    }

    /**
     * Alan adına göre maskelenmiş değeri döner; alan hassas değilse null.
     */
    private static function maskByKey(string $key, string $value): ?string
    {
        $key = strtolower(str_replace(['_', '-'], '', $key));

        return match (true) {
            preg_match('/cvv|cvc|cv2/', $key) === 1 => self::redactCvv($value),
            preg_match('/pass|sifre|secret|storekey|merchantkey|customerkey|checkkey|^guid$/', $key) === 1 => $value === '' ? '' : '***',
            in_array($key, ['cardnumber', 'cardno', 'cardpan', 'pan', 'number', 'ccno', 'creditcard', 'kartno', 'kkno'], true) => self::maskPan($value),
            default => null,
        };
    }

    private static function shouldRedactKey(string $key): bool
    {
        return self::maskByKey($key, '') !== null;
    }

    private static function redactValue(string $key, mixed $value): string
    {
        return is_scalar($value) ? (string) self::maskByKey($key, (string) $value) : '***';
    }

    /**
     * XML, JSON, form-urlencoded ve HTML form gövdelerindeki hassas alanları maskeler.
     * Alan adı tanınmasa da 12-19 haneli sayılar kart numarası sayılır.
     */
    private static function redactString(string $body): string
    {
        $patterns = [
            '/(<(?:\w+:)?(?<key>\w+)(?:\s[^<>]*)?>)(?<value>[^<]+)/',
            '/("(?<key>[\w-]+)"\s*:\s*"?)(?<value>(?<=")(?:[^"\\\\]|\\\\.)+|[\d.]+)/',
            '/((?<![^&?;\s])(?<key>[\w-]+)=)(?<value>[^&\s"<>]+)/',
            '/(name=["\'](?<key>[\w-]+)["\'][^<>]*?value=["\'])(?<value>[^"\']+)/i',
        ];

        foreach ($patterns as $pattern) {
            $body = preg_replace_callback(
                $pattern,
                static fn ($m) => $m[1] . (self::maskByKey($m['key'], $m['value']) ?? $m['value']),
                $body
            ) ?? '[maskelenemedi]';
        }

        return preg_replace_callback(
            '/\b\d{12,19}\b/',
            static fn ($m) => self::maskPan($m[0]),
            $body
        ) ?? '[maskelenemedi]';
    }
}
