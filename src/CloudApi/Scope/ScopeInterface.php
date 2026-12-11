<?php

namespace Hyvor\Internal\CloudApi\Scope;

interface ScopeInterface extends \BackedEnum
{

    /**
     * Check if the scope is organization-level.
     */
    public function isOrgLevel(): bool;

    /**
     * Short, human-readable description.
     */
    public function description(): string;

}
