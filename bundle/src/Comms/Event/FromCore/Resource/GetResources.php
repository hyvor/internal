<?php

namespace Hyvor\Internal\Bundle\Comms\Event\FromCore\Resource;

use Hyvor\Internal\Bundle\Comms\Event\AbstractEvent;
use Hyvor\Internal\Component\Component;

/**
 * @extends AbstractEvent<GetResourcesResponse>
 */
class GetResources extends AbstractEvent
{

    public function __construct(
        // resources of this organization are returned
        private int $organizationId,
        // null: all resources of the organization, with scopes = null
        // set: only the organization's resources this user can access, with the user's scopes
        private ?int $userId = null,
    ) {}

    public function getOrganizationId(): int
    {
        return $this->organizationId;
    }

    public function getUserId(): ?int
    {
        return $this->userId;
    }

    public function from(): array
    {
        return [Component::CORE];
    }

    public function to(): array
    {
        return [];
    }

}
