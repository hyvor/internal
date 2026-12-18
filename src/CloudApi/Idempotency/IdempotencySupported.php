<?php

namespace Hyvor\Internal\CloudApi\Idempotency;

use Attribute;

/**
 * Specifies that the Console API endpoint accepts the X-Idempotency-Key header.
 */
#[Attribute(Attribute::TARGET_METHOD)]
class IdempotencySupported
{
    public const string IDEMPOTENCY_SUPPORTED_TAG = 'idempotency-supported';
}
