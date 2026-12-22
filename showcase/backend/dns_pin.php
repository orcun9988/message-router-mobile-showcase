<?php
/**
 * Representative excerpt: DNS pinning for outbound API calls.
 *
 * Problem this solved in production: the hosting provider's resolver stalled
 * intermittently. Each stall added several seconds of name resolution to an
 * outbound call, the mobile client gave up, and a message that was in fact
 * delivered later got recorded as failed.
 *
 * The fix caches the resolved addresses on disk and hands them to cURL through
 * CURLOPT_RESOLVE. Certificate verification is unchanged because the request
 * still goes to the original host name.
 *
 * Sanitized for the public showcase: no host names, keys or paths of the real
 * service. The cache directory is passed in by the caller.
 */

/**
 * Returns a CURLOPT_RESOLVE entry such as ["api.example.com:443:203.0.113.10"],
 * or an empty array when no address is known (cURL then resolves normally).
 */
function dns_pin(string $cacheDir, string $host, int $port = 443): array
{
    $file  = $cacheDir . '/dns_pin_' . preg_replace('/[^a-z0-9.-]/i', '_', $host) . '.json';
    $cache = json_decode((string) @file_get_contents($file), true);
    $ips   = (is_array($cache) && !empty($cache['ips']) && is_array($cache['ips'])) ? $cache['ips'] : [];
    $next  = is_array($cache) ? (int) ($cache['next'] ?? 0) : 0;

    if (!$ips || time() >= $next) {
        $fresh = @gethostbynamel($host);
        $fresh = is_array($fresh) ? array_values(array_filter($fresh, function ($ip) {
            return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4);
        })) : [];

        if ($fresh) {
            $ips = $fresh;
            @file_put_contents($file, json_encode(['ips' => $ips, 'next' => time() + 6 * 3600]), LOCK_EX);
        } elseif ($ips) {
            // Resolver is not answering right now: keep the stale addresses and
            // try again in ten minutes instead of on every request.
            @file_put_contents($file, json_encode(['ips' => $ips, 'next' => time() + 600]), LOCK_EX);
        }
    }

    return $ips ? [$host . ':' . $port . ':' . implode(',', $ips)] : [];
}

/** Drops the cached addresses, for example after a connection could not be established. */
function dns_pin_forget(string $cacheDir, string $host): void
{
    @unlink($cacheDir . '/dns_pin_' . preg_replace('/[^a-z0-9.-]/i', '_', $host) . '.json');
}
