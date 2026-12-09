<?php

namespace Hyvor\Internal\CloudApi\Scope;

enum PostScope: string implements ScopeInterface
{

    // org-level
    case ORG_NEWSLETTERS_CREATE = 'org.newsletters.create';
    case ORG_NEWSLETTERS_READ = 'org.newsletters.read';

    // newsletter-level
    case NEWSLETTER_READ = 'newsletter.read';
    case NEWSLETTER_WRITE = 'newsletter.write';
    case NEWSLETTER_DELETE = 'newsletter.delete';

    case ISSUES_READ = 'issues.read';
    case ISSUES_WRITE = 'issues.write';

    case SENDING_PROFILES_READ = 'sending_profiles.read';
    case SENDING_PROFILES_WRITE = 'sending_profiles.write';

    case SUBSCRIBERS_READ = 'subscribers.read';
    case SUBSCRIBERS_WRITE = 'subscribers.write';

    case USERS_READ = 'users.read';
    case USERS_WRITE = 'users.write';

    case TEMPLATES_READ = 'templates.read';
    case TEMPLATES_WRITE = 'templates.write';

    case API_KEYS_READ = 'api_keys.read';
    case API_KEYS_WRITE = 'api_keys.write';

    case MEDIA_WRITE = 'media.write';

    case DATA_READ = 'data.read';
    case DATA_WRITE = 'data.write';

    public function isOrgLevel(): bool
    {
        return match ($this) {
            self::ORG_NEWSLETTERS_CREATE, self::ORG_NEWSLETTERS_READ => true,
            default => false,
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ORG_NEWSLETTERS_CREATE => 'Create newsletters',
            self::ORG_NEWSLETTERS_READ => 'View all newsletters of the organization',
            self::NEWSLETTER_READ => 'View newsletter and its settings',
            self::NEWSLETTER_WRITE => 'Update newsletter settings',
            self::NEWSLETTER_DELETE => 'Delete newsletters',
            self::ISSUES_READ => 'View issues',
            self::ISSUES_WRITE => 'Manage issues',
            self::SENDING_PROFILES_READ => 'View sending profiles',
            self::SENDING_PROFILES_WRITE => 'Manage sending profiles',
            self::SUBSCRIBERS_READ => 'View subscribers',
            self::SUBSCRIBERS_WRITE => 'Manage subscribers',
            self::USERS_READ => 'View newsletter users',
            self::USERS_WRITE => 'Manage newsletter users',
            self::TEMPLATES_READ => 'View templates',
            self::TEMPLATES_WRITE => 'Manage templates',
            self::API_KEYS_READ => 'View API keys',
            self::API_KEYS_WRITE => 'Manage API keys',
            self::MEDIA_WRITE => 'Manage media',
            self::DATA_READ => 'View imports and exports',
            self::DATA_WRITE => 'Import and export data',
        };
    }
}
