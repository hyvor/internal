<?php

namespace Hyvor\Internal\CloudApi\Scope;

enum TalkScope: string implements ScopeInterface
{

    // org-level
    case ORG_WEBSITES_CREATE = 'org.websites.create';
    case ORG_WEBSITES_READ = 'org.websites.read';

    // website-level
    case WEBSITE_READ = 'website.read';
    case WEBSITE_WRITE = 'website.write';
    case WEBSITE_DELETE = 'website.delete';

    case DOMAINS_WRITE = 'domains.write';

    case MODS_WRITE = 'mods.write';

    public function isOrgLevel(): bool
    {
        return match ($this) {
            self::ORG_WEBSITES_CREATE, self::ORG_WEBSITES_READ => true,
            default => false,
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ORG_WEBSITES_CREATE => 'Create websites',
            self::ORG_WEBSITES_READ => 'View all websites of the organization',
            self::WEBSITE_READ => 'View website and its settings',
            self::WEBSITE_WRITE => 'Update website settings',
            self::WEBSITE_DELETE => 'Delete websites',
            self::DOMAINS_WRITE => 'Manage the allowed domains of websites',
            self::MODS_WRITE => 'Manage moderators',
        };
    }
}
