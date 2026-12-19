<?php

namespace Hyvor\Internal\Bundle\Comms\Event\ToCore\User;

enum GetUsersBy: string
{
    case ID = 'id';
    case EMAIL = 'email';
    case USERNAME = 'username';
}
