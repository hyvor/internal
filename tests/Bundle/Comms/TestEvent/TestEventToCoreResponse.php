<?php

namespace Hyvor\Internal\Tests\Bundle\Comms\TestEvent;

class TestEventToCoreResponse
{

    public function __construct(
        public string $big,
    ) {
    }

}
