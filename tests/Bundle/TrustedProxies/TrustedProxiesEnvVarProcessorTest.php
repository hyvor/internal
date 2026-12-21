<?php

namespace Hyvor\Internal\Tests\Bundle\TrustedProxies;

use Hyvor\Internal\Bundle\TrustedProxies\TrustedProxiesEnvVarProcessor;
use Hyvor\Internal\Bundle\TrustedProxies\TrustedProxyRanges;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Exception\RuntimeException;
use Symfony\Component\HttpFoundation\IpUtils;

#[CoversClass(TrustedProxiesEnvVarProcessor::class)]
class TrustedProxiesEnvVarProcessorTest extends TestCase
{

    /**
     * @return list<string>
     */
    private function process(mixed $value): array
    {
        $processor = new TrustedProxiesEnvVarProcessor();
        return $processor->getEnv('trusted_proxies', 'TRUSTED_PROXIES', fn() => $value);
    }

    public function test_provided_types(): void
    {
        $this->assertSame(['trusted_proxies' => 'array'], TrustedProxiesEnvVarProcessor::getProvidedTypes());
    }

    #[TestWith([''])]
    #[TestWith([' , ,'])]
    #[TestWith([null])]
    public function test_empty(?string $value): void
    {
        $this->assertSame([], $this->process($value));
    }

    public function test_ips_and_cidrs(): void
    {
        $this->assertSame(
            ['127.0.0.1', '10.0.0.0/8', '2001:db8::/32', '::1', '0.0.0.0/0'],
            $this->process(' 127.0.0.1, 10.0.0.0/8 ,2001:db8::/32,::1,0.0.0.0/0')
        );
    }

    #[TestWith(['private_ranges'])]
    #[TestWith(['PRIVATE_RANGES'])]
    #[TestWith(['PRIVATE_SUBNETS'])]
    public function test_private_ranges(string $keyword): void
    {
        $this->assertSame(IpUtils::PRIVATE_SUBNETS, $this->process($keyword));
    }

    #[TestWith(['cloudflare'])]
    #[TestWith(['Cloudflare'])]
    public function test_cloudflare(string $keyword): void
    {
        $this->assertSame(TrustedProxyRanges::CLOUDFLARE, $this->process($keyword));
    }

    public function test_bunny(): void
    {
        $this->assertSame(TrustedProxyRanges::BUNNY, $this->process('bunny'));
    }

    public function test_remote_addr_is_passed_through(): void
    {
        $this->assertSame(['REMOTE_ADDR'], $this->process('remote_addr'));
    }

    public function test_combines_and_deduplicates(): void
    {
        $result = $this->process('private_ranges,cloudflare,bunny,203.0.113.5,cloudflare,10.0.0.0/8');

        $expected = array_values(array_unique([
            ...IpUtils::PRIVATE_SUBNETS,
            ...TrustedProxyRanges::CLOUDFLARE,
            ...TrustedProxyRanges::BUNNY,
            '203.0.113.5',
        ]));

        $this->assertSame($expected, $result);
        $this->assertSame(1, array_count_values($result)['10.0.0.0/8']);
    }

    #[TestWith(['cloudfare'])] // typo
    #[TestWith(['https://www.cloudflare.com/ips-v4'])]
    #[TestWith(['10.0.0.0/33'])]
    #[TestWith(['2001:db8::/129'])]
    #[TestWith(['10.0.0.0/'])]
    #[TestWith(['10.0.0.0/abc'])]
    #[TestWith(['256.0.0.1'])]
    #[TestWith(['private_ranges,nope'])]
    public function test_invalid_entry_throws(string $value): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('in env var "TRUSTED_PROXIES": expected an IP address, a CIDR range, or one of: private_ranges, private_subnets, cloudflare, bunny, REMOTE_ADDR.');
        $this->process($value);
    }

    public function test_non_string_throws(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Env var "TRUSTED_PROXIES" must be a string');
        $this->process(['10.0.0.1']);
    }

}
