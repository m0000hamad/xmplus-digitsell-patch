<?php
declare(strict_types=1);

namespace App\Patch;

final class SubscriptionOrigin
{
    /** Keep SNI and certificate verification on the hostname, even on loopback. */
    public static function resolve(string $url, string $ip): string
    {
        $host = parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT) ?? 443;
        $address = strpos($ip, ':') === false ? $ip : '[' . $ip . ']';
        return $host . ':' . $port . ':' . $address;
    }

    /** Check the proposed pair before writing any settings. Never send a token. */
    public static function validate(string $origin, string $ip): ?string
    {
        if ($ip !== '' && !filter_var($ip, FILTER_VALIDATE_IP)) {
            return 'Invalid panel IP address';
        }
        if ($origin === '') return null;
        if (!preg_match('~^https?://[A-Za-z0-9.-]+(:[0-9]{1,5})?$~D', $origin)
            || !parse_url($origin, PHP_URL_HOST) || parse_url($origin, PHP_URL_PORT) === 0) {
            return 'The panel address must look like https://my.example.com';
        }
        if ($ip === '' || strpos($origin, 'https://') !== 0) return null;

        $handle = curl_init($origin);
        $ok = $handle && curl_setopt_array($handle, [
            CURLOPT_RESOLVE => [self::resolve($origin, $ip)],
            CURLOPT_PROXY => '',
            CURLOPT_CONNECT_ONLY => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_RETURNTRANSFER => true,
        ]) && curl_exec($handle) !== false;
        if ($handle) curl_close($handle);
        return $ok ? null : 'TLS verification failed at the panel IP. Use the HTTPS domain covered by the certificate on that server, not the CDN address.';
    }
}
