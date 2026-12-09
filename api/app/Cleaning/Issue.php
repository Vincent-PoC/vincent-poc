<?php

namespace App\Cleaning;

final readonly class Issue
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public IssueCode $code,
        public string $message,
        public array $context = [],
    ) {}
}
