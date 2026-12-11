<?php

namespace Hyvor\Internal\Tests\Unit\CloudApi;

use Hyvor\Internal\CloudApi\Scope\PostScope;
use Hyvor\Internal\CloudApi\Scope\RelayScope;
use Hyvor\Internal\CloudApi\Scope\ScopeInterface;
use Hyvor\Internal\CloudApi\Scope\TalkScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TalkScope::class)]
#[CoversClass(PostScope::class)]
#[CoversClass(RelayScope::class)]
class ScopeTest extends TestCase
{

    /**
     * @return array<string, array{ScopeInterface}>
     */
    public static function scopeProvider(): array
    {
        $scopes = [];
        foreach ([...TalkScope::cases(), ...PostScope::cases(), ...RelayScope::cases()] as $scope) {
            $scopes[$scope::class . '::' . $scope->name] = [$scope];
        }
        return $scopes;
    }

    #[DataProvider('scopeProvider')]
    public function test_org_level_scopes_use_the_org_prefix(ScopeInterface $scope): void
    {
        $this->assertSame(str_starts_with((string) $scope->value, 'org.'), $scope->isOrgLevel());
    }

    #[DataProvider('scopeProvider')]
    public function test_every_scope_has_a_description(ScopeInterface $scope): void
    {
        $this->assertNotSame('', $scope->description());
    }

}
