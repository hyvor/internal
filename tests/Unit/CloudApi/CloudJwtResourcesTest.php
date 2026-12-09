<?php

namespace Hyvor\Internal\Tests\Unit\CloudApi;

use Hyvor\Internal\CloudApi\CloudJwt;
use Hyvor\Internal\CloudApi\Exception\JwtDecodeException;
use Hyvor\Internal\CloudApi\JwtSource\JwtSource;
use Hyvor\Internal\CloudApi\Scope\RelayScope;
use Hyvor\Internal\CloudApi\Scope\ScopeBuilder;
use Hyvor\Internal\Component\Component;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CloudJwt::class)]
class CloudJwtResourcesTest extends TestCase
{

    /**
     * @param array<string, list<int>>|null $resources
     */
    private function create(?array $resources): CloudJwt
    {
        return CloudJwt::create(
            'https://hyvor.com',
            1,
            new ScopeBuilder()->addScopes(Component::RELAY, [RelayScope::PROJECT_READ]),
            JwtSource::forOAuth(1, 2, 'family'),
            1000,
            $resources,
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
            'iat' => '1000',
            'nbf' => '1000',
            'exp' => '4600',
            'scope' => 'relay:project.read',
            'src' => 'oauth:1:2:family',
            ...$extra,
        ];
    }

    public function test_not_limited_by_default(): void
    {
        $jwt = $this->create(null);

        // existing tokens are unchanged: no claim
        $this->assertArrayNotHasKey('resources', $jwt->toArray());
        $this->assertNull($jwt->getResourceIdsFor(Component::RELAY));
    }

    public function test_limited_to_resources(): void
    {
        $jwt = $this->create(['relay' => [1, 2]]);

        $this->assertSame(['relay' => [1, 2]], $jwt->toArray()['resources']);
        $this->assertSame([1, 2], $jwt->getResourceIdsFor(Component::RELAY));

        // another component without a key is not limited
        $this->assertNull($jwt->getResourceIdsFor(Component::TALK));
    }

    public function test_from_array(): void
    {
        $jwt = CloudJwt::fromArray(self::payload(['resources' => ['relay' => [3]]]));
        $this->assertSame([3], $jwt->getResourceIdsFor(Component::RELAY));

        $jwt = CloudJwt::fromArray(self::payload());
        $this->assertNull($jwt->getResourceIdsFor(Component::RELAY));
    }

    public function test_round_trip_through_json(): void
    {
        // the JWT payload is JSON: decoded back the same way CloudApiService does
        $payload = json_decode((string)json_encode($this->create(['relay' => [1, 2]])->toArray()), true);
        $this->assertIsArray($payload);

        $jwt = CloudJwt::fromArray($payload);
        $this->assertSame([1, 2], $jwt->getResourceIdsFor(Component::RELAY));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidResourcesProvider(): array
    {
        return [
            'not an object' => ['relay'],
            'unknown component' => [['unknown' => [1]]],
            'list instead of object' => [[[1, 2]]],
            'ids not a list' => [['relay' => ['a' => 1]]],
            'ids not integers' => [['relay' => ['1']]],
        ];
    }

    #[DataProvider('invalidResourcesProvider')]
    public function test_invalid_resources(mixed $resources): void
    {
        $this->expectException(JwtDecodeException::class);

        CloudJwt::fromArray(self::payload(['resources' => $resources]));
    }

}
