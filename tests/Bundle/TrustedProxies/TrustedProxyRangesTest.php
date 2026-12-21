<?php

namespace Hyvor\Internal\Tests\Bundle\TrustedProxies;

use Hyvor\Internal\Bundle\TrustedProxies\TrustedProxyRanges;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * SECURITY: every entry becomes a trusted proxy. Guards the generated file
 * (bin/update-trusted-proxies.php) against bad data or manual edits.
 */
#[CoversNothing]
class TrustedProxyRangesTest extends TestCase
{

    /**
     * @return iterable<string, array{list<string>, int}>
     */
    public static function provideLists(): iterable
    {
        yield 'cloudflare' => [TrustedProxyRanges::CLOUDFLARE, 10];
        yield 'bunny' => [TrustedProxyRanges::BUNNY, 100];
    }

    /**
     * @param list<string> $list
     */
    #[DataProvider('provideLists')]
    public function test_list_is_valid(array $list, int $minCount): void
    {
        $this->assertGreaterThanOrEqual($minCount, count($list));
        $this->assertSame($list, array_values(array_unique($list)), 'List has duplicates');

        foreach ($list as $entry) {
            $parts = explode('/', $entry, 2);
            $address = $parts[0];

            $this->assertNotFalse(
                filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE),
                "Not a public IP: $entry"
            );

            if (isset($parts[1])) {
                $isV4 = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
                $this->assertMatchesRegularExpression('/^\d{1,3}$/', $parts[1], "Invalid prefix: $entry");
                $prefix = (int)$parts[1];
                $this->assertGreaterThanOrEqual($isV4 ? 8 : 16, $prefix, "Range too wide: $entry");
                $this->assertLessThanOrEqual($isV4 ? 32 : 128, $prefix, "Invalid prefix: $entry");
            }
        }
    }

}
