<?php

namespace App\Services\Discovery;

use RuntimeException;

final class DiscoveryProviderException extends RuntimeException
{
    public function __construct(public string $reason, string $message, public bool $retryable)
    {
        parent::__construct($message);
    }
}
