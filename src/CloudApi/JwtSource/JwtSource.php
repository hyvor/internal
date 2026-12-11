<?php

namespace Hyvor\Internal\CloudApi\JwtSource;

use Hyvor\Internal\Component\Component;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * custom Jwt Source claim.
 *
 * for developer API usage, dev:<app_id>
 * for cloud API usage, cloud:<cloud_api_key_id>
 * for internal API usage, internal:<component_name>
 * for OAuth clients, oauth:<organization_id>:<user_id>:<family_id>
 */
#[Exclude]
class JwtSource
{

    public function __construct(
        private JwtSourceType $type,
        private string $identifier
    ) {}

    public static function forDeveloper(string $appId): self
    {
        return new self(JwtSourceType::DEVELOPER_APP, $appId);
    }

    public static function forCloud(string $cloudApiKeyId): self
    {
        return new self(JwtSourceType::CLOUD, $cloudApiKeyId);
    }

    public static function forInternal(Component $component): self
    {
        return new self(JwtSourceType::INTERNAL, $component->value);
    }

    public static function forOAuth(int $organizationId, int $userId, string $familyId): self
    {
        return new self(JwtSourceType::OAUTH, $organizationId . ':' . $userId . ':' . $familyId);
    }

    public static function fromString(string $src): self
    {
        if (str_starts_with($src, 'dev:')) {
            return self::forDeveloper(substr($src, 4));
        } elseif (str_starts_with($src, 'cloud:')) {
            return self::forCloud(substr($src, 6));
        } elseif (str_starts_with($src, 'internal:')) {
            $componentName = substr($src, 9);
            $component = Component::tryFrom($componentName);
            if ($component === null) {
                throw new \InvalidArgumentException('Invalid component name in JWT source: ' . $componentName);
            }
            return self::forInternal($component);
        } elseif (str_starts_with($src, 'oauth:')) {
            $parts = explode(':', substr($src, 6), 3);
            if (count($parts) !== 3 || !ctype_digit($parts[0]) || !ctype_digit($parts[1]) || $parts[2] === '') {
                throw new \InvalidArgumentException('Invalid OAuth JWT source: ' . $src);
            }
            return self::forOAuth((int) $parts[0], (int) $parts[1], $parts[2]);
        } else {
            throw new \InvalidArgumentException('Invalid JWT source: ' . $src);
        }
    }

    public function getSource(): string
    {
        return match ($this->type) {
            JwtSourceType::DEVELOPER_APP => 'dev:' . $this->identifier,
            JwtSourceType::CLOUD => 'cloud:' . $this->identifier,
            JwtSourceType::INTERNAL => 'internal:' . $this->identifier,
            JwtSourceType::OAUTH => 'oauth:' . $this->identifier,
        };
    }

}
