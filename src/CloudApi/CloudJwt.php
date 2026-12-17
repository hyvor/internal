<?php

namespace Hyvor\Internal\CloudApi;

use Firebase\JWT\JWT;
use Hyvor\Internal\CloudApi\Exception\JwtDecodeException;
use Hyvor\Internal\CloudApi\JwtSource\JwtSource;
use Hyvor\Internal\CloudApi\Scope\ScopeBuilder;
use Hyvor\Internal\Component\Component;

class CloudJwt
{

    public const int DEFAULT_EXPIRATION = 3600; // 1 hour

    // issuer (ex: https://hyvor.com)
    private string $iss;

    // subject (organization ID)
    private string $sub;

    // issued at (timestamp)
    private int $iat;

    // not valid before (timestamp)
    private int $nbf;

    // expires (timestamp)
    private int $exp;

    // scope
    private ScopeBuilder $scope;

    private JwtSource $src;

    /**
     * Resources the token is limited to, per component
     * @var array<string, list<int>>|null
     */
    private ?array $resources = null;

    /**
     * Audience: the resource server the token is for.
     */
    private ?string $aud = null;

    /**
     * @param array<string, mixed> $data
     * @throws JwtDecodeException
     */
    public static function fromArray(array $data): self
    {
        $jwt = new self();

        try {
            $jwt->iss = self::claim($data, 'iss');
            $jwt->sub = self::claim($data, 'sub');
            $jwt->iat = (int) self::claim($data, 'iat');
            $jwt->nbf = (int) self::claim($data, 'nbf');
            $jwt->exp = (int) self::claim($data, 'exp');
            $jwt->scope = ScopeBuilder::fromScopeString(self::claim($data, 'scope'));
            $jwt->src = JwtSource::fromString(self::claim($data, 'src'));
            $jwt->resources = isset($data['resources']) ? self::parseResources($data['resources']) : null;
            $jwt->aud = isset($data['aud']) ? self::claim($data, 'aud') : null;
        } catch (\Throwable $e) {
            throw new JwtDecodeException('Invalid JWT payload: unable to parse required fields' . $e->getMessage(), previous: $e);
        }

        return $jwt;
    }

    /**
     * @param array<string, list<int>>|null $resources
     */
    public static function create(
        string $instanceUrl,
        int $orgId,
        ScopeBuilder $scopeBuilder,
        JwtSource $src,
        ?int $now = null,
        ?array $resources = null,
        ?string $aud = null,
    ): self
    {
        $jwt = new self();
        $now ??= time();

        $jwt->iss = $instanceUrl;
        $jwt->sub = (string) $orgId;
        $jwt->iat = $now;
        $jwt->nbf = $now;
        $jwt->exp = $now + self::DEFAULT_EXPIRATION; // expires in 1 hour
        $jwt->scope = $scopeBuilder;
        $jwt->src = $src;
        $jwt->resources = $resources;
        $jwt->aud = $aud;

        return $jwt;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function claim(array $data, string $name): string
    {
        $value = $data[$name] ?? null;

        if (!is_string($value) && !is_int($value)) {
            throw new \InvalidArgumentException($name . ' is missing or invalid');
        }

        return (string) $value;
    }

    /**
     * @return array<string, list<int>>
     */
    private static function parseResources(mixed $resources): array
    {
        if (!is_array($resources)) {
            throw new \InvalidArgumentException('resources must be an object');
        }

        $parsed = [];
        foreach ($resources as $component => $ids) {
            if (!is_string($component) || Component::tryFrom($component) === null) {
                throw new \InvalidArgumentException('resources has an invalid component');
            }
            if (!is_array($ids) || !array_is_list($ids)) {
                throw new \InvalidArgumentException('resources of ' . $component . ' must be a list');
            }
            foreach ($ids as $id) {
                if (!is_int($id)) {
                    throw new \InvalidArgumentException('resources of ' . $component . ' must be integers');
                }
            }
            $parsed[$component] = $ids;
        }

        return $parsed;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'iss' => $this->iss,
            'sub' => $this->sub,
            ...($this->aud !== null ? ['aud' => $this->aud] : []),
            'iat' => $this->iat,
            'nbf' => $this->nbf,
            'exp' => $this->exp,
            'scope' => $this->scope->getScopeString(),
            'src' => $this->src->getSource(),
            ...($this->resources !== null ? ['resources' => $this->resources] : []),
        ];
    }

    /**
     * @return list<int>|null
     */
    public function getResourceIdsFor(Component $component): ?array
    {
        if ($this->resources === null) {
            return null;
        }

        return $this->resources[$component->value] ?? null;
    }

    /**
     * @return array<string>
     */
    public function getScopesFor(Component $component): array
    {
        $scopes = $this->scope->getScopes();
        return $scopes[$component->value] ?? [];
    }

    public function encode(string $privateKey, string $keyId): string
    {
        return JWT::encode($this->toArray(), $privateKey, 'RS256', $keyId);
    }

    public function getAudience(): ?string
    {
        return $this->aud;
    }

    public function getExpiresAt(): int
    {
        return $this->exp;
    }

    public function getOrganizationId(): int
    {
        return (int) $this->sub;
    }

    public function getSource(): JwtSource
    {
        return $this->src;
    }

}
