<?php

namespace Hyvor\Internal\Bundle\Comms\Event\ToCore\User;

use Hyvor\Internal\Auth\AuthUser;

readonly class GetUsersResponse
{

    /**
     * @param array<int|string, AuthUser> $users keyed by the field the users were fetched by (id, email, or username)
     */
    public function __construct(
        private array $users,
    ) {}

    /**
     * @return array<int|string, AuthUser> keyed by the field the users were fetched by (id, email, or username)
     */
    public function getUsers(): array
    {
        return $this->users;
    }

}
