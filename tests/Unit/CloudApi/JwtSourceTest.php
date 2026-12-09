<?php

namespace Unit\CloudApi;

use Hyvor\Internal\CloudApi\JwtSource\JwtSource;
use Hyvor\Internal\Component\Component;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(JwtSource::class)]
class JwtSourceTest extends \PHPUnit\Framework\TestCase
{

    public function test_jwt_source(): void
    {

        $forDev = JwtSource::forDeveloper('app_123');
        $this->assertSame('dev:app_123', $forDev->getSource());

        $forCloud = JwtSource::forCloud('cloud_456');
        $this->assertSame('cloud:cloud_456', $forCloud->getSource());

        $forInternal = JwtSource::forInternal(Component::CORE);
        $this->assertSame('internal:core', $forInternal->getSource());

        $forOAuth = JwtSource::forOAuth(10, 20, 'f3a9c1d2e4b5a6978877665544332211');
        $this->assertSame('oauth:10:20:f3a9c1d2e4b5a6978877665544332211', $forOAuth->getSource());

    }

    public function test_jwt_source_from_string(): void
    {
        $fromDev = JwtSource::fromString('dev:app_123');
        $this->assertSame('dev:app_123', $fromDev->getSource());

        $fromCloud = JwtSource::fromString('cloud:cloud_456');
        $this->assertSame('cloud:cloud_456', $fromCloud->getSource());

        $fromInternal = JwtSource::fromString('internal:core');
        $this->assertSame('internal:core', $fromInternal->getSource());

        $fromOAuth = JwtSource::fromString('oauth:10:20:f3a9c1d2e4b5a6978877665544332211');
        $this->assertSame('oauth:10:20:f3a9c1d2e4b5a6978877665544332211', $fromOAuth->getSource());
    }

    #[TestWith(['oauth:f3a9c1d2e4b5a6978877665544332211'])]
    #[TestWith(['oauth:10:f3a9c1d2e4b5a6978877665544332211'])]
    #[TestWith(['oauth:10:20:'])]
    #[TestWith(['oauth:abc:20:f3a9'])]
    #[TestWith(['oauth:10:-1:f3a9'])]
    public function test_invalid_oauth_source(string $src): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid OAuth JWT source: ' . $src);
        JwtSource::fromString($src);
    }

}
