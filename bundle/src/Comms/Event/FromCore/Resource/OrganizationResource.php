<?php

namespace Hyvor\Internal\Bundle\Comms\Event\FromCore\Resource;

readonly class OrganizationResource
{

    /**
     * @param string[]|null $scopes
     */
    public function __construct(
        // ID of the resource in the component
        private int $id,
        // display name of the resource
        private string $name,
        // null: GetResources was called for all resources of the organization
        // array: the scopes granted to the user on this resource
        private ?array $scopes = null,
    ) {}

    public function getId(): int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return string[]|null
     */
    public function getScopes(): ?array
    {
        return $this->scopes;
    }

}
