<?php

namespace Hyvor\Internal\CloudApi\Scope;

enum RelayScope: string implements ScopeInterface
{

    // org-level
    case ORG_PROJECTS_CREATE = 'org.projects.create';

    // all users must have this scope (api keys may not)
    case PROJECT_READ = 'project.read';
    // to update project settings
    case PROJECT_WRITE = 'project.write';

    case SENDS_READ = 'sends.read';
    case SENDS_SEND = 'sends.send';

    case DOMAINS_READ = 'domains.read';
    case DOMAINS_WRITE = 'domains.write';

    case WEBHOOKS_READ = 'webhooks.read';
    case WEBHOOKS_WRITE = 'webhooks.write';

    case API_KEYS_READ = 'api_keys.read';
    case API_KEYS_WRITE = 'api_keys.write';

    case SUPPRESSIONS_READ = 'suppressions.read';
    case SUPPRESSIONS_WRITE = 'suppressions.write';

    case ANALYTICS_READ = 'analytics.read';

    public function isOrgLevel(): bool
    {
        return $this === self::ORG_PROJECTS_CREATE;
    }

    public function description(): string
    {
        return match ($this) {
            self::ORG_PROJECTS_CREATE => 'Create projects',
            self::PROJECT_READ => 'View projects and their settings',
            self::PROJECT_WRITE => 'Update project settings',
            self::SENDS_READ => 'View sends',
            self::SENDS_SEND => 'Send emails',
            self::DOMAINS_READ => 'View domains',
            self::DOMAINS_WRITE => 'Manage domains',
            self::WEBHOOKS_READ => 'View webhooks',
            self::WEBHOOKS_WRITE => 'Manage webhooks',
            self::API_KEYS_READ => 'View API keys',
            self::API_KEYS_WRITE => 'Manage API keys',
            self::SUPPRESSIONS_READ => 'View suppressions',
            self::SUPPRESSIONS_WRITE => 'Manage suppressions',
            self::ANALYTICS_READ => 'View analytics',
        };
    }

    /**
     * @return string[]
     */
    public static function all(): array
    {
        return array_map(fn($scope) => $scope->value, self::cases());
    }

    /**
     * @param RelayScope[] $except
     * @return string[]
     */
    public static function allExcept(array $except): array
    {
        return array_values(
            array_diff(
                self::all(),
                array_map(fn($scope) => $scope->value, $except)
            )
        );
    }
}
