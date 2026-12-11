<?php

namespace Hyvor\Internal\Bundle\Comms\Event\FromCore\Resource;

readonly class GetResourcesResponse
{

    /**
     * @param OrganizationResource[] $resources
     */
    public function __construct(
        private array $resources,
    ) {}

    /**
     * @return OrganizationResource[]
     */
    public function getResources(): array
    {
        return $this->resources;
    }

}
