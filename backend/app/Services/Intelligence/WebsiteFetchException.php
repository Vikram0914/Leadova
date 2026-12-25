<?php

namespace App\Services\Intelligence;

use RuntimeException;

final class WebsiteFetchException extends RuntimeException
{
    public function __construct(public string $reason, string $message) { parent::__construct($message); }
}
