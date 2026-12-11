<?php

namespace Hyvor\Internal\Tests\Unit\CloudApi\CloudApiAuth;

class TestResource
{

    public function __construct(private int $id = 1) {}

    public function getId(): int
    {
        return $this->id;
    }

}
