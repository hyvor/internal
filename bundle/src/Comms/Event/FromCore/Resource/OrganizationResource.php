<?php

namespace Hyvor\Internal\Bundle\Comms\Event\FromCore\Resource;

readonly class OrganizationResource
{

    /**
     * @param string[]|null $scopes
     */
    public function __construct(
        private int $id,
        private string $name,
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
