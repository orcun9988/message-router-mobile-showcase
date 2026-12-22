<?php
/**
 * Representative excerpt: one outbound delivery call with a bounded time
 * budget and a single safe retry.
 *
 * Sanitized for the public showcase. The request authentication, quota check,
 * message formatting, logging sink and the provider URL are not included; the
 * caller supplies the URL and payload. This is not a deployable endpoint.
 */

require_once __DIR__ . '/dns_pin.php';

/**
 * Sends $payload as JSON to $url.
 *
 * The mobile client waits a fixed number of seconds for the whole request, so
 * the worst case here (two connect attempts plus one transfer) has to stay
 * below that.
 *
 * @return array{ok: bool, status: int, error: ?string, retried: bool}
 */
function outbound_send(string $url, array $payload, string $cacheDir): array
{
    $host = (string) parse_url($url, PHP_URL_HOST);

    $attempt = function (array $pin) use ($url, $payload) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT        => 9,
            CURLOPT_RESOLVE        => $pin,
        ]);
        curl_exec($ch);
        $result = [
            'status'    => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE),
            'error'     => curl_error($ch) ?: null,
            'connected' => (float) curl_getinfo($ch, CURLINFO_CONNECT_TIME) > 0.0,
        ];
        curl_close($ch);
        return $result;
    };

    $result  = $attempt(dns_pin($cacheDir, $host));
    $retried = false;

    // Retry only when no connection was established at all. In that case the
    // provider cannot have received the message, so a second attempt can never
    // produce a duplicate. A timeout after connecting is NOT retried.
    if ($result['status'] === 0 && !$result['connected']) {
        dns_pin_forget($cacheDir, $host);
        $result  = $attempt([]);
        $retried = true;
    }

    return [
        'ok'      => $result['status'] >= 200 && $result['status'] < 300,
        'status'  => $result['status'],
        'error'   => $result['error'],
        'retried' => $retried,
    ];
}
