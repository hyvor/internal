#!/usr/bin/env php
<?php

/**
 * Fetches the IP ranges of CDN providers (Cloudflare, Bunny) and regenerates
 * bundle/src/TrustedProxies/TrustedProxyRanges.php.
 *
 * Run by the "Update trusted proxies" workflow, which opens a PR when the ranges change.
 * Every entry becomes a trusted proxy (allowed to set the client IP), so the lists are
 * strictly validated: only public IPs/CIDRs, no very wide ranges, and a minimum count per list.
 * On any error, the script exits with a non-zero code and leaves the file untouched.
 *
 * Usage: php bin/update-trusted-proxies.php
 * No dependencies (no composer install needed).
 */

declare(strict_types=1);

const OUTPUT_FILE = __DIR__ . '/../bundle/src/TrustedProxies/TrustedProxyRanges.php';

/**
 * constant name => [name, list of [url, min entries]]
 * All URLs return one IP or CIDR per line.
 */
const PROVIDERS = [
    'CLOUDFLARE' => [
        'name' => 'Cloudflare',
        'docs' => 'https://www.cloudflare.com/ips/',
        'sources' => [
            ['https://www.cloudflare.com/ips-v4', 5],
            ['https://www.cloudflare.com/ips-v6', 3],
        ],
    ],
    'BUNNY' => [
        'name' => 'Bunny CDN',
        'docs' => 'https://bunny.net/docs/cdn/ip-addresses',
        'sources' => [
            ['https://api.bunny.net/system/edgeserverlist/plain', 50],
            ['https://api.bunny.net/system/edgeserverlist/ipv6/plain', 50],
        ],
    ],
];

// narrowest allowed prefix length: refuse anything wider than /8 (IPv4) or /16 (IPv6)
const MIN_PREFIX = [4 => 8, 6 => 16];

function fail(string $message): never
{
    fwrite(STDERR, "ERROR: $message\n");
    exit(1);
}

function fetch(string $url): string
{
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 30,
            'ignore_errors' => true,
            'header' => "User-Agent: hyvor-internal-trusted-proxies-updater\r\nAccept: text/plain\r\n",
        ],
    ]);

    $lastError = 'unknown error';
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $body = @file_get_contents($url, false, $context);
        $headers = http_get_last_response_headers() ?? [];
        $status = isset($headers[0]) && preg_match('#^HTTP/\S+ (\d{3})#', $headers[0], $m) ? (int)$m[1] : 0;

        if ($body !== false && $status === 200) {
            return $body;
        }

        $lastError = $body === false ? (error_get_last()['message'] ?? 'request failed') : "HTTP $status";
        sleep($attempt * 2);
    }

    fail("Failed to fetch $url: $lastError");
}

/**
 * Validates and normalizes an IP or CIDR. Returns [normalized, sort key].
 * @return array{string, string}
 */
function normalize(string $entry, string $url): array
{
    $parts = explode('/', $entry, 2);
    $address = $parts[0];
    $prefix = $parts[1] ?? null;

    if (filter_var($address, FILTER_VALIDATE_IP) === false) {
        fail("Invalid IP \"$entry\" from $url");
    }

    // only public addresses
    if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
        fail("Non-public IP \"$entry\" from $url");
    }

    $packed = (string)inet_pton($address);
    $version = strlen($packed) === 4 ? 4 : 6;
    $maxPrefix = $version === 4 ? 32 : 128;

    if ($prefix !== null) {
        if (!preg_match('/^\d{1,3}$/', $prefix) || (int)$prefix > $maxPrefix || (int)$prefix < MIN_PREFIX[$version]) {
            fail("Invalid or too wide prefix \"$entry\" from $url (IPv$version must be /" . MIN_PREFIX[$version] . "-/$maxPrefix)");
        }
        $prefix = (int)$prefix;
    }

    $normalized = (string)inet_ntop($packed) . ($prefix !== null && $prefix !== $maxPrefix ? "/$prefix" : '');
    // IPv4 first, then by address, then by prefix
    $sortKey = $version . bin2hex($packed) . sprintf('%03d', $prefix ?? $maxPrefix);

    return [$normalized, $sortKey];
}

/**
 * @param array{name: string, docs: string, sources: list<array{string, int}>} $provider
 * @return list<string>
 */
function fetchProvider(array $provider): array
{
    $entries = [];

    foreach ($provider['sources'] as [$url, $min]) {
        $lines = preg_split('/\R/', fetch($url)) ?: [];
        $count = 0;

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            [$normalized, $sortKey] = normalize($line, $url);
            $entries[$sortKey] = $normalized;
            $count++;
        }

        if ($count < $min) {
            fail("Only $count entries from $url (expected at least $min)");
        }
    }

    ksort($entries, SORT_STRING);
    return array_values($entries);
}

/**
 * @param array<string, list<string>> $lists constant name => entries
 */
function render(array $lists): string
{
    $out = <<<'PHP'
    <?php

    // GENERATED FILE: do not edit manually.
    // Regenerate with `php bin/update-trusted-proxies.php`.
    // Kept up to date by the "Update trusted proxies" workflow (.github/workflows/trusted-proxies.yaml).

    namespace Hyvor\Internal\Bundle\TrustedProxies;

    /**
     * IP ranges of CDN providers, used by the `trusted_proxies` env var processor.
     * @see TrustedProxiesEnvVarProcessor
     */
    final class TrustedProxyRanges
    {

    PHP;

    foreach ($lists as $constant => $entries) {
        $provider = PROVIDERS[$constant];
        $sources = implode(', ', array_column($provider['sources'], 0));

        $out .= "\n    /**\n";
        $out .= "     * {$provider['name']} ({$provider['docs']})\n";
        $out .= "     * Source: $sources\n";
        $out .= "     */\n";
        $out .= "    public const array $constant = [\n";
        foreach ($entries as $entry) {
            $out .= "        '$entry',\n";
        }
        $out .= "    ];\n";
    }

    $out .= "\n}\n";
    return $out;
}

$lists = [];
foreach (PROVIDERS as $constant => $provider) {
    $lists[$constant] = fetchProvider($provider);
    echo sprintf("%s: %d entries\n", $provider['name'], count($lists[$constant]));
}

$content = render($lists);
$current = is_file(OUTPUT_FILE) ? file_get_contents(OUTPUT_FILE) : null;

if ($current === $content) {
    echo "No changes.\n";
    exit(0);
}

if (file_put_contents(OUTPUT_FILE, $content) === false) {
    fail('Failed to write ' . OUTPUT_FILE);
}

echo "Updated " . realpath(OUTPUT_FILE) . "\n";
