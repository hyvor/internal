<?php

namespace Hyvor\Internal\Bundle\TrustedProxies;

use Symfony\Component\DependencyInjection\EnvVarProcessorInterface;
use Symfony\Component\DependencyInjection\Exception\RuntimeException;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Resolves a comma-separated list of trusted proxies, expanding keywords:
 *
 * - private_ranges (or PRIVATE_SUBNETS): private IP ranges (Symfony's IpUtils::PRIVATE_SUBNETS)
 * - cloudflare: Cloudflare's IP ranges
 * - bunny: Bunny CDN's edge server IPs
 * - REMOTE_ADDR: passed through to Symfony, which trusts the connecting address (any client!)
 *
 * Other entries must be IP addresses or CIDR ranges. Keywords are case-insensitive.
 * An invalid entry throws, so that a typo (ex: "cloudfare") does not silently trust nothing.
 *
 * Usage:
 *
 * ```yaml
 * framework:
 *     trusted_proxies: '%env(trusted_proxies:TRUSTED_PROXIES)%'
 * ```
 *
 * TRUSTED_PROXIES=private_ranges,cloudflare
 */
final class TrustedProxiesEnvVarProcessor implements EnvVarProcessorInterface
{

    public const string PREFIX = 'trusted_proxies';

    private const string REMOTE_ADDR = 'REMOTE_ADDR';

    /**
     * @return array<string, list<string>>
     */
    private static function keywords(): array
    {
        return [
            'private_ranges' => IpUtils::PRIVATE_SUBNETS,
            'private_subnets' => IpUtils::PRIVATE_SUBNETS,
            'cloudflare' => TrustedProxyRanges::CLOUDFLARE,
            'bunny' => TrustedProxyRanges::BUNNY,
        ];
    }

    /**
     * @return list<string>
     */
    public function getEnv(string $prefix, string $name, \Closure $getEnv): array
    {
        $value = $getEnv($name);

        if ($value !== null && !is_string($value)) {
            throw new RuntimeException(
                sprintf('Env var "%s" must be a string to be used with the "%s" processor.', $name, self::PREFIX)
            );
        }

        return self::resolve($value ?? '', $name);
    }

    public static function getProvidedTypes(): array
    {
        return [self::PREFIX => 'array'];
    }

    /**
     * @return list<string>
     */
    public static function resolve(string $value, string $name = 'TRUSTED_PROXIES'): array
    {
        $keywords = self::keywords();
        $proxies = [];

        foreach (explode(',', $value) as $entry) {
            $entry = trim($entry);

            if ($entry === '') {
                continue;
            }

            $keyword = strtolower($entry);

            if (isset($keywords[$keyword])) {
                array_push($proxies, ...$keywords[$keyword]);
            } elseif ($keyword === strtolower(self::REMOTE_ADDR)) {
                $proxies[] = self::REMOTE_ADDR;
            } elseif (self::isIpOrCidr($entry)) {
                $proxies[] = $entry;
            } else {
                throw new RuntimeException(sprintf(
                    'Invalid entry "%s" in env var "%s": expected an IP address, a CIDR range, or one of: %s.',
                    $entry,
                    $name,
                    implode(', ', [...array_keys($keywords), self::REMOTE_ADDR])
                ));
            }
        }

        return array_values(array_unique($proxies));
    }

    private static function isIpOrCidr(string $entry): bool
    {
        $parts = explode('/', $entry, 2);
        $address = $parts[0];

        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        if (!isset($parts[1])) {
            return true;
        }

        $maxPrefix = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? 32 : 128;

        return preg_match('/^\d{1,3}$/', $parts[1]) === 1 && (int)$parts[1] <= $maxPrefix;
    }

}
