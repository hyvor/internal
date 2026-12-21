<?php

namespace Hyvor\Internal\Tests\Bundle\TrustedProxies;

use Hyvor\Internal\Bundle\TrustedProxies\TrustedProxiesEnvVarProcessor;
use Hyvor\Internal\Bundle\TrustedProxies\TrustedProxyRanges;
use Hyvor\Internal\Tests\SymfonyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\Request;

/**
 * The bundle registers the processor, and `%env(trusted_proxies:...)%` in framework.trusted_proxies
 * resolves to the expanded list on kernel boot (see SymfonyKernel).
 */
#[CoversClass(TrustedProxiesEnvVarProcessor::class)]
class TrustedProxiesKernelTest extends SymfonyTestCase
{

    private const string ENV = 'HYVOR_TEST_TRUSTED_PROXIES';

    protected function setUp(): void
    {
        $_SERVER[self::ENV] = 'private_ranges,cloudflare,bunny';
        parent::setUp();
    }

    protected function tearDown(): void
    {
        unset($_SERVER[self::ENV]);
        Request::setTrustedProxies([], 0);
        parent::tearDown();
    }

    /**
     * @param array<string, string> $server
     */
    private function clientIp(array $server): ?string
    {
        return Request::create('/', server: $server)->getClientIp();
    }

    public function test_trusts_expanded_proxies_on_boot(): void
    {
        $proxies = Request::getTrustedProxies();
        $this->assertContains('10.0.0.0/8', $proxies);
        $this->assertContains('173.245.48.0/20', $proxies);
        $this->assertNotContains('cloudflare', $proxies);
        $this->assertNotContains('private_ranges', $proxies);
    }

    public function test_client_ip_from_cloudflare(): void
    {
        // Cloudflare appends the client IP to X-Forwarded-For
        $this->assertSame('9.9.9.9', $this->clientIp([
            'REMOTE_ADDR' => '172.64.0.1',
            'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 9.9.9.9',
        ]));
    }

    public function test_client_ip_from_cloudflare_through_private_proxy(): void
    {
        $this->assertSame('9.9.9.9', $this->clientIp([
            'REMOTE_ADDR' => '10.0.0.5',
            'HTTP_X_FORWARDED_FOR' => '9.9.9.9, 172.64.0.1',
        ]));
    }

    public function test_client_ip_from_bunny(): void
    {
        $bunnyIp = TrustedProxyRanges::BUNNY[0];

        $this->assertSame('9.9.9.9', $this->clientIp([
            'REMOTE_ADDR' => $bunnyIp,
            'HTTP_X_FORWARDED_FOR' => '9.9.9.9',
        ]));
    }

    public function test_ignores_forwarded_for_from_untrusted_source(): void
    {
        $this->assertSame('8.8.8.8', $this->clientIp([
            'REMOTE_ADDR' => '8.8.8.8',
            'HTTP_X_FORWARDED_FOR' => '9.9.9.9',
        ]));
    }

}
