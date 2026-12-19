<?php

namespace Hyvor\Internal\Bundle\Comms\Event\ToCore\User;

use Hyvor\Internal\Bundle\Comms\Event\AbstractEvent;
use Hyvor\Internal\Component\Component;

/**
 * @extends AbstractEvent<GetUsersResponse>
 */
class GetUsers extends AbstractEvent
{

    /**
     * @param array<int|string> $values
     */
    private function __construct(
        private GetUsersBy $by,
        private array $values,
    ) {}

    /**
     * @param int[] $ids
     */
    public static function byIds(array $ids): self
    {
        return new self(GetUsersBy::ID, array_values(array_unique($ids)));
    }

    /**
     * @param string[] $emails
     */
    public static function byEmails(array $emails): self
    {
        return new self(GetUsersBy::EMAIL, array_values(array_unique($emails)));
    }

    /**
     * @param string[] $usernames
     */
    public static function byUsernames(array $usernames): self
    {
        return new self(GetUsersBy::USERNAME, array_values(array_unique($usernames)));
    }

    public function getBy(): GetUsersBy
    {
        return $this->by;
    }

    /**
     * IDs (int[]) when by is ID, emails/usernames (string[]) otherwise
     * @return array<int|string>
     */
    public function getValues(): array
    {
        return $this->values;
    }

    public function from(): array
    {
        return [];
    }

    public function to(): array
    {
        return [Component::CORE];
    }
}
