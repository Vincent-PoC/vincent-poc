<?php

namespace App\Ai;

/**
 * The assistant cannot answer: `reason` is off (no key), limit (today's
 * requests used up), busy (the provider's rate limit), unavailable or empty.
 */
final class AiUnavailable extends \RuntimeException
{
    public function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }
}
