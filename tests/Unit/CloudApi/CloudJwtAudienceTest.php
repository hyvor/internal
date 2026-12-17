<?php

namespace Hyvor\Internal\Tests\Unit\CloudApi;

use Hyvor\Internal\CloudApi\CloudJwt;
use Hyvor\Internal\CloudApi\Exception\JwtDecodeException;
use Hyvor\Internal\CloudApi\JwtSource\JwtSource;
use Hyvor\Internal\CloudApi\Scope\RelayScope;
use Hyvor\Internal\CloudApi\Scope\ScopeBuilder;
use Hyvor\Internal\Component\Component;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CloudJwt::class)]
class CloudJwtAudienceTest extends TestCase
{

    private function create(?string $aud): CloudJwt
    {
        return CloudJwt::create(
            'https://hyvor.com',
            1,
            new ScopeBuilder()->addScopes(Component::RELAY, [RelayScope::PROJECT_READ]),
            JwtSource::forOAuth(1, 2, 'family'),
            1000,
            aud: $aud,
        );
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private static function payload(array $extra = []): array
    {
        return [
            'iss' => 'https://hyvor.com',
            'sub' => '1',
            'iat' => 1000,
            'nbf' => 1000,
            'exp' => 4600,
            'scope' => 'relay:project.read',
            'src' => 'oauth:1:2:family',
            ...$extra,
        ];
    }

    public function test_no_audience_by_default(): void
    {
        $jwt = $this->create(null);

        // existing tokens are unchanged: no claim
        $this->assertArrayNotHasKey('aud', $jwt->toArray());
        $this->assertNull($jwt->getAudience());
    }

    public function test_audience(): void
    {
        $jwt = $this->create('https://mcp.hyvor.com/relay');

        $this->assertSame('https://mcp.hyvor.com/relay', $jwt->toArray()['aud']);
        $this->assertSame('https://mcp.hyvor.com/relay', $jwt->getAudience());
    }

    public function test_round_trip_through_json(): void
    {
        $payload = json_decode((string)json_encode($this->create('https://mcp.hyvor.com/relay')->toArray()), true);
        $this->assertIsArray($payload);

        $jwt = CloudJwt::fromArray($payload);
        $this->assertSame('https://mcp.hyvor.com/relay', $jwt->getAudience());
    }

    public function test_from_array_without_audience(): void
    {
        $this->assertNull(CloudJwt::fromArray(self::payload())->getAudience());
    }

    public function test_invalid_audience(): void
    {
        $this->expectException(JwtDecodeException::class);

        CloudJwt::fromArray(self::payload(['aud' => ['a', 'b']]));
    }

}
