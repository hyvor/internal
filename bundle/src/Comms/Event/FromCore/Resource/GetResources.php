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
        private int $organizationId,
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
