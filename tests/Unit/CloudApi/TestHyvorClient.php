<?php

namespace Hyvor\Internal\Tests\Unit\CloudApi;

use Hyvor\Sdk\HyvorBaseClientAbstract;

/**
 * Minimal product client for testing CloudApiService::getHyvorClientForOrganization()
 * without depending on a real product SDK (e.g. hyvor/sdk-post).
 */
final class TestHyvorClient extends HyvorBaseClientAbstract
{

    protected function product(): string
    {
        return 'post';
    }

    /**
     * @return array<mixed>
     */
    public function request(string $method, string $path): array
    {
        return $this->transport->request($method, $path);
    }

}
